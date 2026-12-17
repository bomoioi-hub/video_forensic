"""Forensik audio: ekstraksi, waveform, spektrogram, senyap, diskontinuitas, dan sinkronisasi."""
from __future__ import annotations

from pathlib import Path

import librosa
import numpy as np
from scipy.io import wavfile

from core import proc
from core.util import finding, rolling_median
from metadata.probe import packet_gaps

N_FFT, HOP = 2048, 512


def extract(path: Path, outdir: Path, meta: dict, max_sr: int) -> tuple[Path, int]:
    """Ekstrak ke WAV PCM 16 bit mono. Laju sampel asli dipertahankan sampai batas max_sr."""
    sr = min(meta["audio"]["sample_rate"] or 44100, max_sr)
    if (meta["duration"] or 0) > 2400:
        sr = min(sr, 16000)  # lebih dari 40 menit: hemat memori
    target = outdir / "audio.wav"
    proc.ffmpeg([*proc.input_args(path), "-map", "0:a:0", "-vn", "-ac", "1", "-ar", str(sr), "-c:a", "pcm_s16le", f"file:{target}"])
    return target, sr


def _runs(mask: np.ndarray) -> list[tuple[int, int]]:
    edge = np.flatnonzero(np.diff(np.concatenate(([0], mask.astype(int), [0]))))
    return list(zip(edge[::2], edge[1::2]))


def analyze(path: Path, outdir: Path, meta: dict, params: dict, progress) -> tuple[dict, list[dict], dict]:
    wav, sr = extract(path, outdir, meta, params["audio_max_sr"])
    progress(0.2)
    _, pcm = wavfile.read(wav, mmap=True)
    if len(pcm) < N_FFT:
        raise proc.MediaError("Stream audio terlalu pendek untuk dianalisis.")
    y = np.asarray(pcm, np.float32) / 32768.0
    start = meta["audio"]["start_time"] or 0.0
    duration = len(y) / sr
    out: list[dict] = []

    rms = librosa.feature.rms(y=y, frame_length=N_FFT, hop_length=HOP)[0]
    db = librosa.amplitude_to_db(rms, ref=1.0, amin=1e-6)
    times = start + librosa.frames_to_time(np.arange(len(rms)), sr=sr, hop_length=HOP)
    mel = librosa.feature.melspectrogram(y=y, sr=sr, n_fft=N_FFT, hop_length=HOP, n_mels=64, fmax=sr / 2)
    mel_db = librosa.power_to_db(mel, ref=1.0, amin=1e-9)
    centroid = librosa.feature.spectral_centroid(y=y, sr=sr, n_fft=N_FFT, hop_length=HOP)[0]
    rolloff = librosa.feature.spectral_rolloff(y=y, sr=sr, n_fft=N_FFT, hop_length=HOP, roll_percent=0.99)[0]
    progress(0.5)

    loud = db > params["silence_db"]
    silences = [(a, b) for a, b in _runs(~loud) if (b - a) * HOP / sr >= params["silence_min"]]
    for a, b in silences:
        t0, t1 = float(times[a]), float(times[min(b, len(times) - 1)])
        edge = a == 0 or b >= len(db)
        out.append(finding("silence_detection", "audio", "silence", "info", "Bagian senyap",
            f"Tingkat RMS di bawah {params['silence_db']:.0f} dBFS selama {t1 - t0:.2f} detik"
            + (" di tepi rekaman." if edge else "."),
            "Jeda senyap lazim terjadi. Ia menjadi relevan bila bertepatan dengan temuan visual atau bila senyapnya bersifat digital mutlak.",
            t0, t1, duration=t1 - t0))

    # Nol digital mutlak di tengah audio aktif: mikrofon nyata hampir selalu menghasilkan noise.
    zero_hits = 0
    block = max(1, int(sr * 0.01))
    peaks = np.abs(np.asarray(pcm[:len(pcm) // block * block], np.int32)).reshape(-1, block).max(1)
    hops_per_block = block / HOP
    for a, b in _runs(peaks <= 1):
        if (b - a) * 0.01 < 0.05 or a == 0 or b >= len(peaks):
            continue
        near = db[max(0, int(a * hops_per_block) - 25): int(b * hops_per_block) + 26]
        if near.max() < params["silence_db"] + 10:
            continue
        zero_hits += 1
        if zero_hits <= 50:
            t0, t1 = start + a * 0.01, start + b * 0.01
            out.append(finding("audio_discontinuity", "audio", "digital_silence", "medium", "Senyap digital mutlak di tengah audio",
                f"Seluruh sampel bernilai nol selama {t1 - t0:.2f} detik, diapit audio aktif.",
                "Rekaman mikrofon hampir selalu memuat noise latar. Nol mutlak konsisten dengan audio yang dihapus atau disisipi senyap; "
                "noise gate, pembatalan bising, dan paket audio yang hilang juga menghasilkannya.", t0, t1, duration=t1 - t0))

    # Tepi bagian senyap dengan sendirinya menggeser lantai noise; jangan dilaporkan dua kali.
    edges = [float(times[min(k, len(times) - 1)]) for pair in silences for k in pair]
    splices = [x for x in floor_shifts(mel_db, times, sr) if all(abs(x["time"] - e) > 1.2 for e in edges)]
    for item in splices:
        out.append(finding("audio_splicing", "audio", "noise_floor_shift", "medium", "Pergeseran noise latar audio",
            f"Lantai noise berubah rata-rata {item['delta']:.1f} dB pada {item['share'] * 100:.0f}% pita frekuensi dalam waktu singkat.",
            "Perubahan latar akustik yang mendadak konsisten dengan penyambungan dua rekaman. Perpindahan ruang, perangkat yang menyala, "
            "atau automatic gain control dapat menghasilkan hal yang sama.", item["time"], None, delta_db=item["delta"], band_share=item["share"]))

    clicks = find_clicks(y, sr)
    for t, strength in clicks[:50]:
        out.append(finding("audio_discontinuity", "audio", "click", "low", "Lompatan gelombang",
            f"Lompatan antar-sampel {strength:.0f} kali simpangan lokal.",
            "Potongan tanpa crossfade meninggalkan lompatan gelombang. Ketukan, klik mekanis, dan clipping menghasilkan bunyi serupa.",
            start + t, None, strength=strength))

    gaps = packet_gaps(path, "a:0")
    for gap in gaps["gaps"][:50]:
        out.append(finding("audio_discontinuity", "audio", "audio_timestamp_gap", "medium", "Celah timestamp paket audio",
            f"Terdapat celah {gap['gap'] * 1000:.0f} ms antar paket audio.",
            "Paket audio hilang atau dipotong. Dapat terjadi karena gangguan perekaman maupun pemotongan stream.", gap["time"], None, gap=gap["gap"]))
    progress(0.8)

    spectrum = mel.mean(1)
    mel_freq = librosa.mel_frequencies(n_mels=64, fmax=sr / 2)
    active = rolloff[loud] if loud.any() else rolloff
    noise_floor = float(np.percentile(db, 10))
    step = max(1, len(y) // 3000)
    usable = y[:len(y) // step * step].reshape(-1, step)
    pick = np.linspace(0, len(times) - 1, min(1500, len(times))).astype(int)
    result = {
        "sample_rate_analyzed": sr, "duration": duration, "start_time": start, "file": "audio.wav",
        "peak_dbfs": float(20 * np.log10(max(np.abs(y).max(), 1e-6))), "rms_dbfs": float(20 * np.log10(max(np.sqrt(np.mean(y ** 2)), 1e-6))),
        "noise_floor_dbfs": noise_floor, "snr_estimate_db": float(np.percentile(db, 95) - noise_floor),
        "clipped_samples": int((np.abs(np.asarray(pcm, np.int32)) >= 32767).sum()),
        "dominant_frequency_hz": float(mel_freq[int(spectrum.argmax())]), "mean_centroid_hz": float(centroid.mean()),
        "bandwidth_99_hz": float(np.median(active)), "silence_count": len(silences),
        "silence_total": float(sum((b - a) * HOP / sr for a, b in silences)), "digital_silence_count": zero_hits,
        "splice_indicators": len(splices), "clicks": len(clicks), "packet_gaps": len(gaps["gaps"]),
        "waveform": {"t": (start + np.arange(len(usable)) * step / sr).round(4).tolist(), "min": usable.min(1).round(4).tolist(),
                     "max": usable.max(1).round(4).tolist()},
        "rms": {"t": times[pick].round(3).tolist(), "db": db[pick].round(2).tolist()},
    }
    return result, out, {"mel_db": mel_db, "times": times, "y": y, "sr": sr, "start": start, "gaps": gaps}


def floor_shifts(mel_db: np.ndarray, times: np.ndarray, sr: int) -> list[dict]:
    """Bandingkan lantai noise (persentil 10 tiap pita) satu detik sebelum dan sesudah setiap titik."""
    win = max(8, int(sr / HOP))
    n = mel_db.shape[1]
    if n < 2 * win + 4:
        return []
    hop = max(1, win // 10)
    marks = np.arange(win, n - win, hop)
    delta = np.array([np.percentile(mel_db[:, i:i + win], 10, axis=1) - np.percentile(mel_db[:, i - win:i], 10, axis=1) for i in marks])
    signed = np.median(delta, axis=1)
    share = np.maximum((delta > 6).mean(1), (delta < -6).mean(1))
    strength = np.abs(signed)
    result = []
    for k in np.argsort(-strength):
        if strength[k] < 8 or share[k] < 0.6:
            continue
        if any(abs(times[marks[k]] - r["time"]) < 1.5 for r in result):
            continue
        # Senyap singkat menurunkan persentil dari dua sisi; syaratkan kedua sisi stabil (bukan sekadar jeda).
        i = marks[k]
        before, after = mel_db[:, i - win:i].mean(0), mel_db[:, i:i + win].mean(0)
        if min(before.mean(), after.mean()) < -85 or max(before.std(), after.std()) > 0.8 * abs(before.mean() - after.mean()) + 3:
            continue
        result.append({"time": float(times[i]), "delta": float(strength[k]), "share": float(share[k])})
        if len(result) >= 30:
            break
    return sorted(result, key=lambda r: r["time"])


def find_clicks(y: np.ndarray, sr: int) -> list[tuple[float, float]]:
    """Turunan kedua sampel yang jauh melampaui sebaran 20 ms di sekitarnya."""
    d2 = np.abs(np.diff(y, n=2))
    size = int(sr * 0.02)
    rows = d2[:len(d2) // size * size].reshape(-1, size)
    if len(rows) < 5:
        return []
    peak = rows.max(1)
    typical = np.sqrt((rows ** 2).mean(1) - peak ** 2 / size + 1e-12)
    typical = np.maximum(rolling_median(typical, 3), 2e-4)
    ratio = peak / typical
    hits = []
    for k in np.flatnonzero((ratio > 30) & (peak > 0.05)):
        t = (k * size + int(rows[k].argmax())) / sr
        if not hits or t - hits[-1][0] > 0.1:
            hits.append((float(t), float(ratio[k])))
    return hits


def sync(meta: dict, frames: dict, gaps: dict) -> tuple[dict, list[dict]]:
    """Bandingkan waktu mulai dan durasi kedua stream."""
    video_start, video_end = float(frames["pts"][0]), float(frames["pts"][-1] + frames["median_interval"])
    audio_start = gaps.get("first_pts", meta["audio"]["start_time"] or 0.0)
    audio_end = gaps.get("last_pts", audio_start + (meta["audio"]["duration"] or 0.0))
    start_delta, end_delta = audio_start - video_start, audio_end - video_end
    data = {"video_start": video_start, "audio_start": audio_start, "start_delta": start_delta, "video_duration": video_end - video_start,
            "audio_duration": audio_end - audio_start, "duration_delta": (audio_end - audio_start) - (video_end - video_start),
            "end_delta": end_delta, "start_tolerance": 0.10, "end_tolerance": 0.50}
    out = []
    if abs(start_delta) > 0.10:
        out.append(finding("av_sync", "audio", "start_offset", "low", "Waktu mulai audio dan video berbeda",
            f"Audio mulai pada {audio_start:.3f} detik dan video pada {video_start:.3f} detik (selisih {start_delta * 1000:+.0f} ms).",
            "Selisih kecil wajar karena penundaan encoder. Selisih lebih besar dapat muncul setelah pemotongan atau penggabungan ulang stream.",
            min(video_start, audio_start), None, delta=start_delta))
    if abs(end_delta) > 0.50:
        out.append(finding("av_sync", "audio", "duration_mismatch", "medium" if abs(end_delta) > 2 else "low", "Durasi audio dan video tidak selaras",
            f"Audio berakhir pada {audio_end:.3f} detik dan video pada {video_end:.3f} detik (selisih {end_delta:+.3f} detik).",
            "Salah satu stream lebih pendek. Ini konsisten dengan pemotongan yang tidak diterapkan ke kedua stream, tetapi dapat pula terjadi "
            "ketika perekaman dihentikan tidak normal.", min(video_end, audio_end), max(video_end, audio_end), delta=end_delta))
    return data, out
