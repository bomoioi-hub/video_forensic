"""Satu lintasan dekode yang menghitung seluruh metrik antar-frame sekaligus."""
from __future__ import annotations

from pathlib import Path
from typing import Callable

import cv2
import numpy as np

from core import proc

THUMB = 32        # sisi sidik luma untuk pencarian segmen berulang
FLOW_WIDTH = 240  # lebar frame untuk optical flow


def fit(width: int, height: int, target: int) -> tuple[int, int]:
    """Ukuran kerja genap yang mempertahankan rasio dan tidak memperbesar gambar."""
    target = min(target, width)
    return max(16, target // 2 * 2), max(16, round(height * target / width / 2) * 2)


def phash(gray: np.ndarray) -> int:
    """Perceptual hash 64 bit: tanda koefisien DCT frekuensi rendah terhadap mediannya."""
    dct = cv2.dct(cv2.resize(gray, (32, 32), interpolation=cv2.INTER_AREA).astype(np.float32))[:8, :8].ravel()
    bits = dct > np.median(dct[1:])
    return int.from_bytes(np.packbits(bits).tobytes(), "big")


def ssim(a: np.ndarray, b: np.ndarray) -> float:
    """Structural Similarity (Wang dkk., 2004) dengan jendela Gaussian 11x11."""
    a, b = a.astype(np.float32), b.astype(np.float32)
    blur = lambda x: cv2.GaussianBlur(x, (11, 11), 1.5)
    ma, mb = blur(a), blur(b)
    va, vb, cov = blur(a * a) - ma * ma, blur(b * b) - mb * mb, blur(a * b) - ma * mb
    c1, c2 = 6.5025, 58.5225
    return float((((2 * ma * mb + c1) * (2 * cov + c2)) / ((ma * ma + mb * mb + c1) * (va + vb + c2))).mean())


def hist(bgr: np.ndarray) -> np.ndarray:
    hsv = cv2.cvtColor(bgr, cv2.COLOR_BGR2HSV)
    h = cv2.calcHist([hsv], [0, 1, 2], None, [12, 6, 8], [0, 180, 0, 256, 0, 256]).ravel()
    return h / max(h.sum(), 1)


def scan(path: Path, width: int, height: int, count: int, step: int, target: int,
         progress: Callable[[float], None]) -> dict:
    w, h = fit(width, height, target)
    fw, fh = fit(w, h, FLOW_WIDTH)
    n = (count + step - 1) // step
    names = ("luma", "contrast", "saturation", "sharpness", "mad", "ssim", "hist_distance", "flow", "flow_x", "flow_y")
    series = {k: np.full(n, np.nan) for k in names}
    hashes = np.zeros(n, np.uint64)
    thumbs = np.zeros((n, THUMB, THUMB), np.uint8)
    select = f"select='not(mod(n\\,{step}))'" if step > 1 else ""

    prev_gray = prev_small = prev_hist = None
    done = 0
    for i, buf in enumerate(proc.raw_frames(path, w, h, "bgr24", 3, select)):
        if i >= n:
            break
        bgr = np.frombuffer(buf, np.uint8).reshape(h, w, 3)
        gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)
        small = cv2.resize(gray, (fw, fh), interpolation=cv2.INTER_AREA)
        mean, std = cv2.meanStdDev(gray)
        series["luma"][i], series["contrast"][i] = mean[0, 0], std[0, 0]
        series["saturation"][i] = cv2.mean(cv2.cvtColor(bgr, cv2.COLOR_BGR2HSV))[1]
        series["sharpness"][i] = cv2.Laplacian(gray, cv2.CV_32F).var()
        current = hist(bgr)
        hashes[i] = phash(gray)
        thumbs[i] = cv2.resize(gray, (THUMB, THUMB), interpolation=cv2.INTER_AREA)
        if prev_gray is not None:
            series["mad"][i] = cv2.norm(gray, prev_gray, cv2.NORM_L1) / gray.size
            series["ssim"][i] = ssim(small, prev_small)
            series["hist_distance"][i] = cv2.compareHist(prev_hist, current, cv2.HISTCMP_BHATTACHARYYA)
            flow = cv2.calcOpticalFlowFarneback(prev_small, small, None, 0.5, 3, 15, 2, 5, 1.1, 0)
            scale = width / fw  # nyatakan dalam piksel resolusi asli
            series["flow"][i] = float(cv2.magnitude(flow[..., 0], flow[..., 1]).mean()) * scale
            series["flow_x"][i] = float(np.median(flow[..., 0])) * scale
            series["flow_y"][i] = float(np.median(flow[..., 1])) * scale
        prev_gray, prev_small, prev_hist = gray, small, current
        done = i + 1
        if i % 50 == 0:
            progress(done / n)
    if not done:
        raise proc.MediaError("FFmpeg tidak menghasilkan frame untuk dianalisis.")
    return {"n": done, "step": step, "size": (w, h), "hashes": hashes[:done], "thumbs": thumbs[:done],
            **{k: v[:done] for k, v in series.items()}}
