#!/usr/bin/env python3
"""
Ilmuna Notes — Main Python CLI Pipeline Entrypoint
Dipanggil langsung oleh PHP Native (includes/python-bridge.php) atau via terminal CLI.

Contoh penggunaan CLI:
  python pipeline.py --text-file transkrip.txt --output hasil.json --provider rule
  python pipeline.py --input rekaman.webm --output hasil.json --provider auto --meta-json meta.json
"""
from __future__ import annotations

import argparse
import json
import os
import sys
from pathlib import Path

# Pastikan modul lokal di folder python/ selalu dapat diimpor dari working directory mana pun
SCRIPT_DIR = Path(__file__).resolve().parent
if str(SCRIPT_DIR) not in sys.path:
    sys.path.insert(0, str(SCRIPT_DIR))


def _load_env_file(env_path: Path) -> None:
    """Memuat file .env root proyek secara aman menggunakan Python stdlib (cocok cPanel)."""
    if not env_path.is_file():
        return
    try:
        for raw_line in env_path.read_text(encoding="utf-8", errors="replace").splitlines():
            line = raw_line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            key, val = line.split("=", 1)
            key = key.strip()
            val = val.strip()
            if not key or key.startswith("export "):
                key = key.replace("export ", "", 1).strip()
            if len(val) >= 2 and ((val[0] == '"' and val[-1] == '"') or (val[0] == "'" and val[-1] == "'")):
                val = val[1:-1]
            if key and not os.environ.get(key):
                os.environ[key] = val
    except Exception:
        pass


_load_env_file(SCRIPT_DIR.parent / ".env")

from notulen_structurer import build_notulen_document  # noqa: E402
from transcriber import transcribe_input  # noqa: E402


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Ilmuna Notes — Speech-to-Notulen Pipeline (Conditional Table Engine)"
    )
    parser.add_argument("--input", dest="audio_input", default="", help="Path file rekaman audio (.webm/.mp3/.wav/.m4a)")
    parser.add_argument("--text-file", dest="text_file", default="", help="Path file teks transkrip / live caption UTF-8")
    parser.add_argument("--meta-json", dest="meta_json", default="", help="Path JSON metadata rapat opsional")
    parser.add_argument("--output", dest="output_path", required=True, help="Path file output JSON terstruktur")
    parser.add_argument("--provider", dest="provider", default="auto", help="ASR provider: auto|gemini|faster-whisper|rule")
    parser.add_argument("--llm-provider", dest="llm_provider", default="auto", help="Structurer: auto|gemini|rule")
    parser.add_argument("--language", dest="language", default="id", help="Kode bahasa ASR (default: id)")
    return parser.parse_args()


def main() -> int:
    args = parse_args()

    audio_path = Path(args.audio_input) if args.audio_input else None
    fallback_text = ""
    if args.text_file:
        tf = Path(args.text_file)
        if tf.is_file():
            fallback_text = tf.read_text(encoding="utf-8", errors="replace").strip()

    metadata = {}
    if args.meta_json:
        mf = Path(args.meta_json)
        if mf.is_file():
            try:
                loaded = json.loads(mf.read_text(encoding="utf-8"))
                if isinstance(loaded, dict):
                    metadata = loaded
            except Exception:
                metadata = {}

    transcript_res = transcribe_input(
        audio_path=audio_path,
        fallback_text=fallback_text,
        provider=args.provider,
        language=args.language,
    )
    raw_text = str(transcript_res.get("raw_text") or "").strip()
    if not raw_text:
        raise RuntimeError("Transkrip suara kosong. Pastikan audio jelas atau teks transkrip tidak kosong.")

    doc = build_notulen_document(
        raw_text=raw_text,
        metadata=metadata,
        transcript_meta=transcript_res,
        llm_provider=args.llm_provider,
    )

    out_path = Path(args.output_path)
    out_path.parent.mkdir(parents=True, exist_ok=True)
    tmp_path = out_path.with_suffix(out_path.suffix + ".tmp")
    tmp_path.write_text(json.dumps(doc, ensure_ascii=False, indent=2), encoding="utf-8")
    tmp_path.replace(out_path)

    print(
        json.dumps(
            {
                "ok": True,
                "output": str(out_path),
                "has_tables": doc["has_tables"],
                "table_count": len(doc["tables"]),
                "section_count": len(doc["sections"]),
                "provider": doc["provider"],
            },
            ensure_ascii=False,
        )
    )
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception as exc:
        sys.stderr.write(f"[Ilmuna Notes Pipeline Error] {exc}\n")
        sys.exit(1)
