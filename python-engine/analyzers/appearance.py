"""Kompresi, ELA, noise, warna/pencahayaan, dan penggabungan bukti untuk splicing."""
from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np

from analyzers.temporal import Clock
from core import proc
from core.util import finding, rolling_median

_LAPLACE = np.array([[1, -2, 1], [-2, 4, -2], [1, -2, 1]], np.float32)


def noise_sigma(gray: np.ndarray) -> tuple[float, np.ndarray]:
    """Simpangan baku noise (Immerkaer, 1996) dihitung per blok; median blok paling halus mengurangi pengaruh tekstur."""
    response = np.abs(cv2.filter2D(gray.astype(np.float32), -1, _LAPLACE))[1:-1, 1:-1]
    side = max(16, min(gray.shape) // 12)
    h, w = response.shape[0] // side * side, response.shape[1] // side * side
    blocks = response[:h, :w].reshape(h // side, side, w // side, side).mean((1, 3)) * np.sqrt(np.pi / 2) / 6
    return float(np.percentile(blocks, 25)), blocks


def blockiness(gray: np.ndarray) -> float:
    """Nisbah beda piksel di batas blok 8x8 terhadap di dalam blok; 1.0 = tidak ada jejak blok."""
    g = gray.astype(np.float32)
    dx, dy = np.abs(np.diff(g, axis=1)).mean(0), np.abs(np.diff(g, axis=0)).mean(1)
    def part(d):
        edge = d[7::8].mean() if len(d) > 8 else 1.0
        return edge / max(np.delete(d, np.arange(7, len(d), 8)).mean(), 1e-3)
    return float((part(dx) + part(dy)) / 2)


def sample_native(path: Path, frames: dict, size: tuple[int, int], per_second: float, progress) -> dict:
    """Noise dan jejak blok harus diukur pada resolusi asli karena pengecilan gambar menghapusnya."""
    fps = frames["measured_fps"] or 25.0
    every = max(1, int(round(fps / per_second)))
    every = max(every, int(np.ceil(frames["count"] / 4000)))
    width, height = size
    index, sigma, block = [], [], []
    for k, buf in enumerate(proc.raw_frames(path, width, height, "gray", 1, f"select='not(mod(n\\,{every}))'")):
        gray = np.frombuffer(buf, np.uint8).reshape(height, width)
        index.append(min(k * every, frames["count"] - 1))
        sigma.append(noise_sigma(gray)[0])
        block.append(blockiness(gray))
        if k % 10 == 0:
            progress(index[-1] / frames["count"])
    return {"frame": np.asarray(index), "noise": np.asarray(sigma), "blockiness": np.asarray(block), "every": every}


def step_at(frames_idx: np.ndarray, values: np.ndarray, cut: int, reach: int) -> tuple[float, float, float] | None:
    """Median sebelum, sesudah, dan skor pergeseran di sekitar frame 'cut'."""
    left = values[(frames_idx < cut) & (frames_idx >= cut - reach)]
    right = values[(frames_idx >= cut) & (frames_idx < cut + reach)]
    if len(left) < 3 or len(right) < 3:
        return None
    a, b = float(np.median(left)), float(np.median(right))
    spread = 1.4826 * max(np.median(np.abs(left - a)), np.median(np.abs(right - b)))
    return a, b, abs(b - a) / max(spread, 0.05 * max(abs(a), abs(b)), 1e-3)


def noise(native: dict, frames: dict, scenes: list[dict], s: dict, clock: Clock) -> tuple[list[dict], dict]:
    """Cari pergeseran tingkat noise yang TIDAK bertepatan dengan pergantian adegan."""
    out, idx, values = [], native["frame"], native["noise"]
    cuts = [sc["start_frame"] for sc in scenes[1:]]
    reach = 12 * native["every"]
    best = []
    for k in range(4, len(idx) - 4):
        cut = int(idx[k])
        if any(abs(cut - c) <= 2 * native["every"] for c in cuts):
            continue
        # Jendela tidak boleh menyeberangi batas adegan.
        lo = max([c for c in cuts if c <= cut], default=0)
        hi = min([c for c in cuts if c > cut], default=frames["count"])
        inside = (idx >= lo) & (idx < hi)
        res = step_at(idx[inside], values[inside], cut, reach)
        if res and res[2] > 8 and abs(res[1] - res[0]) > 0.3 and max(res[:2]) > 1.6 * max(min(res[:2]), 0.1):
            best.append((res[2], k, res))
    best.sort(reverse=True)
    taken: list[int] = []
    for score, k, (a, b, _) in best:
        if any(abs(k - t) < 12 for t in taken):
            continue
        taken.append(k)
        # Letak perubahan diperhalus: titik yang meminimalkan galat kuadrat dua tingkat konstan.
        lo, hi = max(2, k - 12), min(len(idx) - 2, k + 12)
        window = values[max(0, k - 24):k + 24]
        base = max(0, k - 24)
        k = min(range(lo, hi), key=lambda c: window[:c - base].var() * (c - base) + window[c - base:].var() * (len(window) - c + base)
                if 2 <= c - base <= len(window) - 2 else np.inf)
        # Noise hanya disampel berkala dan encoder meratakan daerah dekat sambungan, jadi posisinya tidak pasti sampai
        # satu sampel di kedua sisi. Di dalam celah itu
        # pilih frame dengan perubahan visual terbesar; celahnya sendiri tetap dicatat sebagai ketidakpastian posisi.
        first, last = int(idx[k - 1]) + 1, int(idx[min(k + 1, len(idx) - 1)])
        inside = [i for i in range(s["n"]) if first <= clock.frame(i) <= last]
        f = clock.frame(max(inside, key=lambda i: np.nan_to_num(s["mad"][i]))) if inside else last
        out.append(finding("noise_analysis", "visual", "noise_shift", "medium", "Pergeseran tingkat noise dalam satu adegan",
            f"Perkiraan simpangan baku noise berubah dari {a:.2f} menjadi {b:.2f} di sekitar frame {f} tanpa pergantian adegan (perubahan terjadi di antara frame {first - 1} dan {last}).",
            "Perubahan karakteristik noise dapat menandai materi dari sumber atau pemrosesan berbeda. Perubahan ISO otomatis, cahaya, "
            "fokus, atau bitrate juga mengubah noise.", float(frames["pts"][f]), None, f, None, before=a, after=b, score=float(score), position_from=first, position_to=last))
    return out, {"samples": len(idx), "median_sigma": float(np.median(values)), "min_sigma": float(values.min()),
                 "max_sigma": float(values.max()), "shifts": len(out), "sample_every_frames": native["every"]}


def compression(frames: dict, native: dict, scenes: list[dict], meta: dict) -> tuple[list[dict], dict]:
    out, types, sizes, pts = [], frames["types"], frames["sizes"], frames["pts"]
    keys = np.flatnonzero(frames["keys"])
    gop = np.diff(keys)
    cuts = [sc["start_frame"] for sc in scenes[1:]]
    stats = {"i_frames": int((types == "I").sum()), "p_frames": int((types == "P").sum()), "b_frames": int((types == "B").sum()),
             "gop_median": float(np.median(gop)) if len(gop) else None, "gop_min": int(gop.min()) if len(gop) else None,
             "gop_max": int(gop.max()) if len(gop) else None, "mean_frame_bytes": float(sizes.mean()),
             "median_blockiness": float(np.median(native["blockiness"])), "bit_rate": meta["video"]["bit_rate"] or meta["bit_rate"]}
    if len(gop) >= 4:
        mode = int(np.bincount(gop).argmax())
        stats["gop_mode"], stats["gop_regularity"] = mode, float(np.mean(gop == mode))
        if stats["gop_regularity"] >= 0.6 and mode > 1:
            for i in np.flatnonzero(gop != mode):
                f = int(keys[i + 1])
                # I-frame sisipan pada pergantian adegan adalah perilaku normal encoder.
                if any(abs(f - c) <= 2 for c in cuts):
                    continue
                out.append(finding("compression_analysis", "visual", "gop_irregularity", "medium", "Pola GOP terputus",
                    f"Jarak keyframe menuju frame {f} adalah {int(gop[i])}, sedangkan {stats['gop_regularity'] * 100:.0f}% GOP lain berjarak {mode}.",
                    "Struktur GOP yang terputus tanpa pergantian adegan konsisten dengan pemotongan atau penyambungan stream tanpa encoding "
                    "ulang. Sebagian encoder menyisipkan keyframe karena perubahan gerak atau bitrate.",
                    float(pts[f]), None, f, None, gop=int(gop[i]), expected=mode))
                if len(out) >= 30:
                    break
    # Kompresi ganda: sisa ukuran P-frame yang berkala (gagasan Wang & Farid, 2006).
    p = np.flatnonzero(types == "P")
    if len(p) >= 128 and stats["b_frames"] < 0.05 * len(types):
        logs = np.log1p(sizes[p])
        signal = np.clip(logs - rolling_median(logs, 10), -3, 3)
        power = np.abs(np.fft.rfft((signal - signal.mean()) * np.hanning(len(signal)))) ** 2
        power[:3] = 0
        peak = int(power.argmax())
        strength = float(power[peak] / max(np.median(power[3:]), 1e-9))
        period = len(signal) / peak if peak else None
        stats["p_frame_periodicity"], stats["p_frame_period"] = strength, period
        if strength > 120 and period and period > 2.5 and (not stats.get("gop_mode") or abs(period - stats["gop_mode"] + 1) > 1):
            out.append(finding("compression_analysis", "visual", "double_compression", "low", "Indikasi kompresi ganda",
                f"Ukuran P-frame berulang dengan periode {period:.1f} frame (kekuatan puncak {strength:.0f} kali median spektrum).",
                "Periodisitas pada ukuran P-frame dapat muncul bila video dikompresi ulang dengan struktur GOP berbeda. Kompresi ulang terjadi "
                "pada hampir semua video yang diunduh, dikirim lewat aplikasi pesan, atau diekspor; bukan bukti perubahan isi.",
                strength=strength, period=period))
    return out, stats


def ela(path: Path, frames: dict, size: tuple[int, int], quality: int, samples: int, outdir: Path) -> dict:
    """Error Level Analysis pada beberapa frame. Hanya gambar dan angka; tidak pernah menghasilkan temuan sendiri."""
    if samples <= 0:
        return {"samples": 0, "images": []}
    (outdir / "ela").mkdir(exist_ok=True)
    width, height = size
    numbers = sorted(set(np.linspace(0, frames["count"] - 1, samples + 2).astype(int)[1:-1].tolist()))
    expr = "+".join(f"eq(n\\,{n})" for n in numbers)
    images = []
    for number, buf in zip(numbers, proc.raw_frames(path, width, height, "bgr24", 3, f"select='{expr}'")):
        image = np.frombuffer(buf, np.uint8).reshape(height, width, 3)
        again = cv2.imdecode(cv2.imencode(".jpg", image, [cv2.IMWRITE_JPEG_QUALITY, quality])[1], cv2.IMREAD_COLOR)
        error = cv2.absdiff(image, again).max(2)
        name = f"ela/{number:08d}.jpg"
        gain = 255.0 / max(int(error.max()), 1)
        view = cv2.applyColorMap(cv2.convertScaleAbs(error, alpha=gain), cv2.COLORMAP_INFERNO)
        if width > 960:
            view = cv2.resize(view, (960, round(height * 960 / width)), interpolation=cv2.INTER_AREA)
        (outdir / name).write_bytes(cv2.imencode(".jpg", view, [cv2.IMWRITE_JPEG_QUALITY, 88])[1].tobytes())
        images.append({"frame": number, "time": float(frames["pts"][number]), "file": name, "mean_error": float(error.mean()),
                       "max_error": int(error.max()), "display_gain": gain})
    return {"samples": len(images), "quality": quality, "images": images,
            "mean_error": float(np.mean([i["mean_error"] for i in images])) if images else None}


def color_light(s: dict, clock: Clock, scene_cuts: set[int], used: set) -> tuple[list[dict], dict]:
    out, n = [], s["n"]
    luma, contrast, sat = s["luma"], s["contrast"], s["saturation"]
    win = 8
    reported = []
    for name, label, series, floor in (("brightness", "kecerahan", luma, 10.0), ("contrast", "kontras", contrast, 8.0),
                                       ("saturation", "saturasi", sat, 12.0)):
        if n < 2 * win + 2:
            break
        step = np.abs(np.diff(series))
        for i in np.argsort(-step)[:60]:
            i = int(i) + 1
            if i < win or i > n - win:
                continue
            a, b = float(np.median(series[i - win:i])), float(np.median(series[i:i + win]))
            spread = 1.4826 * max(np.median(np.abs(series[i - win:i] - a)), np.median(np.abs(series[i:i + win] - b)))
            if abs(b - a) < floor or abs(b - a) / max(spread, 0.8) < 8 or step[i - 1] < 0.6 * abs(b - a):
                continue
            if any(abs(clock.frame(i) - c) <= 3 * clock.step for c in scene_cuts) or any(abs(i - u) <= 2 for u in used):
                continue
            if any(abs(i - r) <= win for r in reported):
                continue
            reported.append(i)
            out.append(finding("color_lighting", "visual", f"{name}_step", "low", f"Perubahan {label} mendadak dalam satu adegan",
                f"Median {label} berubah dari {a:.1f} menjadi {b:.1f} (skala 0–255) tepat pada frame {clock.frame(i)}.",
                "Dapat berasal dari penyambungan materi dengan grading berbeda. Lampu yang dinyalakan atau dimatikan dan auto-exposure "
                "juga mengubah pencahayaan seketika.", clock.time(i), None, clock.frame(i), None, before=a, after=b))
    stats = {"mean_luma": float(np.mean(luma)), "std_luma_over_time": float(np.std(luma)), "mean_contrast": float(np.mean(contrast)),
             "mean_saturation": float(np.mean(sat)), "clipped_dark": bool(np.mean(luma) < 16), "clipped_bright": bool(np.mean(luma) > 235),
             "max_hist_distance": float(np.nanmax(s["hist_distance"])) if n > 1 else 0.0, "abrupt_steps": len(out)}
    return out, stats


def splicing(s: dict, native: dict, frames: dict, scenes: list[dict], clock: Clock, findings: list[dict],
             audio_times: list[float]) -> tuple[list[dict], dict]:
    """Uji setiap batas adegan dan titik anomali terhadap lima ciri bebas; laporkan bila minimal dua ciri berubah bersamaan."""
    out, tested = [], []
    sizes = frames["sizes"]
    reach = 12 * native["every"]
    points = [(sc["start_frame"], True) for sc in scenes[1:]]
    for f in findings:
        if f["category"] in ("gop_irregularity", "temporal_jump", "noise_shift", "timestamp_gap", "stream_parameter_change"):
            if f["start_frame"] is not None and not any(abs(f["start_frame"] - p) <= native["every"] for p, _ in points):
                points.append((f["start_frame"], False))
    for cut, is_scene in sorted(points):
        near = [f for f in findings if f["start_frame"] is not None and abs(f["start_frame"] - cut) <= native["every"]]
        signs = {}
        shift = step_at(native["frame"], native["noise"], cut, reach)
        if shift and shift[2] > 6 and max(shift[:2]) > 1.5 * max(min(shift[:2]), 0.1):
            signs["noise"] = f"noise {shift[0]:.2f} menjadi {shift[1]:.2f}"
        block = step_at(native["frame"], native["blockiness"], cut, reach)
        if block and block[2] > 6 and abs(block[1] - block[0]) > 0.08:
            signs["kompresi"] = f"jejak blok {block[0]:.2f} menjadi {block[1]:.2f}"
        fps = frames["measured_fps"] or 25
        span = int(2 * fps)
        left, right = sizes[max(0, cut - span):cut], sizes[cut:cut + span]
        if len(left) >= fps and len(right) >= fps:
            rate = float(np.mean(right) / max(np.mean(left), 1))
            if rate > 3 or rate < 1 / 3:
                signs["bitrate"] = f"bitrate rata-rata berubah {rate:.2f} kali"
        if any(f["category"] in ("gop_irregularity", "stream_parameter_change") for f in near):
            signs["struktur stream"] = "pola GOP atau parameter stream terputus"
        if any(f["category"] in ("timestamp_gap", "temporal_jump") for f in near):
            signs["temporal"] = "timestamp atau gerak terputus"
        moment = float(frames["pts"][cut])
        if any(abs(t - moment) <= 0.25 for t in audio_times):
            signs["audio"] = "diskontinuitas audio pada waktu yang sama"
        tested.append({"frame": int(cut), "time": moment, "scene_boundary": is_scene, "signs": list(signs)})
        if len(signs) >= 2:
            # Pergantian adegan wajar mengubah noise dan bitrate; karena itu ambangnya lebih tinggi.
            severity = "high" if len(signs) >= (4 if is_scene else 3) else "medium" if len(signs) >= (3 if is_scene else 2) else "low"
            out.append(finding("video_splicing", "visual", "splice_candidate", severity, "Kandidat titik penyambungan",
                f"Pada frame {cut} berubah serentak: " + "; ".join(signs.values()) + ".",
                ("Titik ini bertepatan dengan pergantian adegan. Penyuntingan biasa dan rekaman multikamera menghasilkan pola serupa, sehingga "
                 "yang dapat disimpulkan hanyalah bahwa kedua sisi memiliki karakteristik berbeda." if is_scene else
                 "Beberapa ciri bebas berubah serentak tanpa pergantian adegan yang terlihat. Ini konsisten dengan penyambungan materi berbeda "
                 "dan layak diperiksa lebih lanjut."), moment, None, int(cut), None, signs=list(signs), sign_count=len(signs)))
    return out, {"points_tested": len(tested), "candidates": len(out), "points": tested[:200],
                 "signs_available": ["noise", "kompresi", "bitrate", "struktur stream", "temporal", "audio"]}
