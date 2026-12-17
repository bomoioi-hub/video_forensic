"""Proses anak untuk satu pekerjaan. Kegagalan atau pembatalan di sini tidak memengaruhi server API."""
from __future__ import annotations

import json
import sys
import time
import traceback
from pathlib import Path

from core.proc import MediaError
from core.util import safe_path, write_json


def main(job_file: str) -> int:
    folder = Path(job_file).parent
    job = json.loads(Path(job_file).read_text(encoding="utf-8"))
    last = {"t": 0.0, "stage": ""}

    def report(progress: float, stage: str) -> None:
        now = time.monotonic()
        if stage != last["stage"] or now - last["t"] > 1:
            write_json(folder / "status.json", {"status": "running", "progress": round(progress * 100, 1), "stage": stage})
            last.update(t=now, stage=stage)

    try:
        report(0.0, "Memuat mesin analisis")
        from analyzers import pipeline
        result = pipeline.run(safe_path(job["input"], must_exist=True), folder, job.get("parameters"), job.get("models", []), report)
        if job.get("expected_sha256") and job["expected_sha256"] != result["input"]["sha256"]:
            raise MediaError("SHA-256 salinan kerja tidak sama dengan hash barang bukti. Analisis dibatalkan.")
        write_json(folder / "result.json", result)
        write_json(folder / "status.json", {"status": "completed", "progress": 100, "stage": "Selesai"})
        return 0
    except (MediaError, ValueError) as exc:
        write_json(folder / "status.json", {"status": "failed", "progress": 0, "stage": "Gagal", "error": str(exc)})
    except Exception as exc:  # cacat program: rinciannya masuk log, bukan ke layar
        traceback.print_exc()
        write_json(folder / "status.json", {"status": "failed", "progress": 0, "stage": "Gagal",
                                            "error": f"Kesalahan internal mesin ({type(exc).__name__}). Rincian ada di engine.log."})
    return 1


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1]))
