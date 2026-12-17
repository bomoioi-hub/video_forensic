"""Pemanggilan FFmpeg/FFprobe yang aman: selalu daftar argumen, tidak pernah lewat shell."""
from __future__ import annotations

import json
import re
import subprocess
import sys
from pathlib import Path
from typing import Iterator

from core import config

# Berkas unggahan yang sebenarnya playlist (HLS, concat) dapat memancing FFmpeg membaca berkas lain
# atau menghubungi jaringan. Dua daftar putih ini menutup jalur tersebut.
SAFE_INPUT = [
    "-protocol_whitelist", "file,pipe",
    "-format_whitelist",
    "mov,mp4,m4a,3gp,3g2,mj2,avi,matroska,webm,asf,flv,mpeg,mpegts,mpegvideo,m4v,h264,hevc",
]
NO_WINDOW = {"creationflags": 0x08000000} if sys.platform == "win32" else {}


class MediaError(RuntimeError):
    """Kegagalan membaca media, dengan pesan yang layak ditampilkan kepada pemeriksa."""


def input_args(path: Path | str) -> list[str]:
    return [*SAFE_INPUT, "-i", f"file:{path}"]


def run(args: list[str], timeout: int = 3600) -> bytes:
    try:
        done = subprocess.run(args, stdin=subprocess.DEVNULL, capture_output=True, timeout=timeout, **NO_WINDOW)
    except FileNotFoundError as exc:
        raise MediaError(f"Program tidak ditemukan: {args[0]}. Periksa VFA_FFMPEG/VFA_FFPROBE.") from exc
    except subprocess.TimeoutExpired as exc:
        raise MediaError(f"Proses {Path(args[0]).name} melewati batas {timeout} detik.") from exc
    if done.returncode != 0:
        tail = done.stderr.decode("utf-8", "replace").strip().splitlines()[-3:]
        raise MediaError(f"{Path(args[0]).name} gagal: " + " | ".join(tail))
    return done.stdout


def ffmpeg(args: list[str], timeout: int = 3600) -> bytes:
    return run([config.ffmpeg(), "-hide_banner", "-nostdin", "-v", "error", "-y", *args], timeout)


def ffprobe_json(path: Path, args: list[str]) -> dict:
    out = run([config.ffprobe(), "-v", "error", *SAFE_INPUT, *args, "-of", "json", f"file:{path}"])
    return json.loads(out or b"{}")


def ffprobe_lines(path: Path, args: list[str]) -> Iterator[dict]:
    """Baca keluaran ffprobe baris demi baris sehingga video panjang tidak memenuhi memori."""
    cmd = [config.ffprobe(), "-v", "error", *SAFE_INPUT, *args, "-of", "compact=p=0", f"file:{path}"]
    with subprocess.Popen(cmd, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                          text=True, encoding="utf-8", errors="replace", **NO_WINDOW) as proc:
        for line in proc.stdout:
            row = dict(part.split("=", 1) for part in line.strip().split("|") if "=" in part)
            if row:
                yield row


def raw_frames(path: Path, width: int, height: int, pix_fmt: str, channels: int, vf: str = "") -> Iterator[bytes]:
    """Alirkan frame mentah dari FFmpeg tanpa menambah, membuang, atau menggandakan frame."""
    size = width * height * channels
    chain = ",".join(x for x in (vf, f"scale={width}:{height}:flags=area") if x)
    cmd = [config.ffmpeg(), "-hide_banner", "-nostdin", "-v", "error", *input_args(path), "-map", "0:v:0",
           "-vf", chain, "-fps_mode", "passthrough", "-f", "rawvideo", "-pix_fmt", pix_fmt, "pipe:1"]
    proc = subprocess.Popen(cmd, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                            bufsize=size, **NO_WINDOW)
    try:
        while True:
            buf = proc.stdout.read(size)
            if len(buf) < size:
                break
            yield buf
    finally:
        proc.stdout.close()
        proc.kill()
        proc.wait()


def tool_version(binary: str) -> str | None:
    try:
        first = run([binary, "-version"], 20).decode("utf-8", "replace").splitlines()[0]
    except (MediaError, IndexError, OSError):
        return None
    match = re.search(r"version (\S+)", first)
    return match.group(1) if match else first
