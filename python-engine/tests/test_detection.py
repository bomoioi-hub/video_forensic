"""Kebenaran hasil terhadap video yang manipulasinya diketahui persis."""
import json

import numpy as np

from core.util import jsonable


def found(result, *categories, strong=True):
    return [f for f in result["findings"] if f["category"] in categories and (not strong or f["severity"] in ("medium", "high"))]


def test_normal_video_has_no_anomaly(results):
    assert [f for f in results("normal")["findings"] if f["severity"] != "info"] == []


def test_frame_freeze_and_repeated_segment(results):
    r = results("duplicated")
    frozen = found(r, "frozen_frames")
    assert [(f["start_frame"], f["end_frame"]) for f in frozen] == [(60, 69)]
    repeat = found(r, "repeated_segment")
    assert len(repeat) == 1
    assert abs(repeat[0]["start_frame"] - 120) <= 2 and abs(repeat[0]["end_frame"] - 159) <= 2
    assert abs(repeat[0]["metrics"]["source_start_frame"] - 20) <= 2


def test_edges_of_copied_segment_are_not_counted_as_second_evidence(results):
    r = results("duplicated")
    jumps = found(r, "temporal_jump", strong=False)
    assert jumps and all(f["severity"] == "low" and f["metrics"]["edge_of_duplicate"] for f in jumps)


def test_decimal_comma_keeps_timecodes():
    from core.util import finding
    text = finding("m", "visual", "c", "low", "t", "Beda 0.22, pada 00:00:04.800, versi 6.1.1, nilai 5.78.", "i")["observation"]
    assert text == "Beda 0,22, pada 00:00:04.800, versi 6.1.1, nilai 5,78."


def test_scene_detection_without_false_splice(results):
    r = results("scene_changes")
    assert [s["start_frame"] for s in r["scenes"]] == [0, 75, 150]
    assert sum(s["duration"] for s in r["scenes"]) == np.round(9.0, 2)
    assert found(r, "splice_candidate", "temporal_jump", "frame_insertion") == []


def test_audio_cut(results):
    r = results("audio_cut")
    zero = found(r, "digital_silence")
    assert len(zero) == 1 and abs(zero[0]["start_time"] - 3.0) < 0.05 and abs(zero[0]["end_time"] - 3.5) < 0.05
    shift = found(r, "noise_floor_shift")
    assert len(shift) == 1 and abs(shift[0]["start_time"] - 5.5) < 0.2


def test_compression_change(results):
    r = results("compression_change")
    splice = found(r, "splice_candidate")
    assert len(splice) == 1 and abs(splice[0]["start_frame"] - 100) <= 2
    assert "noise" in splice[0]["metrics"]["signs"]


def test_splice_found_without_visual_jump(root, videos, monkeypatch):
    """Skor lompatan pada video ini tepat di sekitar ambang dan berbeda antar-mesin; deteksi tidak boleh bergantung padanya."""
    from analyzers import pipeline, temporal
    monkeypatch.setattr(temporal, "deletions", lambda *a, **k: ([], {}))
    r = pipeline.run(videos["compression_change"], root / "out" / "nojump", {}, [], lambda p, s: None)
    assert [f["start_frame"] for f in found(r, "noise_shift")] == [100]
    splice = found(r, "splice_candidate")
    assert [f["start_frame"] for f in splice] == [100] and {"noise", "bitrate"} <= set(splice[0]["metrics"]["signs"])


def test_weaker_noise_shift_is_detected_but_steady_noise_is_not():
    """Deret noise sungguhan dari video uji yang di-encode FFmpeg 8: perubahannya lebih lemah, tetapi nisbahnya hampir dua kali."""
    from analyzers import appearance
    from analyzers.temporal import Clock
    values = np.array([1.29, 0.87, 0.82, 0.83, 0.88, 0.87, 0.85, 0.76, 0.59, 0.43, 0.44, 0.45, 0.45, 0.48, 0.47, 0.47, 0.45])
    frames = {"count": 200, "pts": np.arange(200) / 25}
    scan = {"n": 200, "mad": np.where(np.arange(200) == 100, 4.0, 2.0)}
    scene = [{"start_frame": 0}]

    def shifts(noise):
        native = {"frame": np.arange(17) * 12, "noise": noise, "every": 12}
        return [f["start_frame"] for f in appearance.noise(native, frames, scene, scan, Clock(frames, 1))[0]]
    assert shifts(values) == [100]
    assert shifts(np.full(17, 0.85) + np.tile([0.05, -0.05], 9)[:17]) == []


def test_insertion(results):
    hit = found(results("inserted"), "frame_insertion")
    assert [(f["start_frame"], f["end_frame"]) for f in hit] == [(90, 93)]


def test_deletion(results):
    assert [f["start_frame"] for f in found(results("deleted"), "temporal_jump")] == [100]


def test_result_structure_is_complete(results):
    r = results("normal")
    json.dumps(jsonable(r), allow_nan=False)
    codes = {m["code"] for m in r["methods"]}
    assert {"frame_duplication", "frame_insertion", "frame_deletion", "video_splicing", "compression_analysis", "error_level_analysis",
            "optical_flow", "noise_analysis", "color_lighting", "deepfake_detection", "av_sync"} <= codes
    for m in r["methods"]:
        assert m["limitations"] and m["interpretation"] and m["result"] and "parameters" in m
    assert r["deepfake"][0]["status"] == "MODEL NOT CONFIGURED"
    assert next(m for m in r["methods"] if m["code"] == "deepfake_detection")["status"] == "skipped"


def test_analysis_is_reproducible(root, videos, results):
    from analyzers import pipeline
    again = pipeline.run(videos["duplicated"], root / "out" / "again", {}, [], lambda p, s: None)
    assert jsonable(again["findings"]) == jsonable(results("duplicated")["findings"])


def test_files_written(root, results):
    r = results("normal")
    folder = root / "out" / "normal"
    assert all((folder / f["file"]).is_file() and (folder / f["thumb"]).is_file() for f in r["frames"]["extracted"])
    assert all((folder / c).is_file() for c in r["charts"].values())
    assert len((folder / "frames.csv").read_text().splitlines()) == 201


def test_video_without_audio(root):
    import synth
    from analyzers import pipeline
    path = synth.encode(root / "videos" / "mute.mp4", synth.scene(40))
    r = pipeline.run(path, root / "out" / "mute", {"extract_interval": 0}, [], lambda p, s: None)
    assert r["audio"] is None and r["audio_note"]
    assert len(r["frames"]["extracted"]) == 40
    assert next(m for m in r["methods"] if m["code"] == "audio_splicing")["status"] == "skipped"
