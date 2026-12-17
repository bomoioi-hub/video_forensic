"""Grafik PNG untuk laporan PDF."""
from __future__ import annotations

from pathlib import Path

import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt
import numpy as np

NAVY, GRAY, AMBER, RED = "#12305a", "#8a94a3", "#b7791f", "#b42318"
plt.rcParams.update({"font.size": 8, "axes.spines.top": False, "axes.spines.right": False, "axes.edgecolor": GRAY,
                     "axes.labelcolor": "#333", "xtick.color": "#555", "ytick.color": "#555", "axes.titlesize": 9,
                     "axes.titleweight": "bold", "axes.titlelocation": "left", "font.family": "DejaVu Sans"})


def _save(fig, outdir: Path, name: str) -> str:
    (outdir / "charts").mkdir(exist_ok=True)
    fig.tight_layout()
    fig.savefig(outdir / "charts" / name, dpi=130)
    plt.close(fig)
    return f"charts/{name}"


def _line(outdir, name, t, y, title, ylabel, marks=(), logy=False):
    fig, ax = plt.subplots(figsize=(7.2, 2.1))
    ax.plot(t, y, color=NAVY, lw=0.8)
    for k, m in enumerate(marks):
        ax.axvline(m, color=AMBER, lw=0.7, ls="--", alpha=0.8, label="Batas adegan" if k == 0 else None)
    if len(marks):
        ax.legend(frameon=False, fontsize=7, loc="upper right")
    if logy:
        ax.set_yscale("symlog", linthresh=1)
    ax.set(title=title, xlabel="Waktu (detik)", ylabel=ylabel)
    ax.margins(x=0.01)
    return _save(fig, outdir, name)


def visual(outdir: Path, s: dict, native: dict, frames: dict, scenes: list[dict], clock) -> dict:
    t = np.array([clock.time(i) for i in range(s["n"])])
    cuts = [sc["start_time"] for sc in scenes[1:]][:80]
    charts = {
        "difference": _line(outdir, "difference.png", t, s["mad"], "Perbedaan antar-frame", "Beda rata-rata", cuts, True),
        "ssim": _line(outdir, "ssim.png", t, s["ssim"], "SSIM terhadap frame sebelumnya", "SSIM", cuts),
        "flow": _line(outdir, "flow.png", t, s["flow"], "Besar optical flow", "Piksel/frame", cuts, True),
        "luma": _line(outdir, "luma.png", t, s["luma"], "Kecerahan rata-rata", "Luma (0–255)", cuts),
        "noise": _line(outdir, "noise.png", frames["pts"][native["frame"]], native["noise"], "Perkiraan noise", "Simpangan baku", cuts),
    }
    fig, ax = plt.subplots(figsize=(7.2, 2.1))
    for kind, color in (("P", GRAY), ("B", "#c3cad4"), ("I", RED)):
        mask = frames["types"] == kind
        if mask.any():
            ax.scatter(frames["pts"][mask], frames["sizes"][mask] / 1024, s=5 if kind != "I" else 12, color=color, label=f"{kind}-frame", lw=0)
    ax.set(title="Ukuran paket per frame", xlabel="Waktu (detik)", ylabel="KiB")
    if ax.get_legend_handles_labels()[0]:
        ax.legend(frameon=False, ncol=3, fontsize=7, loc="upper right")
    ax.margins(x=0.01)
    charts["frame_size"] = _save(fig, outdir, "frame_size.png")
    return charts


def audio(outdir: Path, data: dict, result: dict) -> dict:
    wave = result["waveform"]
    fig, ax = plt.subplots(figsize=(7.2, 1.9))
    ax.fill_between(wave["t"], wave["min"], wave["max"], color=NAVY, lw=0.3)
    ax.set(title="Waveform", xlabel="Waktu (detik)", ylabel="Amplitudo", ylim=(-1.02, 1.02))
    ax.margins(x=0.01)
    charts = {"waveform": _save(fig, outdir, "waveform.png")}
    mel, times = data["mel_db"], data["times"]
    every = max(1, mel.shape[1] // 2000)
    fig, ax = plt.subplots(figsize=(7.2, 2.5))
    top = float(mel.max())
    image = ax.imshow(mel[:, ::every], origin="lower", aspect="auto", cmap="magma", vmin=top - 80, vmax=top,
                      extent=[float(times[0]), float(times[-1]), 0, 64])
    import librosa
    freq = librosa.mel_frequencies(n_mels=64, fmax=data["sr"] / 2)
    ticks = [0, 12, 24, 36, 48, 63]
    ax.set_yticks([x + 0.5 for x in ticks], [f"{freq[x] / 1000:.1f}" for x in ticks])
    ax.set(title="Spektrogram mel", xlabel="Waktu (detik)", ylabel="kHz")
    fig.colorbar(image, ax=ax, label="dB", pad=0.01)
    charts["spectrogram"] = _save(fig, outdir, "spectrogram.png")
    return charts
