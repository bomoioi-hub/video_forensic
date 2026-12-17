"""Registri model deteksi. Model ditemukan dari berkas manifest.json; tidak ada model yang dibundel atau diada-adakan."""
from __future__ import annotations

import json
import re
from pathlib import Path

from core import config
from core.util import sha256

REQUIRED = ("id", "name", "version", "license", "source", "task", "file", "input", "output")
TASKS = ("deepfake", "face_swap", "face_manipulation", "synthetic_face", "ai_generated")


def _check(folder: Path) -> dict:
    """Validasi satu folder model dan jelaskan mengapa ia belum dapat dipakai."""
    entry = {"folder": folder.name, "status": "INVALID", "message": ""}
    try:
        manifest = json.loads((folder / "manifest.json").read_text(encoding="utf-8"))
    except (OSError, ValueError) as exc:
        return {**entry, "id": folder.name, "message": f"manifest.json tidak dapat dibaca: {exc}"}
    entry.update({k: manifest.get(k) for k in (*REQUIRED, "scope", "threshold", "sha256", "limitations", "evaluation")})
    missing = [k for k in REQUIRED if not manifest.get(k)]
    if missing:
        return {**entry, "message": "Kunci wajib belum diisi: " + ", ".join(missing)}
    if not re.fullmatch(r"[a-z0-9][a-z0-9._-]{0,60}", manifest["id"]):
        return {**entry, "message": "id hanya boleh memuat huruf kecil, angka, titik, garis bawah, dan tanda hubung."}
    if manifest["task"] not in TASKS:
        return {**entry, "message": "task harus salah satu dari: " + ", ".join(TASKS)}
    weights = (folder / manifest["file"]).resolve()
    if folder.resolve() not in weights.parents or weights.suffix.lower() != ".onnx":
        return {**entry, "message": "file harus berkas .onnx di dalam folder model."}
    if not weights.is_file():
        return {**entry, "status": "MODEL NOT CONFIGURED", "message": f"Berkas bobot {manifest['file']} belum dipasang."}
    digest = sha256(weights)
    if manifest.get("sha256") and manifest["sha256"].lower() != digest:
        return {**entry, "message": "SHA-256 berkas bobot tidak sama dengan manifest."}
    return {**entry, "status": "READY", "message": "Siap digunakan.", "sha256": digest, "path": str(weights)}


def discover() -> list[dict]:
    root = config.models_dir()
    if not root.is_dir():
        return []
    return [_check(f) for f in sorted(root.iterdir()) if f.is_dir() and (f / "manifest.json").is_file()]


def public(entry: dict) -> dict:
    return {k: v for k, v in entry.items() if k != "path"}
