"""Fungsi kecil yang dipakai bersama."""
from __future__ import annotations

import hashlib
import json
import math
import os
import re
from pathlib import Path

import numpy as np

from core import config


class PathError(ValueError):
    pass


def safe_path(relative: str, must_exist: bool = False) -> Path:
    """Ubah jalur relatif menjadi jalur absolut yang dipastikan berada di dalam storage root."""
    root = config.storage_root()
    if not relative or "\x00" in relative or Path(relative).is_absolute() or ":" in relative:
        raise PathError("Jalur tidak diizinkan.")
    target = (root / relative).resolve()
    if root != target and root not in target.parents:
        raise PathError("Jalur berada di luar direktori penyimpanan.")
    if must_exist and not target.is_file():
        raise PathError("Berkas tidak ditemukan.")
    return target


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with open(path, "rb") as handle:
        while chunk := handle.read(4 << 20):
            digest.update(chunk)
    return digest.hexdigest()


def jsonable(value):
    """NumPy -> tipe Python; NaN/inf -> None agar JSON tetap sah."""
    if isinstance(value, dict):
        return {str(k): jsonable(v) for k, v in value.items()}
    if isinstance(value, (list, tuple)):
        return [jsonable(v) for v in value]
    if isinstance(value, np.ndarray):
        return jsonable(value.tolist())
    if isinstance(value, np.bool_):
        return bool(value)
    if isinstance(value, np.integer):
        return int(value)
    if isinstance(value, (float, np.floating)):
        number = float(value)
        return round(number, 6) if math.isfinite(number) else None
    return value


def write_json(path: Path, data) -> None:
    """Tulis secara atomik agar pembaca tidak pernah melihat JSON setengah jadi."""
    temp = path.with_suffix(path.suffix + ".tmp")
    temp.write_text(json.dumps(jsonable(data), ensure_ascii=False, allow_nan=False), encoding="utf-8")
    for attempt in range(20):
        try:
            os.replace(temp, path)
            return
        except PermissionError:  # Windows: berkas sedang dibaca proses lain
            if attempt == 19:
                raise
            import time
            time.sleep(0.05)


def to_float(value, default=None):
    try:
        number = float(value)
        return number if math.isfinite(number) else default
    except (TypeError, ValueError):
        return default


def ratio(value, default=None):
    """'30000/1001' -> 29.97"""
    try:
        num, den = str(value).split("/")
        return float(num) / float(den) if float(den) else default
    except ValueError:
        return to_float(value, default)


def robust_z(values: np.ndarray) -> np.ndarray:
    """Skor-z berbasis median dan MAD; tahan terhadap pencilan."""
    values = np.asarray(values, float)
    med = np.nanmedian(values)
    mad = np.nanmedian(np.abs(values - med)) * 1.4826
    return (values - med) / max(mad, 1e-6)


def rolling_median(values: np.ndarray, half: int) -> np.ndarray:
    from scipy.ndimage import median_filter
    return median_filter(np.asarray(values, float), size=2 * half + 1, mode="nearest")


def finding(method: str, domain: str, category: str, severity: str, title: str, observation: str,
            interpretation: str, t0=None, t1=None, f0=None, f1=None, **metrics) -> dict:
    """Satu anomali. 'observation' hanya fakta terukur; 'interpretation' penjelasan teknisnya."""
    # Angka desimal ditulis dengan koma; timecode, versi, dan alamat tidak disentuh.
    observation = re.sub(r"(?<![\d:.])(\d+)\.(\d+)(?!\d|\.\d)", r"\1,\2", observation)
    return {
        "method": method, "domain": domain, "category": category, "severity": severity, "title": title,
        "observation": observation, "interpretation": interpretation,
        "start_time": t0, "end_time": t1 if t1 is not None else t0,
        "start_frame": f0, "end_frame": f1 if f1 is not None else f0, "metrics": metrics,
    }
