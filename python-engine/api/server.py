"""API internal. Hanya mendengarkan di loopback dan selalu menuntut token bersama."""
from __future__ import annotations

import hmac
import os
import socket
import sys
from contextlib import asynccontextmanager

import psutil
import uvicorn
from fastapi import Depends, FastAPI, Header, HTTPException, Request
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field

from core import config, proc
from core.jobs import Busy, JobManager
from core.util import PathError, safe_path, sha256
from deepfake import registry
from frame_analysis import extract
from metadata import probe

jobs = JobManager()
JOB_ID = r"^[0-9a-f-]{36}$"


def authorize(x_vfa_token: str = Header(default="")) -> None:
    expected = config.token()
    if len(expected) < 32 or not hmac.compare_digest(x_vfa_token.encode(), expected.encode()):
        raise HTTPException(401, "Token internal tidak sah.")


@asynccontextmanager
async def lifespan(_: FastAPI):
    (config.storage_root() / "tmp").mkdir(parents=True, exist_ok=True)
    yield
    jobs.stop_all()


app = FastAPI(title="Video Forensics Engine", version=config.ENGINE_VERSION, docs_url=None, redoc_url=None, openapi_url=None,
              dependencies=[Depends(authorize)], lifespan=lifespan)


@app.middleware("http")
async def local_only(request: Request, call_next):
    allowed = {"127.0.0.1", "::1", *filter(None, config.get("VFA_ENGINE_ALLOWED_IPS").replace(" ", "").split(","))}
    if request.client is None or request.client.host not in allowed:
        return JSONResponse({"detail": "Alamat tidak diizinkan."}, 403)
    return await call_next(request)


@app.exception_handler(PathError)
async def bad_path(_, exc):
    return JSONResponse({"detail": str(exc)}, 422)


@app.exception_handler(proc.MediaError)
async def bad_media(_, exc):
    return JSONResponse({"detail": str(exc)}, 422)


class FileRequest(BaseModel):
    input: str = Field(max_length=500)


class IntakeRequest(FileRequest):
    output: str = Field(max_length=500)
    make_preview: bool = True


class JobRequest(FileRequest):
    id: str = Field(pattern=JOB_ID)
    output: str = Field(max_length=500)
    expected_sha256: str | None = Field(default=None, pattern=r"^[0-9a-f]{64}$")
    parameters: dict = {}
    models: list[str] = []


class FrameRequest(FileRequest):
    output: str = Field(max_length=500)
    frame: int = Field(ge=0)
    time: float | None = None


class CompareRequest(BaseModel):
    a: str = Field(max_length=500)
    b: str = Field(max_length=500)
    output: str = Field(max_length=500)


class StatusRequest(BaseModel):
    output: str = Field(max_length=500)


@app.get("/health")
def health() -> dict:
    config.storage_root().mkdir(parents=True, exist_ok=True)
    disk = psutil.disk_usage(str(config.storage_root()))
    memory = psutil.virtual_memory()
    return {"status": "ok", "version": config.ENGINE_VERSION, "python": sys.version.split()[0], "ffmpeg": proc.tool_version(config.ffmpeg()),
            "ffprobe": proc.tool_version(config.ffprobe()), "jobs_running": jobs.running(), "max_jobs": config.max_jobs(),
            "cpu_percent": psutil.cpu_percent(0.1), "memory_percent": memory.percent, "memory_total": memory.total,
            "disk_free": disk.free, "disk_total": disk.total}


@app.get("/models")
def list_models() -> list[dict]:
    return [registry.public(e) for e in registry.discover()]


@app.post("/hash")
def compute_hash(body: FileRequest) -> dict:
    return {"sha256": sha256(safe_path(body.input, must_exist=True))}


@app.post("/intake")
def intake(body: IntakeRequest) -> dict:
    """Validasi isi berkas, ringkasan metadata, gambar mini, dan pratinjau yang dapat diputar browser."""
    source, folder = safe_path(body.input, must_exist=True), safe_path(body.output)
    raw = probe.probe(source)
    meta = probe.summarize(raw)
    folder.mkdir(parents=True, exist_ok=True)
    at = min((meta["duration"] or 0) * 0.1, 10)
    proc.ffmpeg(["-ss", f"{at:.3f}", *proc.input_args(source), "-map", "0:v:0", "-frames:v", "1", "-vf", "scale=480:-2", "-update", "1",
                 f"file:{folder / 'poster.jpg'}"], timeout=300)
    native = (
        ("mp4" in (meta["format_name"] or "") and meta["video"]["codec"] == "h264" and meta["video"]["pix_fmt"] in ("yuv420p", "yuvj420p")
         and (meta["audio"] is None or meta["audio"]["codec"] in ("aac", "mp3")))
        or (source.suffix == ".webm" and meta["video"]["codec"] in ("vp8", "vp9", "av1")))
    preview = None
    if not native and body.make_preview:
        preview = "preview.mp4"
        # Turunan untuk diputar di browser saja; tidak pernah dipakai sebagai bahan analisis.
        proc.ffmpeg([*proc.input_args(source), "-map", "0:v:0", "-map", "0:a:0?", "-vf", "scale='min(1280,trunc(iw/2)*2)':-2", "-c:v", "libx264",
                     "-preset", "veryfast", "-crf", "23", "-pix_fmt", "yuv420p", "-fps_mode", "passthrough", "-c:a", "aac", "-b:a", "128k",
                     "-movflags", "+faststart", f"file:{folder / preview}"], timeout=4 * 3600)
    return {"summary": meta, "poster": "poster.jpg", "preview": preview, "browser_playable": bool(native)}


@app.post("/jobs", status_code=202)
def start_job(body: JobRequest) -> dict:
    safe_path(body.input, must_exist=True)
    config.clean_params(body.parameters)
    try:
        jobs.start(body.id, body.model_dump())
    except Busy as exc:
        raise HTTPException(409, str(exc)) from exc
    return {"accepted": True}


@app.exception_handler(ValueError)
async def bad_value(_, exc):
    return JSONResponse({"detail": str(exc)}, 422)


@app.post("/jobs/{job_id}/status")
def job_status(job_id: str, body: StatusRequest) -> dict:
    return jobs.status(job_id, body.output)


@app.post("/jobs/{job_id}/cancel")
def cancel_job(job_id: str, body: StatusRequest) -> dict:
    return {"cancelled": jobs.cancel(job_id, body.output)}


@app.post("/frame")
def frame(body: FrameRequest) -> dict:
    target = safe_path(body.output)
    if target.suffix != ".png":
        raise PathError("Keluaran harus .png")
    if not target.is_file():
        extract.single_png(safe_path(body.input, must_exist=True), body.frame, target, body.time)
    return {"file": body.output, "sha256": sha256(target), "size": target.stat().st_size}


@app.post("/compare")
def compare(body: CompareRequest) -> dict:
    """Bandingkan dua frame: SSIM, PSNR, beda rata-rata, histogram, dan peta selisih."""
    import cv2
    import numpy as np

    from frame_analysis.scan import hist, phash, ssim

    def load(relative: str):
        image = cv2.imdecode(np.frombuffer(safe_path(relative, must_exist=True).read_bytes(), np.uint8), cv2.IMREAD_COLOR)
        if image is None:
            raise proc.MediaError("Gambar frame tidak dapat dibaca.")
        return image
    a, b = load(body.a), load(body.b)
    if a.shape != b.shape:
        b = cv2.resize(b, (a.shape[1], a.shape[0]), interpolation=cv2.INTER_AREA)
    diff = cv2.absdiff(a, b)
    gray_a, gray_b = cv2.cvtColor(a, cv2.COLOR_BGR2GRAY), cv2.cvtColor(b, cv2.COLOR_BGR2GRAY)
    target = safe_path(body.output)
    target.parent.mkdir(parents=True, exist_ok=True)
    peak = diff.max(2)
    view = cv2.applyColorMap(cv2.convertScaleAbs(peak, alpha=255.0 / max(int(peak.max()), 1)), cv2.COLORMAP_INFERNO)
    target.write_bytes(cv2.imencode(".jpg", view, [cv2.IMWRITE_JPEG_QUALITY, 88])[1].tobytes())
    identical = bool(peak.max() == 0)
    return {"identical": identical, "ssim": round(ssim(gray_a, gray_b), 6), "psnr": None if identical else round(float(cv2.PSNR(a, b)), 3),
            "mean_difference": round(float(diff.mean()), 4), "max_difference": int(peak.max()),
            "hist_distance": round(float(cv2.compareHist(hist(a), hist(b), cv2.HISTCMP_BHATTACHARYYA)), 5),
            "hash_distance": bin(phash(gray_a) ^ phash(gray_b)).count("1"), "map": body.output}


def main() -> None:
    if len(config.token()) < 32:
        raise SystemExit("VFA_ENGINE_TOKEN belum diatur atau kurang dari 32 karakter. Jalankan install.bat terlebih dahulu.")
    host, port = config.get("VFA_ENGINE_HOST", "127.0.0.1"), int(config.get("VFA_ENGINE_PORT", "8077"))
    with socket.socket() as probe_socket:
        probe_socket.settimeout(1)
        if probe_socket.connect_ex((host, port)) == 0:  # start.bat dijalankan dua kali: jangan timpa PID mesin yang hidup
            print(f"Port {port} sudah dipakai; mesin kemungkinan sudah berjalan.")
            return
    pid_file = config.storage_root() / "tmp" / "engine.pid"
    pid_file.parent.mkdir(parents=True, exist_ok=True)
    pid_file.write_text(str(os.getpid()))
    uvicorn.run(app, host=host, port=port, log_level="info", server_header=False)


if __name__ == "__main__":
    main()
