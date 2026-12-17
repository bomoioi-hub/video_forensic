"""Integrasi adapter memakai model ONNX buatan yang hanya menghitung rerata piksel. Model ini BUKAN detektor."""
import json

import numpy as np
import pytest

from deepfake import registry


@pytest.fixture()
def model(root):
    import onnx
    from onnx import TensorProto, helper
    folder = root / "models" / "dummy"
    folder.mkdir(exist_ok=True)
    nodes = [helper.make_node("GlobalAveragePool", ["x"], ["g"]), helper.make_node("Flatten", ["g"], ["f"]),
             helper.make_node("ReduceMean", ["f"], ["y"], keepdims=1)]
    graph = helper.make_graph(nodes, "g", [helper.make_tensor_value_info("x", TensorProto.FLOAT, [None, 3, 32, 32])],
                              [helper.make_tensor_value_info("y", TensorProto.FLOAT, None)])
    proto = helper.make_model(graph, opset_imports=[helper.make_opsetid("", 13)])
    proto.ir_version = 8
    onnx.save(proto, str(folder / "m.onnx"))
    manifest = {"id": "dummy", "name": "Model uji", "version": "0", "license": "CC0", "source": "tests", "task": "ai_generated", "scope": "frame",
                "file": "m.onnx", "threshold": 0.1, "input": {"width": 32, "height": 32}, "output": {"activation": "none", "fake_index": 0}}
    (folder / "manifest.json").write_text(json.dumps(manifest))
    yield folder, manifest
    import shutil
    shutil.rmtree(folder)


def _run(root, videos, name, enabled):
    from analyzers import pipeline
    return pipeline.run(videos["normal"], root / "out" / name, {"ela_samples": 0, "run_audio": False}, enabled, lambda p, s: None)


def test_enabled_model_scores_frames(root, videos, model):
    r = _run(root, videos, "df", ["dummy"])
    d = r["deepfake"][0]
    assert d["status"] == "COMPLETED" and d["frames_examined"] == 8 and len(d["sha256"]) == 64
    assert 0 < d["mean_score"] < 1 and d["parameters"]["threshold"] == 0.1
    assert any(f["domain"] == "deepfake" for f in r["findings"])


def test_disabled_model_is_not_used(root, videos, model):
    assert _run(root, videos, "df2", [])["deepfake"][0]["status"] == "MODEL NOT CONFIGURED"


def test_missing_weights_and_wrong_hash(model):
    folder, manifest = model
    (folder / "manifest.json").write_text(json.dumps({**manifest, "sha256": "0" * 64}))
    assert registry.discover()[0]["status"] == "INVALID"
    (folder / "manifest.json").write_text(json.dumps({**manifest, "file": "none.onnx"}))
    assert registry.discover()[0]["status"] == "MODEL NOT CONFIGURED"
    (folder / "manifest.json").write_text(json.dumps({**manifest, "file": "../../x.onnx"}))
    assert registry.discover()[0]["status"] == "INVALID"


def test_broken_weights_reported(root, videos, model):
    folder, _ = model
    (folder / "m.onnx").write_bytes(b"rusak")
    assert _run(root, videos, "df3", ["dummy"])["deepfake"][0]["status"] == "ERROR"
