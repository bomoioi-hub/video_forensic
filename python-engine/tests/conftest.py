import os
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
sys.path.insert(0, str(Path(__file__).resolve().parent))
TOKEN = "t" * 48


@pytest.fixture(scope="session")
def root(tmp_path_factory):
    """Storage root sementara; engine tidak pernah menyentuh data asli saat pengujian."""
    folder = tmp_path_factory.mktemp("storage")
    os.environ.update(VFA_STORAGE_ROOT=str(folder), VFA_ENGINE_TOKEN=TOKEN, VFA_MODELS_DIR=str(folder / "models"))
    (folder / "models").mkdir()
    return folder


@pytest.fixture(scope="session")
def videos(root):
    import synth
    return {make.__name__: make(root / "videos") for make in synth.ALL}


@pytest.fixture(scope="session")
def results(root, videos):
    """Jalankan pipeline lengkap satu kali untuk tiap video uji."""
    from analyzers import pipeline
    cache = {}

    def get(name):
        if name not in cache:
            cache[name] = pipeline.run(videos[name], root / "out" / name, {}, [], lambda p, s: None)
        return cache[name]
    return get


@pytest.fixture()
def client(root):
    from fastapi.testclient import TestClient

    from api.server import app
    os.environ["VFA_ENGINE_ALLOWED_IPS"] = "testclient"
    with TestClient(app, headers={"X-VFA-Token": TOKEN}) as c:
        yield c
