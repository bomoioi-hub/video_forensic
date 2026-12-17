"""Duplikasi, penyisipan, dan penghapusan frame, serta pola optical flow."""
from __future__ import annotations

from collections import defaultdict

import numpy as np

from core.util import finding, rolling_median

BITS = np.array([bin(i).count("1") for i in range(256)], np.uint8)


def hamming(a: np.ndarray, b: np.ndarray) -> np.ndarray:
    return BITS[(a ^ b).view(np.uint8).reshape(len(a), 8)].sum(1)


def fmt(seconds: float) -> str:
    m, s = divmod(max(0.0, float(seconds)), 60)
    h, m = divmod(int(m), 60)
    return f"{h:02d}:{m:02d}:{s:06.3f}"


class Clock:
    """Menerjemahkan indeks sampel ke nomor frame dan timestamp asli."""

    def __init__(self, frames: dict, step: int):
        self.pts, self.step, self.count = frames["pts"], step, frames["count"]

    def frame(self, i: int) -> int:
        return min(int(i) * self.step, self.count - 1)

    def time(self, i: int) -> float:
        return float(self.pts[self.frame(i)])


def _runs(mask: np.ndarray) -> list[tuple[int, int]]:
    edge = np.flatnonzero(np.diff(np.concatenate(([0], mask.astype(int), [0]))))
    return list(zip(edge[::2], edge[1::2] - 1))


def duplicates(s: dict, clock: Clock) -> tuple[list[dict], dict]:
    """Frame beku berurutan dan segmen yang muncul dua kali."""
    out, mad, n = [], s["mad"], s["n"]
    hash_distance = np.full(n, 99)
    if n > 1:
        hash_distance[1:] = hamming(s["hashes"][1:], s["hashes"][:-1])
    same = (mad <= 0.12) & (s["ssim"] >= 0.998) & (s["hist_distance"] <= 0.03) & (hash_distance <= 2)
    moving = np.nan_to_num(mad, nan=0.0)
    runs = []
    for a, b in _runs(same):
        around = np.concatenate((moving[max(0, a - 15):a], moving[b + 1:b + 16]))
        context = float(np.median(around)) if len(around) else 0.0
        runs.append({"a": int(a), "b": int(b), "length": int(b - a + 1), "context": context})
    dynamic = [r for r in runs if r["context"] >= 0.5]

    # Pola berkala, mis. 24 -> 30 fps, menghasilkan satu frame kembar setiap k frame.
    singles = [r["a"] for r in dynamic if r["length"] == 1]
    periodic = None
    if len(singles) >= 4:
        gaps = np.diff(singles)
        mode = int(np.bincount(gaps).argmax())
        share = float(np.mean(np.abs(gaps - mode) <= 1))
        if mode >= 2 and share >= (0.7 if len(singles) >= 8 else 0.99):
            periodic = {"period": mode, "share": share, "count": len(singles)}
            out.append(finding("frame_duplication", "visual", "periodic_duplication", "low", "Duplikasi frame berkala",
                f"{len(singles)} frame identik dengan frame sebelumnya, berulang kira-kira setiap {mode} frame.",
                "Keteraturan ini khas konversi frame rate (misalnya 24 ke 30 fps) atau perekaman layar, bukan penyalinan frame "
                "yang menyasar kejadian tertentu.", clock.time(singles[0]), clock.time(singles[-1]),
                clock.frame(singles[0]), clock.frame(singles[-1]), period=mode))
    for r in dynamic:
        if periodic and r["length"] == 1:
            continue
        seconds = clock.time(r["b"]) - clock.time(max(0, r["a"] - 1))
        severity = "medium" if r["length"] >= 5 else "low"
        out.append(finding("frame_duplication", "visual", "frozen_frames", severity, "Frame beku di tengah gerakan",
            f"{r['length']} frame berturut-turut identik dengan pendahulunya ({seconds:.3f} detik), sedangkan perubahan rata-rata "
            f"di sekitarnya {r['context']:.2f} tingkat keabuan per piksel.",
            "Dapat berasal dari penyalinan frame untuk menutup bagian yang dihapus, tetapi juga dari frame drop saat perekaman, "
            "gangguan transmisi, atau konversi frame rate.", clock.time(r["a"]), clock.time(r["b"]),
            clock.frame(r["a"]), clock.frame(r["b"]), run_length=r["length"], context_motion=r["context"],
            min_ssim=float(np.nanmin(s["ssim"][r["a"]:r["b"] + 1]))))

    repeats = repeated_segments(s)
    for r in repeats:
        length = r["length"]
        out.append(finding("frame_duplication", "visual", "repeated_segment", "high" if length >= 15 else "medium",
            "Segmen video berulang",
            f"Frame {clock.frame(r['dst'])}–{clock.frame(r['dst'] + length - 1)} ({fmt(clock.time(r['dst']))}) cocok dengan frame "
            f"{clock.frame(r['src'])}–{clock.frame(r['src'] + length - 1)} ({fmt(clock.time(r['src']))}); beda rata-rata sidik luma "
            f"{r['difference']:.2f}, sedangkan pada pergeseran tak sejajar {r['misaligned']:.2f}.",
            "Rangkaian gerak yang sama muncul dua kali. Ini konsisten dengan penyalinan segmen (looping). Penjelasan wajar yang perlu "
            "disingkirkan: tayangan ulang, animasi atau tampilan layar yang memang berulang.",
            clock.time(r["dst"]), clock.time(r["dst"] + length - 1), clock.frame(r["dst"]), clock.frame(r["dst"] + length - 1),
            source_start_frame=clock.frame(r["src"]), source_start_time=clock.time(r["src"]), length=length,
            difference=r["difference"], misaligned=r["misaligned"]))
    stats = {"identical_consecutive_frames": int(same.sum()), "frozen_runs_in_motion": len(dynamic),
             "static_runs": len(runs) - len(dynamic), "repeated_segments": len(repeats), "periodic": periodic}
    return out, stats


def repeated_segments(s: dict, min_len: int = 8, min_gap: int = 8) -> list[dict]:
    """Cari pasangan segmen i..i+L ~ j..j+L melalui LSH pada pHash, lalu verifikasi dengan sidik luma.

    Verifikasi membandingkan kecocokan pada penyejajaran yang diduga dengan kecocokan pada pergeseran +-3 frame.
    Adegan diam cocok pada semua pergeseran sehingga gugur; hanya gerak yang benar-benar terulang yang lolos.
    """
    n, hashes = s["n"], s["hashes"]
    if n < 2 * min_len + min_gap:
        return []
    thumbs = s["thumbs"].astype(np.int16)
    votes: dict[int, set] = defaultdict(set)
    for band in range(4):
        buckets = defaultdict(list)
        for i, key in enumerate(((hashes >> np.uint64(16 * band)) & np.uint64(0xFFFF)).tolist()):
            buckets[key].append(i)
        for items in buckets.values():
            if not 2 <= len(items) <= 40:  # keranjang penuh = adegan diam, tidak informatif
                continue
            for x, i in enumerate(items):
                for j in items[x + 1:]:
                    if j - i >= min_gap and bin(int(hashes[i] ^ hashes[j])).count("1") <= 8:
                        votes[j - i].add(i)
    found = []
    for offset, starts in sorted(votes.items(), key=lambda kv: -len(kv[1]))[:800]:
        if len(starts) < min_len // 2:
            continue
        diff = np.abs(thumbs[offset:] - thumbs[:-offset]).mean((1, 2))
        for a, b in _runs(diff <= 2.5):
            length = b - a + 1
            if length < min_len or length > offset and offset < min_len:
                continue
            idx = np.arange(a, b + 1)
            shifted = []
            for d in (-3, 3):
                k = idx + offset + d
                ok = (k >= 0) & (k < n)
                if ok.any():
                    shifted.append(np.abs(thumbs[idx[ok]] - thumbs[k[ok]]).mean())
            aligned, misaligned = float(diff[a:b + 1].mean()), float(min(shifted)) if shifted else 0.0
            if misaligned >= max(1.2, 2.5 * aligned):
                found.append({"src": int(a), "dst": int(a + offset), "length": int(min(length, offset)),
                              "difference": aligned, "misaligned": misaligned})
    found.sort(key=lambda r: (-r["length"], r["difference"]))
    kept: list[dict] = []
    for r in found:  # buang kecocokan yang tumpang tindih dengan yang lebih panjang
        if all(r["dst"] + r["length"] <= k["dst"] or r["dst"] >= k["dst"] + k["length"] for k in kept):
            kept.append(r)
    return sorted(kept[:50], key=lambda r: r["dst"])


def jumps(s: dict) -> tuple[np.ndarray, np.ndarray]:
    """Lonjakan beda frame relatif terhadap tetangganya."""
    mad = np.nan_to_num(s["mad"], nan=0.0)
    base = rolling_median(mad, 8)
    spread = rolling_median(np.abs(mad - base), 8) * 1.4826
    return mad, (mad - base) / np.maximum(spread, 0.15 + 0.1 * base)


def insertions(s: dict, clock: Clock, fps: float) -> tuple[list[dict], dict, set]:
    """Sisipan singkat: gambar sebelum dan sesudahnya menyambung, tetapi isi di antaranya berbeda."""
    out, used = [], set()
    thumbs = s["thumbs"].astype(np.int16)
    mad, score = jumps(s)
    cuts = np.flatnonzero((score > 8) & (mad > 6))
    limit = max(3, int(round(fps / clock.step * 0.7)))
    for x, a in enumerate(cuts):
        if a in used or a == 0:
            continue
        for b in cuts[x + 1:]:
            if b - a > limit:
                break
            outer = float(np.abs(thumbs[a - 1] - thumbs[b]).mean())
            inner = float(min(np.abs(thumbs[a] - thumbs[a - 1]).mean(), np.abs(thumbs[b - 1] - thumbs[b]).mean()))
            if inner > 8 and outer < min(0.25 * inner, 6.0):
                used.update((int(a), int(b)))
                out.append(finding("frame_insertion", "visual", "frame_insertion", "high" if inner > 20 else "medium",
                    "Dugaan sisipan frame",
                    f"{b - a} frame sampel (mulai frame {clock.frame(a)}) berbeda tajam dari sekitarnya (beda {inner:.1f}), sedangkan frame "
                    f"sebelum dan sesudahnya hampir menyambung (beda {outer:.1f}).",
                    "Pola ini konsisten dengan penyisipan frame asing. Kilatan lampu, gangguan sinyal, atau objek yang melintas "
                    "dekat kamera dapat menghasilkan pola serupa; periksa frame secara visual.",
                    clock.time(a), clock.time(b - 1), clock.frame(a), clock.frame(b - 1), inner_difference=inner, outer_difference=outer))
                break
    return out, {"abrupt_changes": int(len(cuts)), "insertions": len(out), "max_length_frames": limit * clock.step}, used


def deletions(s: dict, clock: Clock, frames: dict, scene_cuts: set[int], used: set, copied: list[tuple[int, int]] = ()) -> tuple[list[dict], dict]:
    out = []
    pts, interval = frames["pts"], frames["median_interval"]
    steps = np.diff(pts)
    regular = float(np.mean(np.abs(steps - interval) <= 0.15 * interval + 0.0015)) if len(steps) else 1.0
    gaps = np.flatnonzero(steps > 1.8 * interval) if interval > 0 else []
    if regular >= 0.9:
        for i in gaps[:100]:
            lost = int(round(steps[i] / interval)) - 1
            out.append(finding("frame_deletion", "visual", "timestamp_gap", "medium" if lost >= 2 else "low", "Celah timestamp",
                f"Jarak frame {i} ke {i + 1} adalah {steps[i] * 1000:.1f} ms, normalnya {interval * 1000:.1f} ms "
                f"(setara {lost} frame).",
                "Pada video ber-frame rate tetap, celah ini konsisten dengan frame yang hilang atau dihapus. Frame drop pada perangkat "
                "perekam merupakan penjelasan alternatif yang umum.", float(pts[i]), float(pts[i + 1]), int(i), int(i + 1),
                gap_ms=float(steps[i] * 1000), equivalent_frames=lost))

    mad, score = jumps(s)
    candidates = np.flatnonzero((score > 8) & (mad > 2.0) & (np.nan_to_num(s["hist_distance"]) < 0.30))
    ssim_med = rolling_median(np.nan_to_num(s["ssim"], nan=1.0), 8)
    count = 0
    for i in candidates:
        near_cut = any(abs(clock.frame(i) - c) <= 2 * clock.step for c in scene_cuts)
        drop = float(ssim_med[i] - np.nan_to_num(s["ssim"][i], nan=1.0))
        if near_cut or drop < 0.05 or any(abs(int(i) - u) <= 2 for u in used) or i < 3 or i > s["n"] - 3:
            continue
        # Potongan hanya mengubah satu selisih; gerak cepat mengubah beberapa frame berurutan.
        if mad[i] < 2.0 * max(mad[i - 1], mad[i + 1]):
            continue
        count += 1
        if count > 100:
            break
        # Segmen salinan selalu punya tepi yang melompat. Itu satu peristiwa, bukan bukti kedua yang bebas.
        edge = any(min(abs(clock.frame(i) - a), abs(clock.frame(i) - b - 1)) <= 2 * clock.step for a, b in copied)
        out.append(finding("frame_deletion", "visual", "temporal_jump", "low" if edge else "medium",
            "Lompatan pada tepi segmen duplikat" if edge else "Lompatan temporal dalam satu adegan",
            f"Perubahan pada frame {clock.frame(i)} sebesar {mad[i]:.2f} (skor {score[i]:.1f} terhadap tetangganya) dan SSIM turun "
            f"{drop:.3f}, sementara histogram warna tetap serupa (jarak {s['hist_distance'][i]:.2f}).",
            "Lompatan ini bertepatan dengan tepi segmen duplikat yang sudah dilaporkan, sehingga merupakan akibat dari peristiwa yang sama "
            "dan tidak dihitung sebagai bukti terpisah." if edge else
            "Latar sama tetapi posisi objek atau kamera melompat. Ini konsisten dengan frame yang dihapus (jump cut). Gerakan sangat cepat "
            "atau frame drop dapat menghasilkan pola yang sama.", clock.time(i), None, clock.frame(i), None,
            edge_of_duplicate=edge, jump_score=float(score[i]), mad=float(mad[i]), ssim_drop=drop))
    return out, {"timestamp_regularity": regular, "timestamp_gaps": int(len(gaps)), "visual_jumps": count,
                 "median_interval_ms": interval * 1000}


def optical_flow(s: dict, clock: Clock, scene_cuts: set[int], reported: list[dict]) -> tuple[list[dict], dict]:
    """Ringkas gerak dan tandai lonjakan yang belum dijelaskan metode lain."""
    flow = np.nan_to_num(s["flow"], nan=0.0)
    base = rolling_median(flow, 8)
    spread = rolling_median(np.abs(flow - base), 8) * 1.4826
    score = (flow - base) / np.maximum(spread, 0.5 + 0.2 * base)
    known = [f["start_frame"] for f in reported if f["start_frame"] is not None]
    known += [f["end_frame"] for f in reported if f["end_frame"] is not None]
    spikes = [int(i) for i in np.flatnonzero(score > 8)
              if i >= 3 and not any(abs(clock.frame(i) - c) <= 2 * clock.step for c in scene_cuts)]
    out = []
    for i in spikes:
        if any(abs(clock.frame(i) - k) <= 3 * clock.step for k in known):
            continue
        known.append(clock.frame(i))
        out.append(finding("optical_flow", "visual", "flow_discontinuity", "low", "Lonjakan optical flow",
            f"Besar gerak rata-rata {flow[i]:.2f} piksel/frame pada frame {clock.frame(i)}; median sekitarnya {base[i]:.2f}.",
            "Gerak antar-frame tidak sinambung dengan sekitarnya. Guncangan kamera dan gerak mendadak adalah penyebab umum.",
            clock.time(i), None, clock.frame(i), None, magnitude=float(flow[i]), local_median=float(base[i]), score=float(score[i])))
        if len(out) >= 50:
            break
    return out, {"mean_magnitude": float(flow.mean()), "max_magnitude": float(flow.max()), "p95_magnitude": float(np.percentile(flow, 95)),
                 "spikes": len(spikes), "unexplained_spikes": len(out)}
