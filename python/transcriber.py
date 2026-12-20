"""
Ilmuna Notes — Multi-Provider Speech-to-Text (ASR) Adapter
Mendukung:
  1. 'faster-whisper' (Lokal / Offline / VPS — butuh pip install faster-whisper)
  2. 'gemini'         (Google Gemini Audio REST API — stdlib urllib, cocok cPanel!)
  3. 'rule' / 'text'  (Input teks transkrip langsung / Web Speech API browser)
"""
from __future__ import annotations

import base64
import json
import mimetypes
import os
import urllib.request
from pathlib import Path
from typing import Any, Dict, List, Optional


def _guess_audio_mime(audio_path: Path) -> str:
    ext = audio_path.suffix.lower()
    mapping = {
        ".webm": "audio/webm",
        ".mp3": "audio/mpeg",
        ".wav": "audio/wav",
        ".m4a": "audio/mp4",
        ".mp4": "audio/mp4",
        ".ogg": "audio/ogg",
        ".flac": "audio/flac",
    }
    return mapping.get(ext, mimetypes.guess_type(str(audio_path))[0] or "audio/webm")


def transcribe_with_faster_whisper(audio_path: Path, language: str = "id") -> Dict[str, Any]:
    from faster_whisper import WhisperModel  # type: ignore

    model_size = os.getenv("WHISPER_MODEL_SIZE", "small")
    device = os.getenv("WHISPER_DEVICE", "cpu")
    compute_type = os.getenv("WHISPER_COMPUTE_TYPE", "int8")

    model = WhisperModel(model_size, device=device, compute_type=compute_type)
    segments_gen, info = model.transcribe(str(audio_path), language=language, vad_filter=True)

    segments: List[Dict[str, Any]] = []
    texts: List[str] = []
    for seg in segments_gen:
        txt = (seg.text or "").strip()
        if not txt:
            continue
        texts.append(txt)
        segments.append(
            {
                "start_sec": round(float(seg.start), 2),
                "end_sec": round(float(seg.end), 2),
                "speaker": "Pembicara",
                "text": txt,
            }
        )

    return {
        "provider": "faster-whisper",
        "raw_text": " ".join(texts).strip(),
        "duration_sec": round(float(getattr(info, "duration", 0.0) or 0.0), 2),
        "segments": segments,
    }


def transcribe_with_gemini_audio(audio_path: Path, language: str = "id") -> Dict[str, Any]:
    api_key = os.getenv("GEMINI_API_KEY", "").strip()
    if not api_key:
        raise RuntimeError("GEMINI_API_KEY belum diisi pada .env / environment.")

    model = os.getenv("GEMINI_MODEL", "gemini-2.5-flash").strip()
    mime = _guess_audio_mime(audio_path)
    audio_b64 = base64.b64encode(audio_path.read_bytes()).decode("ascii")

    prompt = (
        "Transkripsikan rekaman suara rapat Bahasa Indonesia ini secara akurat dan lengkap. "
        "Tulis dalam paragraf/kalimat rapi, pertahankan semua nama orang, angka nominal Rp, jam, dan tanggal yang disebutkan. "
        "Keluarkan hanya teks transkrip tanpa komentar tambahan."
    )
    payload = {
        "contents": [
            {
                "parts": [
                    {"text": prompt},
                    {"inline_data": {"mime_type": mime, "data": audio_b64}},
                ]
            }
        ]
    }

    url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={api_key}"
    req = urllib.request.Request(
        url,
        data=json.dumps(payload).encode("utf-8"),
        headers={"Content-Type": "application/json"},
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=180) as resp:
        data = json.loads(resp.read().decode("utf-8"))

    parts = data.get("candidates", [{}])[0].get("content", {}).get("parts", [])
    text = "\n".join(str(p.get("text", "")).strip() for p in parts if p.get("text")).strip()
    return {
        "provider": "gemini",
        "raw_text": text,
        "duration_sec": 0.0,
        "segments": [{"start_sec": 0.0, "end_sec": 0.0, "speaker": "Pembicara", "text": text}] if text else [],
    }


def transcribe_input(
    audio_path: Optional[Path] = None,
    fallback_text: str = "",
    provider: str = "auto",
    language: str = "id",
) -> Dict[str, Any]:
    """
    Memilih provider ASR terbaik secara otomatis:
    - Jika tidak ada file audio (hanya teks/live caption) -> langsung kembalikan mode 'text'
    - Jika provider 'auto': coba 'gemini' (bila GEMINI_API_KEY tersedia) -> 'faster-whisper' (bila terpasang) -> fallback_text
    """
    fallback_text = (fallback_text or "").strip()
    if audio_path is None or not audio_path.is_file():
        return {
            "provider": "browser-text" if fallback_text else "rule",
            "raw_text": fallback_text,
            "duration_sec": 0.0,
            "segments": [{"start_sec": 0.0, "end_sec": 0.0, "speaker": "Pembicara", "text": fallback_text}]
            if fallback_text
            else [],
        }

    chosen = (provider or "auto").lower().strip()
    errors: List[str] = []

    if chosen in ("auto", "gemini") and os.getenv("GEMINI_API_KEY", "").strip():
        try:
            return transcribe_with_gemini_audio(audio_path, language=language)
        except Exception as exc:
            errors.append(f"gemini: {exc}")
            if chosen == "gemini":
                raise

    if chosen in ("auto", "faster-whisper", "whisper"):
        try:
            return transcribe_with_faster_whisper(audio_path, language=language)
        except Exception as exc:
            errors.append(f"faster-whisper: {exc}")
            if chosen in ("faster-whisper", "whisper"):
                raise

    if fallback_text:
        return {
            "provider": "browser-text-fallback",
            "raw_text": fallback_text,
            "duration_sec": 0.0,
            "segments": [{"start_sec": 0.0, "end_sec": 0.0, "speaker": "Pembicara", "text": fallback_text}],
            "warnings": errors,
        }

    raise RuntimeError(
        "Tidak ada mesin ASR audio yang aktif (GEMINI_API_KEY kosong dan paket faster-whisper belum terpasang). "
        f"Detail: {'; '.join(errors) if errors else 'provider=' + chosen}"
    )
