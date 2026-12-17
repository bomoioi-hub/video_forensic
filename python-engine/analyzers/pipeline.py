"""Urutan pemeriksaan lengkap satu barang bukti. Keluaran: satu dokumen JSON terstruktur."""
from __future__ import annotations

import json
import platform
from datetime import datetime, timezone
from importlib.metadata import PackageNotFoundError, version
from pathlib import Path
from typing import Callable

import numpy as np

from analyzers import appearance, temporal
from audio_analysis import audio
from core import config, proc
from core.util import sha256
from deepfake import detector
from frame_analysis import extract, index, scan, scenes as scene_detection
from metadata import probe
from reports import charts

PACKAGES = ("opencv-python", "numpy", "scipy", "scikit-learn", "pandas", "Pillow", "scenedetect", "librosa", "onnxruntime", "fastapi", "matplotlib")


def methods() -> list[dict]:
    return json.loads((config.ENGINE_DIR / "core" / "methods.json").read_text(encoding="utf-8"))


def environment() -> dict:
    tools = {"ffmpeg": proc.tool_version(config.ffmpeg()), "ffprobe": proc.tool_version(config.ffprobe())}
    for name in PACKAGES:
        try:
            tools[name] = version(name)
        except PackageNotFoundError:
            tools[name] = None
    return {"engine_version": config.ENGINE_VERSION, "python": platform.python_version(), "platform": platform.platform(), "tools": tools}


def _result(code: str, parameters: dict, stats: dict, found: list[dict], chart_files: list[str] = (), status: str = "completed", note: str = "") -> dict:
    """Bungkus hasil satu metode dengan struktur yang sama: parameter, hasil, interpretasi, keterbatasan."""
    info = next(m for m in methods() if m["code"] == code)
    mine = [f for f in found if f["method"] == code]
    real = [f for f in mine if f["severity"] != "info"]
    if status != "completed":
        text, meaning = note, "Metode tidak dijalankan, sehingga tidak ada kesimpulan yang dapat ditarik darinya."
    elif real:
        text = f"{len(real)} anomali terukur."
        meaning = "Lihat rincian tiap temuan beserta penjelasan alternatifnya. Anomali bukan bukti manipulasi."
    else:
        text = "Tidak ada anomali yang melampaui ambang."
        meaning = "Metode ini tidak menemukan ketidakwajaran pada parameter yang dipakai. Itu tidak membuktikan keaslian video."
    return {"code": code, "name": info["name"], "category": info["category"], "status": status, "parameters": parameters,
            "measurements": stats, "result": note if note and status == "completed" else text, "interpretation": meaning,
            "limitations": info["limitations"], "charts": list(chart_files), "finding_count": len(real)}


def run(path: Path, outdir: Path, raw_params: dict, enabled_models: list[str], report: Callable[[float, str], None]) -> dict:
    started = datetime.now(timezone.utc)
    params = config.clean_params(raw_params)
    outdir.mkdir(parents=True, exist_ok=True)
    warnings: list[str] = []
    span = lambda a, b, label: (lambda x: report(a + (b - a) * min(max(x, 0), 1), label))

    report(0.01, "Verifikasi hash salinan kerja")
    digest = sha256(path)
    report(0.03, "Membaca metadata")
    raw = probe.probe(path)
    meta = probe.summarize(raw)
    size = (meta["video"]["width"], meta["video"]["height"])
    if min(size) < 16:
        raise proc.MediaError(f"Resolusi {size[0]}x{size[1]} terlalu kecil untuk dianalisis.")

    report(0.06, "Mengindeks seluruh frame")
    frames = index.build(path)
    if frames["missing_pts"]:
        warnings.append(f"{frames['missing_pts']} frame tidak memiliki timestamp; nilainya diinterpolasi.")
    if frames["count"] < 16:
        warnings.append("Video memuat kurang dari 16 frame; analisis temporal tidak bermakna.")
    step = params["frame_step"]
    while (frames["count"] + step - 1) // step > params["max_frames"]:
        step += 1
    if step != params["frame_step"]:
        warnings.append(f"Jumlah frame melampaui batas, sehingga hanya setiap frame ke-{step} yang dianalisis.")
    params["frame_step_used"] = step
    found, meta_stats = probe.analyze(meta, frames)

    report(0.15, "Mendeteksi adegan")
    try:
        scenes = scene_detection.detect(path, params["scene_threshold"], params["analysis_width"], frames)
    except Exception as exc:  # kegagalan backend OpenCV tidak boleh menggagalkan metode lain
        warnings.append(f"Deteksi adegan gagal: {exc}. Seluruh video diperlakukan sebagai satu adegan.")
        scenes = [{"number": 1, "start_frame": 0, "end_frame": frames["count"] - 1, "start_time": float(frames["pts"][0]),
                   "end_time": float(frames["pts"][-1]), "duration": float(frames["pts"][-1] - frames["pts"][0])}]

    s = scan.scan(path, *size, frames["count"], step, params["analysis_width"], span(0.22, 0.52, "Membandingkan frame"))
    expected = (frames["count"] + step - 1) // step
    if abs(s["n"] - expected) > 1:
        warnings.append(f"FFmpeg menghasilkan {s['n']} dari {expected} frame yang diharapkan; nomor frame di bagian akhir dapat bergeser.")
    native = appearance.sample_native(path, frames, size, params["noise_samples_per_second"], span(0.52, 0.60, "Mengukur noise dan kompresi"))

    audio_result = audio_data = sync_result = None
    audio_found: list[dict] = []
    audio_note = ""
    if meta["audio"] is None:
        audio_note = "Video tidak memuat stream audio."
    elif not params["run_audio"]:
        audio_note = "Analisis audio dinonaktifkan pada parameter pemeriksaan."
    else:
        try:
            audio_result, audio_found, audio_data = audio.analyze(path, outdir, meta, params, span(0.60, 0.70, "Menganalisis audio"))
            sync_result, sync_found = audio.sync(meta, frames, audio_data["gaps"])
            audio_found += sync_found
        except proc.MediaError as exc:
            audio_note = f"Audio tidak dapat dianalisis: {exc}"
            warnings.append(audio_note)

    report(0.71, "Mencari indikasi manipulasi")
    clock = temporal.Clock(frames, step)
    scene_cuts = {sc["start_frame"] for sc in scenes[1:]}
    dup, dup_stats = temporal.duplicates(s, clock)
    ins, ins_stats, used = temporal.insertions(s, clock, frames["measured_fps"] or 25.0)
    inserted = [(f["start_frame"], f["end_frame"]) for f in ins]
    scene_cuts -= {c for c in scene_cuts for a, b in inserted if a - 1 <= c <= b + 2}  # tepi sisipan bukan batas adegan
    dele, del_stats = temporal.deletions(s, clock, frames, scene_cuts, used, [(f["start_frame"], f["end_frame"]) for f in dup
                                                                                      if f["category"] in ("frozen_frames", "repeated_segment")])
    flow, flow_stats = temporal.optical_flow(s, clock, scene_cuts, dup + ins + dele)
    comp, comp_stats = appearance.compression(frames, native, scenes, meta)
    nois, noise_stats = appearance.noise(native, frames, scenes, s, clock)
    color, color_stats = appearance.color_light(s, clock, scene_cuts, used)
    visual = dup + ins + dele + flow + comp + nois + color
    real_scenes = [sc for sc in scenes if sc["start_frame"] == 0 or sc["start_frame"] in scene_cuts]
    audio_times = [f["start_time"] for f in audio_found if f["category"] in ("noise_floor_shift", "digital_silence", "click", "audio_timestamp_gap")]
    spl, splice_stats = appearance.splicing(s, native, frames, real_scenes, clock, visual + found, audio_times)
    found += visual + spl + audio_found

    report(0.76, "Error Level Analysis")
    ela = appearance.ela(path, frames, size, params["ela_quality"], params["ela_samples"], outdir)

    if params["run_deepfake"]:
        deepfake, df_found = detector.run(path, frames, size, params, enabled_models, span(0.78, 0.86, "Menjalankan model deteksi"))
        found += df_found
    else:
        deepfake = [{"status": "SKIPPED", "message": "Pemeriksaan deepfake dinonaktifkan pada parameter."}]

    # Simpan frame: batas adegan dan temuan diprioritaskan, sisanya berkala.
    wanted: dict[int, str] = {}
    for sc in scenes:
        sc["thumb_frame"] = (sc["start_frame"] + sc["end_frame"]) // 2
        wanted[sc["thumb_frame"]] = "scene"
    for f in found:
        if f["start_frame"] is None and f["start_time"] is not None:  # temuan audio: beri frame terdekat
            f["start_frame"] = int(np.clip(np.searchsorted(frames["pts"], f["start_time"]), 0, frames["count"] - 1))
            f["end_frame"] = int(np.clip(np.searchsorted(frames["pts"], f["end_time"]), 0, frames["count"] - 1))
        if f["start_frame"] is not None and f["severity"] != "info":
            wanted[f["start_frame"]] = "finding"
            if f["start_frame"] > 0:
                wanted.setdefault(f["start_frame"] - 1, "finding_context")
            if f["metrics"].get("source_start_frame") is not None:
                wanted.setdefault(f["metrics"]["source_start_frame"], "finding_context")
    chosen, capped = extract.pick(frames, params["extract_interval"], params["max_extracted"], wanted)
    if capped:
        warnings.append(f"Frame tersimpan dibatasi {params['max_extracted']} berkas; frame lain tetap dapat diminta satu per satu.")
    saved = extract.save(path, frames, chosen, size, outdir, span(0.86, 0.95, "Menyimpan frame"))

    report(0.95, "Membuat grafik")
    pics = charts.visual(outdir, s, native, frames, scenes, clock)
    if audio_result:
        pics.update(charts.audio(outdir, audio_data, audio_result))

    scene_of = lambda n: next((sc["number"] for sc in scenes if n is not None and sc["start_frame"] <= n <= sc["end_frame"]), None)
    for f in found:
        f["scene"] = scene_of(f["start_frame"])
    found.sort(key=lambda f: (f["start_time"] is None, f["start_time"] or 0))

    visual_params = {"frame_step": step, "analysis_width": s["size"][0], "analysis_height": s["size"][1]}
    results = [
        _result("metadata_consistency", {"ffprobe": "show_format, show_streams, show_frames"}, meta_stats, found),
        _result("frame_duplication", {**visual_params, "max_mad": 0.12, "min_ssim": 0.998, "max_hash_distance": 2, "min_repeat_frames": 8}, dup_stats, found, [pics["ssim"]]),
        _result("frame_insertion", {**visual_params, "jump_score": 8, "max_outer_inner_ratio": 0.25, "max_outer_difference": 6}, ins_stats, found, [pics["difference"]]),
        _result("frame_deletion", {**visual_params, "jump_score": 8, "gap_factor": 1.8, "min_ssim_drop": 0.05, "min_isolation": 2.0}, del_stats, found, [pics["difference"]]),
        _result("optical_flow", {**visual_params, "algorithm": "Farneback", "flow_width": scan.FLOW_WIDTH}, flow_stats, found, [pics["flow"]]),
        _result("compression_analysis", {"periodicity_threshold": 120}, comp_stats, found, [pics["frame_size"]]),
        _result("error_level_analysis", {"jpeg_quality": params["ela_quality"], "samples": params["ela_samples"]}, ela, found,
                note=f"{ela['samples']} frame dihitung untuk pemeriksaan visual. Metode ini tidak menghasilkan temuan otomatis."),
        _result("noise_analysis", {"estimator": "Immerkaer", "samples_per_second": params["noise_samples_per_second"]}, noise_stats, found, [pics["noise"]]),
        _result("color_lighting", {**visual_params, "window": 8}, color_stats, found, [pics["luma"]]),
        _result("video_splicing", {"min_signs": 2, "audio_tolerance_s": 0.25}, splice_stats, found),
    ]
    for code, keys in (("silence_detection", ("silence_count", "silence_total")),
                       ("audio_discontinuity", ("digital_silence_count", "clicks", "packet_gaps")),
                       ("audio_splicing", ("splice_indicators", "noise_floor_dbfs"))):
        ok = audio_result is not None
        results.append(_result(code, {"silence_db": params["silence_db"], "silence_min": params["silence_min"]} if code == "silence_detection" else {},
                               {k: audio_result[k] for k in keys} if ok else {}, found, [pics["waveform"], pics["spectrogram"]] if ok else [],
                               "completed" if ok else "skipped", "" if ok else audio_note))
    results.append(_result("av_sync", {"start_tolerance": 0.10, "end_tolerance": 0.50}, sync_result or {}, found, [],
                           "completed" if sync_result else "skipped", "" if sync_result else audio_note))
    scored = [d for d in deepfake if d["status"] in ("COMPLETED", "NO_FACE")]
    results.append(_result("deepfake_detection", {"interval": params["deepfake_interval"], "max_frames": params["deepfake_max_frames"]},
                           {"models": len(scored)}, found, [], "completed" if scored else "skipped", "" if scored else deepfake[0]["message"]))

    write_frame_table(outdir, frames, s, step)
    pick = np.linspace(0, s["n"] - 1, min(1200, s["n"])).astype(int)
    # Puncak sesaat tidak boleh hilang dari grafik hanya karena penjarangan titik.
    peaks = np.argsort(-np.nan_to_num(s["mad"]))[:60]
    pick = np.unique(np.concatenate((pick, peaks)))
    report(1.0, "Selesai")
    return {
        "schema": 1, "environment": environment(), "started_at": started.isoformat(), "finished_at": datetime.now(timezone.utc).isoformat(),
        "input": {"sha256": digest, "size": path.stat().st_size}, "parameters": params, "warnings": warnings,
        "metadata": {"summary": meta, "raw": raw},
        "frames": {"count": frames["count"], "analyzed": s["n"], "step": step, "measured_fps": frames["measured_fps"],
                   "median_interval": frames["median_interval"], "first_pts": float(frames["pts"][0]), "last_pts": float(frames["pts"][-1]),
                   "extracted": saved, "capped": capped},
        "scenes": scenes, "methods": results, "findings": found,
        "audio": audio_result, "audio_note": audio_note, "sync": sync_result, "deepfake": deepfake, "ela": ela, "charts": pics,
        "series": {"frame": [clock.frame(i) for i in pick], "time": [round(clock.time(i), 4) for i in pick],
                   **{k: s[k][pick] for k in ("luma", "contrast", "mad", "ssim", "flow", "hist_distance")},
                   "noise_time": frames["pts"][native["frame"]], "noise": native["noise"], "blockiness": native["blockiness"]},
    }


def write_frame_table(outdir: Path, frames: dict, s: dict, step: int) -> None:
    """Tabel per-frame lengkap (CSV) agar setiap angka pada laporan dapat ditelusuri dan dihitung ulang."""
    import pandas as pd
    table = pd.DataFrame({"frame": np.arange(frames["count"]), "time": [f"{t:.6f}" for t in frames["pts"]], "type": frames["types"],
                          "key": frames["keys"].astype(int), "bytes": frames["sizes"].astype(int)})
    rows = np.arange(s["n"]) * step
    ok = rows < frames["count"]
    for name in ("luma", "contrast", "saturation", "sharpness", "mad", "ssim", "hist_distance", "flow"):
        column = np.full(frames["count"], np.nan)
        column[rows[ok]] = s[name][ok]
        table[name] = column
    table["phash"] = ""
    table.loc[rows[ok], "phash"] = [f"{int(h):016x}" for h in s["hashes"][ok]]
    table.to_csv(outdir / "frames.csv", index=False, float_format="%.6g")
