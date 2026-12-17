"""Adapter inferensi ONNX Runtime. Semua perilaku model ditentukan manifest, bukan kode."""
from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np

from core import proc
from core.util import finding
from deepfake import registry

NOT_CONFIGURED = "MODEL NOT CONFIGURED"


class OnnxModel:
    def __init__(self, entry: dict):
        import onnxruntime as ort
        options = ort.SessionOptions()
        options.log_severity_level = 3
        self.entry = entry
        self.session = ort.InferenceSession(entry["path"], options, providers=["CPUExecutionProvider"])
        self.input_name = self.session.get_inputs()[0].name
        spec = entry["input"]
        self.size = (int(spec["width"]), int(spec["height"]))
        self.rgb = spec.get("color", "RGB").upper() == "RGB"
        self.layout = spec.get("layout", "NCHW").upper()
        self.scale = float(spec.get("scale", 1 / 255))
        self.mean = np.asarray(spec.get("mean", [0, 0, 0]), np.float32)
        self.std = np.asarray(spec.get("std", [1, 1, 1]), np.float32)

    def score(self, image: np.ndarray) -> float:
        """Kembalikan skor 0..1 untuk kelas 'manipulasi/sintetis'."""
        x = cv2.resize(image, self.size, interpolation=cv2.INTER_AREA)
        if self.rgb:
            x = cv2.cvtColor(x, cv2.COLOR_BGR2RGB)
        x = (x.astype(np.float32) * self.scale - self.mean) / self.std
        x = x.transpose(2, 0, 1) if self.layout == "NCHW" else x
        raw = np.asarray(self.session.run(None, {self.input_name: x[None]})[0], float).ravel()
        spec = self.entry["output"]
        activation, index = spec.get("activation", "none"), int(spec.get("fake_index", 0))
        if activation == "softmax":
            raw = np.exp(raw - raw.max())
            raw /= raw.sum()
        elif activation == "sigmoid":
            raw = 1 / (1 + np.exp(-raw))
        value = float(raw[index])
        if not np.isfinite(value) or not -1e-4 <= value <= 1 + 1e-4:
            raise ValueError(f"Keluaran model {value} bukan skor 0..1; periksa 'activation' pada manifest.")
        return min(max(value, 0.0), 1.0)


def _faces(cascade, image: np.ndarray) -> list[tuple[int, int, int, int]]:
    gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
    scale = min(1.0, 640 / image.shape[1])
    found = cascade.detectMultiScale(cv2.resize(gray, None, fx=scale, fy=scale), 1.1, 6, minSize=(40, 40))
    faces = []
    for x, y, w, h in found if len(found) else []:
        pad = int(0.15 * w)
        x0, y0 = max(0, int((x - pad) / scale)), max(0, int((y - pad) / scale))
        faces.append((x0, y0, min(image.shape[1], int((x + w + pad) / scale)), min(image.shape[0], int((y + h + pad) / scale))))
    return faces


def run(path: Path, frames: dict, size: tuple[int, int], params: dict, enabled: list[str], progress) -> tuple[list[dict], list[dict]]:
    entries = [e for e in registry.discover() if e["id"] in enabled]
    if not entries:
        return [{"status": NOT_CONFIGURED, "message": "Tidak ada model deteksi yang terpasang dan diaktifkan. Pemeriksaan deepfake tidak "
                 "dilakukan; ketiadaan hasil ini tidak boleh dibaca sebagai 'tidak ada deepfake'."}], []

    pts, width, height = frames["pts"], *size
    marks = np.arange(pts[0], pts[-1] + 1e-9, params["deepfake_interval"])
    numbers = sorted(set(np.clip(np.searchsorted(pts, marks - 1e-6), 0, frames["count"] - 1).tolist()))
    if len(numbers) > params["deepfake_max_frames"]:
        numbers = sorted({numbers[i] for i in np.linspace(0, len(numbers) - 1, params["deepfake_max_frames"]).astype(int)})
    expr = "+".join(f"eq(n\\,{n})" for n in numbers[:1500])
    results, findings, models = [], [], []
    for entry in entries:
        base = {"model_id": entry["id"], "name": entry.get("name"), "version": entry.get("version"), "license": entry.get("license"),
                "task": entry.get("task"), "sha256": entry.get("sha256"), "limitations": entry.get("limitations"), "scores": []}
        if entry["status"] != "READY":
            results.append({**base, "status": entry["status"], "message": entry["message"]})
            continue
        try:
            models.append((OnnxModel(entry), base))
        except Exception as exc:  # berkas ONNX rusak atau opset tidak didukung
            results.append({**base, "status": "ERROR", "message": f"Model gagal dimuat: {exc}"})
    if not models:
        return results, findings

    cascade = cv2.CascadeClassifier(cv2.data.haarcascades + "haarcascade_frontalface_default.xml")
    failed: dict[str, str] = {}
    face_frames = 0
    for k, (number, buf) in enumerate(zip(numbers, proc.raw_frames(path, width, height, "bgr24", 3, f"select='{expr}'"))):
        image = np.frombuffer(buf, np.uint8).reshape(height, width, 3)
        faces = _faces(cascade, image)
        face_frames += bool(faces)
        for model, base in models:
            if base["model_id"] in failed:
                continue
            boxes = [(0, 0, width, height)] if model.entry.get("scope", "face") == "frame" else faces
            for box in boxes:
                x0, y0, x1, y1 = box
                try:
                    value = model.score(image[y0:y1, x0:x1])
                except Exception as exc:
                    failed[base["model_id"]] = f"Model tidak dapat memproses masukan: {exc}"
                    break
                base["scores"].append({"frame": int(number), "time": float(pts[number]), "score": value, "box": list(box)})
        progress((k + 1) / len(numbers))

    for model, base in models:
        entry, scores = model.entry, base["scores"]
        base.update({"frames_examined": len(numbers), "frames_with_faces": face_frames, "scope": entry.get("scope", "face"),
                     "parameters": {"interval": params["deepfake_interval"], "input": entry["input"], "output": entry["output"],
                                    "threshold": entry.get("threshold")}})
        if base["model_id"] in failed:
            results.append({**base, "status": "ERROR", "message": failed[base["model_id"]]})
            continue
        if not scores:
            results.append({**base, "status": "NO_FACE", "message": "Tidak ada wajah terdeteksi pada frame yang disampel; model tidak memberi skor."})
            continue
        values = np.array([s["score"] for s in scores])
        threshold = float(entry.get("threshold") or 0.5)
        above = float((values >= threshold).mean())
        base.update({"status": "COMPLETED", "mean_score": float(values.mean()), "max_score": float(values.max()),
                     "median_score": float(np.median(values)), "share_above_threshold": above, "threshold": threshold,
                     "message": f"{len(values)} wilayah dinilai; {above * 100:.0f}% di atas ambang {threshold:.2f}."})
        results.append(base)
        if above >= 0.3 and len(values) >= 3:
            hot = [s for s in scores if s["score"] >= threshold]
            findings.append(finding("deepfake_detection", "deepfake", entry["task"], "medium", f"Indikator model: {entry['name']}",
                f"{above * 100:.0f}% dari {len(values)} wilayah memperoleh skor ≥ {threshold:.2f} (rerata {values.mean():.2f}, maksimum {values.max():.2f}).",
                "Skor ini adalah keluaran statistik model, bukan probabilitas bahwa video palsu. Kompresi, resolusi rendah, dan wajah di luar "
                "data latih dapat menimbulkan false positive maupun false negative.",
                hot[0]["time"], hot[-1]["time"], hot[0]["frame"], hot[-1]["frame"], model=entry["id"], version=entry["version"],
                mean_score=float(values.mean()), max_score=float(values.max())))
    return results, findings
