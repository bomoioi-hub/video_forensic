"""Penyimpanan frame: turunan JPEG untuk galeri, dan PNG lossless untuk frame yang diminta khusus."""
from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np

from core import proc
from core.util import sha256


def pick(frames: dict, interval: float, limit: int, wanted: dict[int, str]) -> tuple[dict[int, str], bool]:
    """Pilih nomor frame yang disimpan. 'wanted' (adegan, temuan) selalu diprioritaskan."""
    count, pts = frames["count"], frames["pts"]
    if interval <= 0:
        regular = list(range(count))
    else:
        marks = np.arange(pts[0], pts[-1] + 1e-9, interval)
        regular = sorted(set(np.clip(np.searchsorted(pts, marks - 1e-6), 0, count - 1).tolist()))
    chosen = dict(list(sorted(wanted.items()))[:limit])
    room = limit - len(chosen)
    regular = [f for f in regular if f not in chosen]
    capped = len(regular) > room
    if capped:
        regular = [regular[i] for i in np.linspace(0, len(regular) - 1, room).round().astype(int)] if room > 0 else []
    chosen.update({f: "interval" for f in regular})
    return dict(sorted(chosen.items())), capped


def save(path: Path, frames: dict, chosen: dict[int, str], size: tuple[int, int], outdir: Path, progress) -> list[dict]:
    """Dekode berurutan sekali jalan dan tulis hanya frame terpilih."""
    (outdir / "frames").mkdir(parents=True, exist_ok=True)
    (outdir / "thumbs").mkdir(exist_ok=True)
    width, height = size
    numbers = sorted(chosen)
    # Ekspresi select dibagi agar tidak melampaui batas panjang baris perintah Windows.
    rows: list[dict] = []
    dense = len(numbers) > 150
    if dense:
        stream = ((i, b) for i, b in enumerate(proc.raw_frames(path, width, height, "bgr24", 3)))
    else:
        expr = "+".join(f"eq(n\\,{n})" for n in numbers)
        stream = zip(numbers, proc.raw_frames(path, width, height, "bgr24", 3, f"select='{expr}'"))
    for number, buf in stream:
        if number not in chosen:
            continue
        image = np.frombuffer(buf, np.uint8).reshape(height, width, 3)
        name = f"{number:08d}.jpg"
        ok, data = cv2.imencode(".jpg", image, [cv2.IMWRITE_JPEG_QUALITY, 95])
        (outdir / "frames" / name).write_bytes(data.tobytes())
        tw = 240
        thumb = cv2.resize(image, (tw, max(2, round(height * tw / width))), interpolation=cv2.INTER_AREA)
        (outdir / "thumbs" / name).write_bytes(cv2.imencode(".jpg", thumb, [cv2.IMWRITE_JPEG_QUALITY, 80])[1].tobytes())
        rows.append({"frame_number": number, "timestamp": float(frames["pts"][number]), "file": f"frames/{name}",
                     "thumb": f"thumbs/{name}", "width": width, "height": height, "reason": chosen[number],
                     "pict_type": str(frames["types"][number]), "sha256": sha256(outdir / "frames" / name)})
        if len(rows) % 10 == 0:
            progress(len(rows) / len(numbers))
        if number >= numbers[-1]:
            break
    return rows


SEEKABLE = {".mp4", ".mov", ".m4v", ".mkv", ".webm"}


def single_png(path: Path, number: int, target: Path, time: float | None = None) -> None:
    """Ekstrak tepat satu frame pada resolusi asli, lossless.

    Bila timestamp frame diketahui dan container mendukung pencarian, FFmpeg melompat ke keyframe beberapa detik
    sebelumnya lalu memilih frame menurut timestamp aslinya. Selain itu video didekode dari awal menurut nomor frame.
    """
    target.parent.mkdir(parents=True, exist_ok=True)
    temp = target.with_name(target.stem + ".part.png")
    seek, pick = [], f"eq(n\\,{int(number)})"
    if time is not None and number > 250 and path.suffix.lower() in SEEKABLE:
        start = float(proc.ffprobe_json(path, ["-show_entries", "format=start_time"]).get("format", {}).get("start_time") or 0)
        seek, pick = ["-copyts", "-ss", f"{max(0.0, time - start - 1):.6f}", "-noaccurate_seek"], f"gte(t\\,{time - 0.0015:.6f})"
    proc.ffmpeg([*seek, *proc.input_args(path), "-map", "0:v:0", "-vf", f"select='{pick}'", "-fps_mode", "passthrough",
                 "-frames:v", "1", "-update", "1", f"file:{temp}"], timeout=600)
    if not temp.is_file():
        raise proc.MediaError(f"Frame {number} tidak dapat diekstrak.")
    temp.replace(target)
