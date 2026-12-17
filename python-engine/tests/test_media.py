"""Pembacaan format, metadata, dan ketepatan nomor frame."""
import cv2
import numpy as np
import pytest

from core import config, proc
from core.util import PathError, safe_path, sha256
from frame_analysis import extract, index
from metadata import probe

FORMATS = {"mp4": ("libx264", "aac"), "mov": ("libx264", "aac"), "m4v": ("libx264", "aac"), "mkv": ("libx264", "aac"), "flv": ("libx264", "aac"),
           "avi": ("mpeg4", "mp3"), "wmv": ("wmv2", "wmav2"), "mpeg": ("mpeg2video", "mp2"), "webm": ("libvpx", "libvorbis")}


@pytest.mark.parametrize("ext", FORMATS)
def test_every_supported_format(root, ext):
    import synth
    from analyzers import pipeline
    codec, audio = FORMATS[ext]
    path = synth.encode(root / "formats" / f"a.{ext}", synth.scene(50), synth.sound(2), codec=codec, audio_codec=audio)
    r = pipeline.run(path, root / "formats" / ext, {"ela_samples": 1}, [], lambda p, s: None)
    assert abs(r["frames"]["count"] - 50) <= 1
    assert abs(r["frames"]["measured_fps"] - 25) < 0.6  # muxer AVI melewatkan satu slot di awal
    assert r["metadata"]["summary"]["video"]["width"] == 640
    assert r["audio"] is not None
    assert [f for f in r["findings"] if f["severity"] in ("medium", "high")] == []


def test_metadata_summary(videos):
    meta = probe.summarize(probe.probe(videos["normal"]))
    assert (meta["video"]["width"], meta["video"]["height"]) == (640, 360)
    assert meta["video"]["codec"] == "h264" and meta["video"]["pix_fmt"] == "yuv420p"
    assert meta["audio"]["sample_rate"] == 44100 and abs(meta["duration"] - 8) < 0.1


def test_missing_timestamp_is_only_info(results):
    f = next(f for f in results("normal")["findings"] if f["category"] == "timestamp_missing")
    assert f["severity"] == "info" and "bukan indikasi manipulasi" in f["interpretation"]


def test_single_frame_is_the_requested_frame(root, videos):
    """Bandingkan PNG hasil ekstraksi dengan dekode berurutan OpenCV sebagai pembanding independen."""
    target = root / "f" / "137.png"
    extract.single_png(videos["normal"], 137, target)
    cap = cv2.VideoCapture(str(videos["normal"]))
    for _ in range(138):
        ok, reference = cap.read()
    got = cv2.imread(str(target)).astype(int)
    assert np.abs(got - reference.astype(int)).mean() < 1.0


@pytest.mark.parametrize("ext", ["mp4", "mkv", "webm", "avi"])
def test_seeking_returns_same_frame_as_sequential_decode(root, ext):
    import synth
    codec, audio = FORMATS[ext]
    path = synth.encode(root / "seek" / f"s.{ext}", synth.scene(420), synth.sound(16.8), codec=codec, audio_codec=audio, extra=["-g", "60"])
    pts = index.build(path)["pts"]
    for n in (251, 299, 300, 301, 377, 419):
        extract.single_png(path, n, root / "seek" / f"{ext}{n}a.png", float(pts[n]))
        extract.single_png(path, n, root / "seek" / f"{ext}{n}b.png")
        assert (cv2.imread(str(root / "seek" / f"{ext}{n}a.png")) == cv2.imread(str(root / "seek" / f"{ext}{n}b.png"))).all(), (ext, n)


def test_out_of_range_frame(root, videos):
    with pytest.raises(proc.MediaError):
        extract.single_png(videos["normal"], 99999, root / "f" / "x.png")


def test_timestamp_gap_detected(root, videos):
    """Buang paket di tengah tanpa encoding ulang: timestamp asli menyisakan celah."""
    out = root / "videos" / "gap.mkv"
    allintra = root / "videos" / "intra.mkv"
    proc.ffmpeg(["-i", str(videos["normal"]), "-an", "-c:v", "mjpeg", "-q:v", "3", str(allintra)])
    proc.ffmpeg(["-i", str(allintra), "-c", "copy", "-bsf:v", "noise=drop='between(n,80,94)'", str(out)])
    frames = index.build(out)
    assert frames["count"] == 185
    from analyzers import pipeline
    r = pipeline.run(out, root / "out" / "gap", {}, [], lambda p, s: None)
    gap = [f for f in r["findings"] if f["category"] == "timestamp_gap"]
    assert len(gap) == 1 and gap[0]["metrics"]["equivalent_frames"] == 15


def test_playlist_disguised_as_video_is_refused(root):
    """Berkas HLS/concat berekstensi .mp4 tidak boleh membuat FFmpeg membuka berkas lain atau jaringan."""
    for body in ("#EXTM3U\n#EXTINF:10,\nfile:///etc/passwd\n#EXT-X-ENDLIST\n", "ffconcat version 1.0\nfile /etc/passwd\n"):
        bad = root / "evil.mp4"
        bad.write_text(body)
        with pytest.raises(proc.MediaError):
            probe.probe(bad)


@pytest.mark.parametrize("bad", ["../x", "/etc/passwd", "a/../../x", "C:\\x", "", "a\x00b"])
def test_path_traversal(root, bad):
    with pytest.raises(PathError):
        safe_path(bad)


def test_sha256_known_value(root):
    f = root / "abc"
    f.write_bytes(b"abc")
    assert sha256(f) == "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad"


def test_params_are_validated():
    assert config.clean_params({"frame_step": "3", "unknown": 1})["frame_step"] == 3
    with pytest.raises(ValueError):
        config.clean_params({"frame_step": 0})
