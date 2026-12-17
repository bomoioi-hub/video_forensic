"""Konfigurasi engine. Dibaca dari environment, lalu dari berkas .env milik Laravel (hanya kunci VFA_*)."""
from __future__ import annotations

import os
from functools import lru_cache
from pathlib import Path

ENGINE_VERSION = "1.0.0"
ENGINE_DIR = Path(__file__).resolve().parents[1]
PROJECT_DIR = ENGINE_DIR.parent


@lru_cache(maxsize=1)
def _dotenv() -> dict:
    values: dict[str, str] = {}
    env_file = PROJECT_DIR / ".env"
    if env_file.is_file():
        for line in env_file.read_text(encoding="utf-8", errors="replace").splitlines():
            line = line.strip()
            if not line.startswith("VFA_") or "=" not in line:
                continue
            key, value = line.split("=", 1)
            values[key.strip()] = value.strip().strip('"').strip("'")
    return values


def get(key: str, default: str = "") -> str:
    return os.environ.get(key) or _dotenv().get(key) or default


def storage_root() -> Path:
    """Satu-satunya pohon direktori yang boleh dibaca dan ditulis engine."""
    return Path(get("VFA_STORAGE_ROOT", str(PROJECT_DIR / "storage" / "app" / "private"))).resolve()


def ffmpeg() -> str:
    return get("VFA_FFMPEG", "ffmpeg")


def ffprobe() -> str:
    return get("VFA_FFPROBE", "ffprobe")


def token() -> str:
    return get("VFA_ENGINE_TOKEN")


def models_dir() -> Path:
    return Path(get("VFA_MODELS_DIR", str(ENGINE_DIR / "models"))).resolve()


def max_jobs() -> int:
    return max(1, int(get("VFA_ENGINE_MAX_JOBS", "1")))


# Nilai bawaan seluruh parameter pemeriksaan. Nilai aktual dicatat pada setiap hasil.
DEFAULT_PARAMS: dict = {
    "analysis_width": 480,        # lebar frame kerja (piksel) untuk metrik antar-frame
    "frame_step": 1,              # 1 = seluruh frame; N = setiap frame ke-N
    "max_frames": 60000,          # batas frame; jika terlampaui, frame_step dinaikkan otomatis
    "extract_interval": 1.0,      # detik antar frame yang disimpan; 0 = seluruh frame
    "max_extracted": 600,         # batas berkas frame tersimpan
    "scene_threshold": 27.0,      # ambang ContentDetector PySceneDetect
    "noise_samples_per_second": 2.0,
    "ela_quality": 90,
    "ela_samples": 6,
    "silence_db": -50.0,
    "silence_min": 0.30,
    "audio_max_sr": 48000,
    "run_audio": True,
    "run_deepfake": True,
    "deepfake_interval": 1.0,
    "deepfake_max_frames": 120,
}

_LIMITS = {
    "analysis_width": (160, 1920), "frame_step": (1, 1000), "max_frames": (100, 2_000_000),
    "extract_interval": (0.0, 3600.0), "max_extracted": (1, 20000), "scene_threshold": (1.0, 100.0),
    "noise_samples_per_second": (0.1, 30.0), "ela_quality": (50, 98), "ela_samples": (0, 60),
    "silence_db": (-100.0, -10.0), "silence_min": (0.05, 30.0), "audio_max_sr": (8000, 96000),
    "deepfake_interval": (0.05, 600.0), "deepfake_max_frames": (1, 5000),
}


def clean_params(raw: dict | None) -> dict:
    """Gabungkan parameter pengguna dengan nilai bawaan; tolak kunci asing dan nilai di luar batas."""
    params = dict(DEFAULT_PARAMS)
    for key, value in (raw or {}).items():
        if key not in DEFAULT_PARAMS or value is None:
            continue
        default = DEFAULT_PARAMS[key]
        if isinstance(default, bool):
            params[key] = value in (True, 1, "1", "true", "on")
            continue
        number = type(default)(float(value))
        low, high = _LIMITS[key]
        if not low <= number <= high:
            raise ValueError(f"Parameter {key}={value} di luar rentang {low}..{high}")
        params[key] = number
    return params
