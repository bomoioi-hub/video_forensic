"""Deteksi adegan dengan PySceneDetect (ContentDetector)."""
from __future__ import annotations

from pathlib import Path

from scenedetect import ContentDetector, SceneManager, open_video


def detect(path: Path, threshold: float, width: int, frames: dict) -> list[dict]:
    video = open_video(str(path))
    manager = SceneManager()
    manager.auto_downscale = True
    manager.add_detector(ContentDetector(threshold=threshold, min_scene_len=10))
    manager.detect_scenes(video, show_progress=False)
    cuts = sorted({start.frame_num for start, _ in manager.get_scene_list() if 0 < start.frame_num < frames["count"]})
    edges = [0, *cuts, frames["count"]]
    pts, tail = frames["pts"], frames["median_interval"]
    scenes = []
    for number, (a, b) in enumerate(zip(edges[:-1], edges[1:]), 1):
        end = float(pts[b]) if b < frames["count"] else float(pts[-1] + tail)
        scenes.append({"number": number, "start_frame": a, "end_frame": b - 1, "start_time": float(pts[a]),
                       "end_time": end, "duration": end - float(pts[a])})
    return scenes
