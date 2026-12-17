"""Indeks frame: satu baris per frame hasil dekode, lengkap dengan timestamp, tipe, dan ukuran paket."""
from __future__ import annotations

from pathlib import Path

import numpy as np

from core import proc
from core.util import to_float


def build(path: Path) -> dict:
    pts, types, sizes, keys, changes = [], [], [], [], []
    last_size = None
    rows = proc.ffprobe_lines(path, ["-select_streams", "v:0", "-show_entries",
                                     "frame=pts_time,best_effort_timestamp_time,pict_type,pkt_size,key_frame,width,height"])
    for row in rows:
        if "pict_type" not in row:
            continue
        time = to_float(row.get("best_effort_timestamp_time"), to_float(row.get("pts_time")))
        number = len(pts)
        pts.append(np.nan if time is None else time)
        types.append(row["pict_type"][:1] or "?")
        sizes.append(to_float(row.get("pkt_size"), 0.0))
        keys.append(row.get("key_frame") == "1")
        size = f"{row.get('width')}x{row.get('height')}"
        if last_size and size != last_size:
            changes.append({"frame": number, "time": time, "size": size})
        last_size = size
    if not pts:
        raise proc.MediaError("Tidak ada frame video yang dapat didekode dari berkas ini.")

    pts = np.asarray(pts, float)
    missing = int(np.isnan(pts).sum())
    if missing:
        known = np.flatnonzero(~np.isnan(pts))
        pts = np.interp(np.arange(len(pts)), known, pts[known]) if len(known) > 1 else np.arange(len(pts)) / 25.0
    span = pts[-1] - pts[0]
    interval = float(np.median(np.diff(pts))) if len(pts) > 1 else 0.0
    return {"count": len(pts), "pts": pts, "types": np.asarray(types), "sizes": np.asarray(sizes), "keys": np.asarray(keys),
            "resolution_changes": changes, "missing_pts": missing, "median_interval": interval,
            "measured_fps": float((len(pts) - 1) / span) if span > 0 else None}
