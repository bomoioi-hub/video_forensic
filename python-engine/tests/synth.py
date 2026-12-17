"""Pembuat video uji sintetis. Semua gambar dan suara dihitung di sini; tidak ada materi pihak ketiga (CC0)."""
from __future__ import annotations

import subprocess
import sys
from pathlib import Path

import cv2
import numpy as np
from scipy.io import wavfile
from scipy.signal import butter, lfilter

ENGINE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ENGINE))
from core import config  # noqa: E402

W, H, FPS, SR = 640, 360, 25, 44100


def texture(seed: int, hue: int) -> np.ndarray:
    """Latar bertekstur alami (noise multiskala) yang lebih besar dari frame agar dapat digeser."""
    rng = np.random.default_rng(seed)
    out = np.zeros((H + 200, W + 400), np.float32)
    for cell, gain in ((8, 18), (24, 30), (80, 50)):
        small = rng.random((out.shape[0] // cell + 2, out.shape[1] // cell + 2)).astype(np.float32)
        out += gain * cv2.resize(small, (out.shape[1], out.shape[0]), interpolation=cv2.INTER_CUBIC)
    value = cv2.normalize(out, None, 40, 200, cv2.NORM_MINMAX).astype(np.uint8)
    hsv = np.dstack([np.full_like(value, hue), np.full_like(value, 90), value])
    return cv2.cvtColor(hsv, cv2.COLOR_HSV2BGR)


def scene(frames: int, seed: int = 1, hue: int = 100, sigma: float = 3.0, start: int = 0) -> list[np.ndarray]:
    """Kamera bergeser perlahan, tiga objek bergerak dengan lintasan tak berulang, dan noise sensor tiap frame."""
    bg, rng = texture(seed, hue), np.random.default_rng(seed + 1000)
    result = []
    for k in range(start, start + frames):
        x, y = 40 + 1.1 * k % 300, 60 + 25 * np.sin(k / 37)
        image = cv2.warpAffine(bg, np.float32([[1, 0, -x], [0, 1, -y]]), (W, H), borderMode=cv2.BORDER_REFLECT).copy()
        for j, color in enumerate(((60, 70, 220), (60, 190, 230), (220, 230, 235))):
            cx = int(W / 2 + (200 - 40 * j) * np.sin(k / (23 + 7.3 * j) + j + seed))
            cy = int(H / 2 + (110 - 20 * j) * np.cos(k / (31 + 5.1 * j) + 2 * j))
            cv2.circle(image, (cx, cy), 26 + 8 * j, color, -1, cv2.LINE_AA)
        noise = rng.normal(0, sigma, image.shape).astype(np.float32)
        result.append(np.clip(image.astype(np.float32) + noise, 0, 255).astype(np.uint8))
    return result


def sound(seconds: float, seed: int = 5, level: float = 0.01) -> np.ndarray:
    """Noise ruangan ditambah letupan bernada mirip ucapan."""
    rng = np.random.default_rng(seed)
    n = int(seconds * SR)
    t = np.arange(n) / SR
    room = lfilter(*butter(2, 3000 / (SR / 2)), rng.normal(0, 1, n)) * level * 2.5
    envelope = np.clip(np.sin(2 * np.pi * 1.3 * t) * np.sin(2 * np.pi * 0.31 * t + 1), 0, 1) ** 1.5
    tone = sum(np.sin(2 * np.pi * f * t + 2 * np.sin(2 * np.pi * 3 * t)) / (i + 1) for i, f in enumerate((170, 340, 510, 680, 1360)))
    return np.clip(room + 0.12 * envelope * tone, -0.95, 0.95)


def encode(path: Path, images: list[np.ndarray], audio: np.ndarray | None = None, crf: int = 20, extra: list[str] = (), codec: str = "libx264",
           audio_codec: str = "aac") -> Path:
    path.parent.mkdir(parents=True, exist_ok=True)
    cmd = [config.ffmpeg(), "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "bgr24", "-s", f"{images[0].shape[1]}x{images[0].shape[0]}", "-r", str(FPS), "-i", "pipe:0"]
    if audio is not None:
        wav = path.with_suffix(".tmp.wav")
        wavfile.write(wav, SR, (audio * 32767).astype(np.int16))
        cmd += ["-i", str(wav), "-c:a", audio_codec, "-b:a", "128k"]
    cmd += ["-c:v", codec, *(["-crf", str(crf), "-preset", "fast", "-pix_fmt", "yuv420p"] if codec == "libx264" else ["-q:v", "4"]), *extra, str(path)]
    subprocess.run(cmd, input=b"".join(i.tobytes() for i in images), check=True)
    if audio is not None:
        wav.unlink()
    return path


def normal(folder):
    return encode(folder / "01_normal.mp4", scene(200), sound(8))


def duplicated(folder):
    """Frame 60-69 membeku pada frame 59; frame 120-159 menyalin frame 20-59."""
    f = scene(200)
    f[60:70] = [f[59]] * 10
    f[120:160] = f[20:60]
    return encode(folder / "02_frame_duplikat.mp4", f, sound(8))


def scene_changes(folder):
    """Pergantian adegan pada frame 75 dan 150."""
    return encode(folder / "03_pergantian_adegan.mp4", scene(75, 1, 100) + scene(75, 2, 20) + scene(75, 3, 150), sound(9))


def audio_cut(folder):
    """Nol digital 3.0-3.5 detik; mulai 5.5 detik latar akustik berganti."""
    a = sound(8)
    a[int(5.5 * SR):] = sound(2.5, 9, 0.06)
    a[int(3.0 * SR):int(3.5 * SR)] = 0
    return encode(folder / "04_audio_terpotong.mkv", scene(200), a, audio_codec="pcm_s16le")


def compression_change(folder, final_crf=18):
    """Frame 100 dst. berasal dari versi berkompresi sangat kuat, lalu keduanya di-encode ulang."""
    f = scene(200)
    weak = encode(folder / "tmp_weak.mp4", f, crf=42)
    cap = cv2.VideoCapture(str(weak))
    low = []
    while (got := cap.read())[0]:
        low.append(got[1])
    cap.release()
    weak.unlink()
    return encode(folder / "05_kompresi_berbeda.mp4", f[:100] + low[100:], sound(8), crf=final_crf)


def inserted(folder):
    """Empat frame asing disisipkan mulai frame 90."""
    f = scene(180)
    return encode(folder / "06_sisipan_frame.mp4", f[:90] + scene(4, 7, 10) + f[90:], sound(7.36))


def deleted(folder):
    """Dua puluh lima frame dihapus setelah frame 99."""
    f = scene(225)
    return encode(folder / "07_frame_dihapus.mp4", f[:100] + f[125:], sound(8))


ALL = (normal, duplicated, scene_changes, audio_cut, compression_change, inserted, deleted)

if __name__ == "__main__":
    target = Path(sys.argv[1] if len(sys.argv) > 1 else "samples")
    for make in ALL:
        print(make(target))
