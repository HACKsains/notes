"""
Ilmuna Notes — Multi-Provider Speech-to-Text (ASR) Adapter
Mendukung (urutan otomatis 'auto' ramah cPanel Shared Hosting):
  1. 'gemini'         (Google Gemini Audio REST API — stdlib urllib, gratis tier, cocok cPanel!)
  2. 'groq'           (Groq Whisper Large v3 Turbo REST API — stdlib urllib, gratis tier & cepat!)
  3. 'openai'         (OpenAI Whisper REST API — stdlib urllib)
  4. 'faster-whisper' (Lokal / Offline / VPS — butuh pip install faster-whisper)
  5. 'rule' / 'text'  (Input teks transkrip langsung / Web Speech API browser)
"""
from __future__ import annotations

import base64
import json
import mimetypes
import os
import urllib.error
import urllib.request
import uuid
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


def _extract_http_error_detail(exc: urllib.error.HTTPError) -> str:
    try:
        body = exc.read().decode("utf-8", errors="replace").strip()
        if body:
            try:
                parsed = json.loads(body)
                if isinstance(parsed, dict):
                    err = parsed.get("error")
                    if isinstance(err, dict) and err.get("message"):
                        return f"HTTP {exc.code}: {err['message']}"
                    if isinstance(err, str):
                        return f"HTTP {exc.code}: {err}"
            except Exception:
                pass
            return f"HTTP {exc.code}: {body[:220]}"
    except Exception:
        pass
    return f"HTTP {exc.code}: {exc.reason}"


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

    size_mb = audio_path.stat().st_size / (1024 * 1024)
    if size_mb > 18.0:
        raise RuntimeError(
            f"Ukuran audio ({size_mb:.1f} MB) melebihi batas inline Gemini (18 MB). "
            "Kompres audio atau gunakan GROQ_API_KEY / potong rekaman."
        )

    model = os.getenv("GEMINI_MODEL", "gemini-2.5-flash").strip() or "gemini-2.5-flash"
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
    try:
        with urllib.request.urlopen(req, timeout=180) as resp:
            data = json.loads(resp.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        raise RuntimeError(_extract_http_error_detail(exc)) from exc

    parts = data.get("candidates", [{}])[0].get("content", {}).get("parts", [])
    text = "\n".join(str(p.get("text", "")).strip() for p in parts if p.get("text")).strip()
    return {
        "provider": "gemini",
        "raw_text": text,
        "duration_sec": 0.0,
        "segments": [{"start_sec": 0.0, "end_sec": 0.0, "speaker": "Pembicara", "text": text}] if text else [],
    }


def _transcribe_multipart_whisper(
    audio_path: Path,
    api_key: str,
    endpoint_url: str,
    model: str,
    provider_name: str,
    language: str = "id",
) -> Dict[str, Any]:
    """Transkripsi via endpoint multipart OpenAI-compatible (/audio/transcriptions) tanpa dependensi eksternal."""
    boundary = f"----IlmunaNotesBoundary{uuid.uuid4().hex}"
    mime = _guess_audio_mime(audio_path)
    filename = audio_path.name
    audio_bytes = audio_path.read_bytes()

    chunks: List[bytes] = []

    def add_field(name: str, value: str) -> None:
        chunks.append(f"--{boundary}\r\n".encode("utf-8"))
        chunks.append(f'Content-Disposition: form-data; name="{name}"\r\n\r\n'.encode("utf-8"))
        chunks.append(value.encode("utf-8"))
        chunks.append(b"\r\n")

    add_field("model", model)
    if language:
        add_field("language", language)
    add_field("response_format", "verbose_json")

    chunks.append(f"--{boundary}\r\n".encode("utf-8"))
    chunks.append(
        f'Content-Disposition: form-data; name="file"; filename="{filename}"\r\n'.encode("utf-8")
    )
    chunks.append(f"Content-Type: {mime}\r\n\r\n".encode("utf-8"))
    chunks.append(audio_bytes)
    chunks.append(b"\r\n")
    chunks.append(f"--{boundary}--\r\n".encode("utf-8"))

    body = b"".join(chunks)
    req = urllib.request.Request(
        endpoint_url,
        data=body,
        headers={
            "Authorization": f"Bearer {api_key}",
            "Content-Type": f"multipart/form-data; boundary={boundary}",
            "User-Agent": "IlmunaNotes/1.0",
        },
        method="POST",
    )
    try:
        with urllib.request.urlopen(req, timeout=180) as resp:
            data = json.loads(resp.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        raise RuntimeError(_extract_http_error_detail(exc)) from exc

    raw_text = str(data.get("text") or "").strip()
    duration = float(data.get("duration") or 0.0)
    segments: List[Dict[str, Any]] = []
    for seg in (data.get("segments") or []):
        if not isinstance(seg, dict):
            continue
        t = str(seg.get("text") or "").strip()
        if not t:
            continue
        segments.append(
            {
                "start_sec": round(float(seg.get("start") or 0.0), 2),
                "end_sec": round(float(seg.get("end") or 0.0), 2),
                "speaker": "Pembicara",
                "text": t,
            }
        )
    if not segments and raw_text:
        segments = [{"start_sec": 0.0, "end_sec": round(duration, 2), "speaker": "Pembicara", "text": raw_text}]

    return {
        "provider": provider_name,
        "raw_text": raw_text,
        "duration_sec": round(duration, 2),
        "segments": segments,
    }


def transcribe_with_groq(audio_path: Path, language: str = "id") -> Dict[str, Any]:
    api_key = os.getenv("GROQ_API_KEY", "").strip()
    if not api_key:
        raise RuntimeError("GROQ_API_KEY belum diisi pada .env / environment.")
    model = os.getenv("GROQ_WHISPER_MODEL", "whisper-large-v3-turbo").strip() or "whisper-large-v3-turbo"
    return _transcribe_multipart_whisper(
        audio_path=audio_path,
        api_key=api_key,
        endpoint_url="https://api.groq.com/openai/v1/audio/transcriptions",
        model=model,
        provider_name="groq",
        language=language,
    )


def transcribe_with_openai(audio_path: Path, language: str = "id") -> Dict[str, Any]:
    api_key = os.getenv("OPENAI_API_KEY", "").strip()
    if not api_key:
        raise RuntimeError("OPENAI_API_KEY belum diisi pada .env / environment.")
    model = os.getenv("OPENAI_WHISPER_MODEL", "whisper-1").strip() or "whisper-1"
    return _transcribe_multipart_whisper(
        audio_path=audio_path,
        api_key=api_key,
        endpoint_url="https://api.openai.com/v1/audio/transcriptions",
        model=model,
        provider_name="openai",
        language=language,
    )


def transcribe_input(
    audio_path: Optional[Path] = None,
    fallback_text: str = "",
    provider: str = "auto",
    language: str = "id",
) -> Dict[str, Any]:
    """
    Memilih provider ASR terbaik secara otomatis:
    - Jika tidak ada file audio (hanya teks/live caption) -> langsung kembalikan mode 'text'
    - Jika provider 'auto': gemini -> groq -> openai -> faster-whisper -> fallback_text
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

    if chosen in ("auto", "groq") and os.getenv("GROQ_API_KEY", "").strip():
        try:
            return transcribe_with_groq(audio_path, language=language)
        except Exception as exc:
            errors.append(f"groq: {exc}")
            if chosen == "groq":
                raise

    if chosen in ("auto", "openai") and os.getenv("OPENAI_API_KEY", "").strip():
        try:
            return transcribe_with_openai(audio_path, language=language)
        except Exception as exc:
            errors.append(f"openai: {exc}")
            if chosen == "openai":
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
        "Tidak ada mesin ASR audio yang aktif di server. "
        "Untuk cPanel shared hosting (tanpa install faster-whisper), cukup buat file .env di root aplikasi "
        "dan isi salah satu: GEMINI_API_KEY=... (Google AI Studio) atau GROQ_API_KEY=... (Groq Whisper gratis) "
        "atau OPENAI_API_KEY=.... Detail: " + ("; ".join(errors) if errors else f"provider={chosen}")
    )
