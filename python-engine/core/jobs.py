"""Pengelola pekerjaan: tiap analisis berjalan di proses terpisah, statusnya dicatat di disk."""
from __future__ import annotations

import json
import os
import subprocess
import sys
import threading
import time
from pathlib import Path

import psutil

from core import config
from core.proc import NO_WINDOW
from core.util import safe_path, write_json


class Busy(RuntimeError):
    pass


class JobManager:
    def __init__(self) -> None:
        self.children: dict[str, subprocess.Popen] = {}
        self.lock = threading.Lock()

    def running(self) -> int:
        return sum(p.poll() is None for p in self.children.values())

    def start(self, job_id: str, payload: dict) -> None:
        with self.lock:
            current = self.children.get(job_id)
            if current and current.poll() is None:
                return  # permintaan ulang untuk pekerjaan yang sama
            if self.running() >= config.max_jobs():
                raise Busy("Mesin sedang mengerjakan analisis lain.")
            self.children = {k: p for k, p in self.children.items() if p.poll() is None}
            folder = safe_path(payload["output"])
            folder.mkdir(parents=True, exist_ok=True)
            for old in ("result.json", "status.json"):
                (folder / old).unlink(missing_ok=True)
            write_json(folder / "job.json", payload)
            write_json(folder / "status.json", {"status": "running", "progress": 0, "stage": "Menyiapkan"})
            env = {**os.environ, "PYTHONUTF8": "1", "MPLCONFIGDIR": str(config.storage_root() / "tmp" / "mpl"),
                   "NUMBA_CACHE_DIR": str(config.storage_root() / "tmp" / "numba")}
            with open(folder / "engine.log", "ab") as log:
                self.children[job_id] = subprocess.Popen([sys.executable, "-m", "core.worker", str(folder / "job.json")],
                                                         cwd=config.ENGINE_DIR, env=env, stdin=subprocess.DEVNULL, stdout=log, stderr=log, **NO_WINDOW)

    def status(self, job_id: str, output: str) -> dict:
        # Baca status proses sebelum berkas: proses yang selesai di antaranya tetap terbaca benar.
        child = self.children.get(job_id)
        alive = child is not None and child.poll() is None
        file = safe_path(output) / "status.json"
        state = self._read(file)
        if state is None:
            return {"status": "unknown"}
        if state["status"] == "running" and not alive:
            state = {"status": "failed", "progress": 0, "stage": "Gagal", "error": "Proses analisis berhenti tidak normal (misalnya mesin dimulai ulang atau kehabisan memori)."}
            write_json(file, state)
        return state

    @staticmethod
    def _read(file: Path) -> dict | None:
        for _ in range(5):
            try:
                return json.loads(file.read_text(encoding="utf-8"))
            except FileNotFoundError:
                return None
            except (PermissionError, ValueError):
                time.sleep(0.05)
        return None

    def cancel(self, job_id: str, output: str) -> bool:
        child = self.children.get(job_id)
        if not child or child.poll() is not None:
            return False
        try:
            parent = psutil.Process(child.pid)
            tree = [*parent.children(recursive=True), parent]  # termasuk FFmpeg yang dijalankannya
            for p in tree:
                p.kill()
            psutil.wait_procs(tree, timeout=10)
        except psutil.NoSuchProcess:
            pass
        write_json(safe_path(output) / "status.json", {"status": "cancelled", "progress": 0, "stage": "Dibatalkan"})
        return True

    def stop_all(self) -> None:
        for child in self.children.values():
            if child.poll() is None:
                child.kill()
