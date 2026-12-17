"""Ekstraksi metadata dengan FFprobe dan pemeriksaan ketidakkonsistenannya."""
from __future__ import annotations

from datetime import datetime, timezone
from pathlib import Path

import numpy as np

from core import proc
from core.util import finding, ratio, to_float

KNOWN_EDITORS = {
    "lavf": "FFmpeg/libavformat", "handbrake": "HandBrake", "adobe": "Adobe", "premiere": "Adobe Premiere",
    "davinci": "DaVinci Resolve", "final cut": "Final Cut Pro", "capcut": "CapCut", "kinemaster": "KineMaster",
    "filmora": "Filmora", "vegas": "VEGAS", "openshot": "OpenShot", "kdenlive": "Kdenlive", "shotcut": "Shotcut",
    "virtualdub": "VirtualDub", "inshot": "InShot", "obs": "OBS Studio",
}


def probe(path: Path) -> dict:
    raw = proc.ffprobe_json(path, ["-show_format", "-show_streams", "-show_chapters"])
    raw.get("format", {}).pop("filename", None)  # jalur internal tidak boleh masuk ke laporan
    if not any(s.get("codec_type") == "video" for s in raw.get("streams", [])):
        raise proc.MediaError("Berkas tidak memuat stream video yang dapat dibaca FFprobe.")
    return raw


def video_stream(raw: dict) -> dict:
    videos = [s for s in raw["streams"] if s.get("codec_type") == "video"]
    real = [s for s in videos if not s.get("disposition", {}).get("attached_pic")]
    return (real or videos)[0]


def audio_stream(raw: dict) -> dict | None:
    return next((s for s in raw["streams"] if s.get("codec_type") == "audio"), None)


def _tags(item: dict | None) -> dict:
    return {k.lower(): v for k, v in ((item or {}).get("tags") or {}).items()}


def _duration(stream: dict | None) -> float | None:
    if not stream:
        return None
    value = to_float(stream.get("duration"))
    if value is None:  # Matroska menyimpan durasi stream sebagai tag HH:MM:SS.nnn
        text = _tags(stream).get("duration")
        if text and text.count(":") == 2:
            h, m, s = text.split(":")
            value = int(h) * 3600 + int(m) * 60 + float(s)
    return value


def rotation(stream: dict) -> int:
    for side in stream.get("side_data_list", []):
        if "rotation" in side:
            return int(float(side["rotation"])) % 360
    return int(float(_tags(stream).get("rotate", 0))) % 360


def summarize(raw: dict) -> dict:
    fmt, video, audio = raw.get("format", {}), video_stream(raw), audio_stream(raw)
    width, height = int(video.get("width", 0)), int(video.get("height", 0))
    rot = rotation(video)
    if rot in (90, 270):
        width, height = height, width
    return {
        "format_name": fmt.get("format_name"), "format_long_name": fmt.get("format_long_name"),
        "duration": to_float(fmt.get("duration")) or _duration(video),
        "size": int(fmt.get("size", 0) or 0), "bit_rate": to_float(fmt.get("bit_rate")),
        "start_time": to_float(fmt.get("start_time"), 0.0), "stream_count": len(raw.get("streams", [])),
        "video": {
            "index": video.get("index"), "codec": video.get("codec_name"), "codec_long": video.get("codec_long_name"),
            "codec_tag": video.get("codec_tag_string"), "profile": video.get("profile"), "level": video.get("level"),
            "width": width, "height": height, "rotation": rot,
            "coded_width": video.get("coded_width"), "coded_height": video.get("coded_height"),
            "r_frame_rate": ratio(video.get("r_frame_rate")), "avg_frame_rate": ratio(video.get("avg_frame_rate")),
            "bit_rate": to_float(video.get("bit_rate")), "duration": _duration(video),
            "sample_aspect_ratio": video.get("sample_aspect_ratio"),
            "display_aspect_ratio": video.get("display_aspect_ratio"),
            "pix_fmt": video.get("pix_fmt"), "color_space": video.get("color_space"),
            "color_range": video.get("color_range"), "color_transfer": video.get("color_transfer"),
            "color_primaries": video.get("color_primaries"), "field_order": video.get("field_order"),
            "has_b_frames": video.get("has_b_frames"), "start_time": to_float(video.get("start_time")),
            "time_base": video.get("time_base"), "nb_frames": int(video["nb_frames"]) if str(video.get("nb_frames", "")).isdigit() else None,
            "encoder": _tags(video).get("encoder"), "handler": _tags(video).get("handler_name"),
            "creation_time": _tags(video).get("creation_time"),
        },
        "audio": None if audio is None else {
            "index": audio.get("index"), "codec": audio.get("codec_name"), "codec_long": audio.get("codec_long_name"),
            "profile": audio.get("profile"), "sample_rate": int(audio.get("sample_rate", 0) or 0),
            "channels": audio.get("channels"), "channel_layout": audio.get("channel_layout"),
            "bit_rate": to_float(audio.get("bit_rate")), "duration": _duration(audio),
            "start_time": to_float(audio.get("start_time")), "encoder": _tags(audio).get("encoder"),
            "handler": _tags(audio).get("handler_name"), "creation_time": _tags(audio).get("creation_time"),
        },
        "creation_time": _tags(fmt).get("creation_time"), "encoder": _tags(fmt).get("encoder"),
        "tags": _tags(fmt), "chapters": len(raw.get("chapters", [])),
    }


def _parse_time(text: str | None) -> datetime | None:
    if not text:
        return None
    try:
        moment = datetime.fromisoformat(text.replace("Z", "+00:00"))
        return moment if moment.tzinfo else moment.replace(tzinfo=timezone.utc)
    except ValueError:
        return None


def analyze(meta: dict, frames: dict) -> tuple[list[dict], dict]:
    """Bandingkan klaim metadata satu sama lain dan dengan hasil pembacaan frame yang sesungguhnya."""
    out: list[dict] = []
    video, audio = meta["video"], meta["audio"]

    def add(category, severity, title, observation, interpretation, **metrics):
        out.append(finding("metadata_consistency", "metadata", category, severity, title, observation, interpretation, **metrics))

    created = _parse_time(meta["creation_time"]) or _parse_time(video["creation_time"])
    if created is None:
        add("timestamp_missing", "info", "Waktu pembuatan tidak tersedia",
            "Container dan stream video tidak memuat tag creation_time yang sah.",
            "Banyak perangkat, aplikasi pesan, dan konverter tidak menulis atau menghapus tag ini. "
            "Ketiadaannya bukan indikasi manipulasi.")
    else:
        now = datetime.now(timezone.utc)
        if created.year <= 1970 or created > now:
            add("timestamp_implausible", "low", "Waktu pembuatan tidak masuk akal",
                f"Tag creation_time bernilai {created.isoformat()}.",
                "Nilai pada epoch atau di masa depan lazim muncul ketika jam perangkat belum disetel atau perangkat lunak "
                "menulis nilai bawaan. Nilai ini tidak dapat dijadikan acuan waktu perekaman.")
        stamps = {n: _parse_time(v) for n, v in (("container", meta["creation_time"]), ("video", video["creation_time"]),
                                                  ("audio", (audio or {}).get("creation_time")))}
        stamps = {k: v for k, v in stamps.items() if v}
        if len(stamps) > 1:
            spread = (max(stamps.values()) - min(stamps.values())).total_seconds()
            if spread > 2:
                add("timestamp_mismatch", "low", "Waktu pembuatan antar-stream berbeda",
                    "; ".join(f"{k}: {v.isoformat()}" for k, v in stamps.items()) + f" (selisih {spread:.0f} detik).",
                    "Stream dapat berasal dari proses penulisan yang berbeda, misalnya penggabungan ulang audio dan video.",
                    spread_seconds=spread)

    marks = {k: v for k, v in (("container", meta["encoder"]), ("video", video["encoder"]), ("video handler", video["handler"]),
                               ("audio", (audio or {}).get("encoder"))) if v}
    extra = " ".join(str(v) for k, v in meta["tags"].items() if k in ("software", "comment", "writing_application", "major_brand"))
    blob = (" ".join(marks.values()) + " " + extra).lower()
    tools = sorted({name for key, name in KNOWN_EDITORS.items() if key in blob})
    if tools:
        add("software_trace", "info", "Jejak perangkat lunak pemroses",
            "Tag encoder/handler: " + "; ".join(f"{k} = {v}" for k, v in marks.items()) + ".",
            f"Berkas pernah ditulis oleh {', '.join(tools)}. Ini menunjukkan berkas mungkin bukan keluaran langsung kamera, "
            "tetapi transcoding dan pemindahan container adalah proses yang lazim dan tidak sama dengan manipulasi isi.", tools=tools)

    r_rate, avg = video["r_frame_rate"], video["avg_frame_rate"]
    if r_rate and avg and abs(r_rate - avg) / max(r_rate, avg) > 0.02:
        add("frame_rate_mismatch", "low", "Frame rate nominal dan rata-rata berbeda",
            f"r_frame_rate = {r_rate:.3f} fps, avg_frame_rate = {avg:.3f} fps.",
            "Pola ini wajar pada rekaman variable frame rate (misalnya ponsel), tetapi juga dapat muncul bila sebagian frame hilang. "
            "Periksa interval timestamp pada analisis temporal.", r_frame_rate=r_rate, avg_frame_rate=avg)

    measured = frames["count"]
    if video["nb_frames"] and abs(video["nb_frames"] - measured) > 1:
        add("frame_count_mismatch", "low", "Jumlah frame berbeda dari metadata",
            f"Container menyatakan {video['nb_frames']} frame, sedangkan {measured} frame berhasil didekode.",
            "Selisih dapat disebabkan edit list, frame rusak, atau indeks container yang tidak diperbarui setelah berkas diubah.",
            declared=video["nb_frames"], decoded=measured)

    changes = frames.get("resolution_changes", [])
    if changes:
        first = changes[0]
        add("stream_parameter_change", "high", "Resolusi berubah di dalam stream",
            f"Resolusi berubah menjadi {first['size']} pada frame {first['frame']}, total {len(changes)} perubahan.",
            "Kamera pada umumnya tidak mengubah resolusi dalam satu rekaman. Perubahan ini konsisten dengan penyambungan stream "
            "dari sumber berbeda, meskipun siaran adaptif dan perekam panggilan video juga dapat menghasilkannya.",
            t0=first["time"], f0=first["frame"])

    stats = {"declared_frames": video["nb_frames"], "decoded_frames": measured, "software_traces": tools,
             "creation_time": created.isoformat() if created else None}
    return out, stats


def packet_gaps(path: Path, selector: str) -> dict:
    """Periksa kesinambungan timestamp paket satu stream."""
    times, durations = [], []
    for row in proc.ffprobe_lines(path, ["-select_streams", selector, "-show_entries", "packet=pts_time,duration_time"]):
        pts = to_float(row.get("pts_time"))
        if pts is not None:
            times.append(pts)
            durations.append(to_float(row.get("duration_time"), 0.0))
    if len(times) < 3:
        return {"packets": len(times), "gaps": []}
    order = np.argsort(times, kind="stable")
    pts, dur = np.asarray(times)[order], np.asarray(durations)[order]
    step = np.diff(pts)
    expected = np.where(dur[:-1] > 0, dur[:-1], np.median(step))
    # Toleransi 25 ms menutup pembulatan timebase milidetik pada MKV/FLV/WebM.
    bad = np.flatnonzero(step - expected > np.maximum(0.025, 0.9 * expected))
    return {"packets": len(times), "first_pts": float(pts[0]), "last_pts": float(pts[-1] + dur[-1]),
            "gaps": [{"time": float(pts[i]), "gap": float(step[i] - expected[i])} for i in bad[:200]]}
