import time
import uuid

from core.util import sha256


def wait(client, job, out, limit=120):
    for _ in range(limit * 4):
        state = client.post(f"/jobs/{job}/status", json={"output": out}).json()
        if state["status"] != "running" and not client.get("/health").json()["jobs_running"]:
            return state
        time.sleep(0.25)
    raise AssertionError("melewati batas waktu")


def test_token_required(client):
    assert client.get("/health", headers={"X-VFA-Token": "salah"}).status_code == 401
    assert client.get("/health").json()["status"] == "ok"


def test_foreign_address_rejected(client, monkeypatch):
    monkeypatch.setenv("VFA_ENGINE_ALLOWED_IPS", "")
    assert client.get("/health").status_code == 403


def test_full_job(client, root, videos):
    job = str(uuid.uuid4())
    body = {"id": job, "input": "videos/01_normal.mp4", "output": f"jobs/{job}", "expected_sha256": sha256(videos["normal"])}
    assert client.post("/jobs", json=body).status_code == 202
    assert wait(client, job, body["output"])["status"] == "completed"
    assert (root / "jobs" / job / "result.json").is_file()


def test_hash_mismatch_fails_job(client, videos):
    job = str(uuid.uuid4())
    body = {"id": job, "input": "videos/01_normal.mp4", "output": f"jobs/{job}", "expected_sha256": "0" * 64}
    client.post("/jobs", json=body)
    state = wait(client, job, body["output"])
    assert state["status"] == "failed" and "SHA-256" in state["error"]


def test_busy_then_cancel(client, videos):
    first, second = str(uuid.uuid4()), str(uuid.uuid4())
    make = lambda j: {"id": j, "input": "videos/01_normal.mp4", "output": f"jobs/{j}"}
    assert client.post("/jobs", json=make(first)).status_code == 202
    assert client.post("/jobs", json=make(second)).status_code == 409
    assert client.post(f"/jobs/{first}/cancel", json={"output": f"jobs/{first}"}).json()["cancelled"]
    assert wait(client, first, f"jobs/{first}")["status"] == "cancelled"


def test_intake_frame_compare(client, root, videos):
    r = client.post("/intake", json={"input": "videos/04_audio_terpotong.mkv", "output": "intake/x"}).json()
    assert r["preview"] == "preview.mp4" and (root / "intake/x/poster.jpg").is_file()
    for n in (10, 11):
        assert client.post("/frame", json={"input": "videos/01_normal.mp4", "output": f"fr/{n}.png", "frame": n}).status_code == 200
    c = client.post("/compare", json={"a": "fr/10.png", "b": "fr/11.png", "output": "fr/d.jpg"}).json()
    assert not c["identical"] and 0 < c["ssim"] < 1
    assert client.post("/compare", json={"a": "fr/10.png", "b": "fr/10.png", "output": "fr/d.jpg"}).json()["identical"]


def test_bad_input(client):
    assert client.post("/hash", json={"input": "../../etc/passwd"}).status_code == 422
    assert client.post("/jobs", json={"id": "x", "input": "a", "output": "b"}).status_code == 422
