"""Alur penuh lewat browser terhadap aplikasi yang sudah terpasang: tiga peran, unggah, analisis, laporan, review, verifikasi.

Jalankan hanya pada instalasi uji karena skrip ini membuat akun dan kasus.
Butuh: pip install playwright, Google Chrome, serta VFA_URL, VFA_ADMIN_EMAIL, dan VFA_ADMIN_PASSWORD.
"""
import os
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

URL = os.environ.get("VFA_URL", "http://localhost:8088").rstrip("/")
SAMPLES = Path(__file__).resolve().parents[2] / "samples"
OUT = Path(os.environ.get("VFA_E2E_OUT", "e2e-hasil"))
OUT.mkdir(parents=True, exist_ok=True)
problems: list[str] = []


def new_page(browser):
    page = browser.new_context(viewport={"width": 1440, "height": 900}, accept_downloads=True).new_page()
    page.set_default_timeout(60000)
    page.on("console", lambda m: problems.append(f"{page.url} konsol: {m.text}") if m.type == "error" else None)
    page.on("pageerror", lambda e: problems.append(f"{page.url} galat: {e}"))
    page.on("response", lambda r: problems.append(f"{r.status} {r.url}") if r.status >= 400 else None)
    return page


def login(page, email, password, new_password):
    page.goto(URL + "/login")
    page.fill("#email", email)
    page.fill("#password", password)
    page.click("button:has-text('Masuk')")
    if "/password" in page.url:
        for field, value in (("#cp", password), ("#np", new_password), ("#rp", new_password)):
            page.fill(field, value)
        page.click("text=Simpan kata sandi")
    page.wait_for_url(URL + "/")


def create_user(page, name, email, role):
    page.goto(URL + "/users")
    page.click("text=Pengguna baru")
    dialog = page.locator("#new-user")
    dialog.locator("[name=name]").fill(name)
    dialog.locator("[name=email]").fill(email)
    dialog.locator("select").select_option(role)
    page.wait_for_timeout(500)
    dialog.locator("button:has-text('Simpan')").click()
    return page.locator(".alert-success .hash").inner_text()


def analyze(page, evidence_url):
    page.goto(evidence_url)
    button = page.locator("button:has-text('Mulai analisis')")
    for _ in range(90):
        if button.count():
            break
        page.wait_for_timeout(1000)
        page.reload()
    button.click()
    page.locator("#workspace").wait_for(timeout=300000)
    return page.url.split("?")[0]


def main():
    with sync_playwright() as pw:
        browser = pw.chromium.launch(channel="chrome")
        admin = new_page(browser)
        login(admin, os.environ["VFA_ADMIN_EMAIL"], os.environ["VFA_ADMIN_PASSWORD"], "SandiAdmin-2026")
        first = create_user(admin, "Pemeriksa Uji", "pemeriksa@uji.test", "investigator")
        second = create_user(admin, "Peninjau Uji", "peninjau@uji.test", "reviewer")

        examiner = new_page(browser)
        login(examiner, "pemeriksa@uji.test", first, "SandiPeriksa-2026")
        examiner.goto(URL + "/cases/create")
        examiner.fill("#name", "Kasus uji")
        examiner.click("text=Simpan kasus")
        examiner.click("text=Tambah barang bukti")
        examiner.set_input_files("#files", [SAMPLES / "02_frame_duplikat.mp4", SAMPLES / "04_audio_terpotong.mkv"])
        examiner.click("#start")
        examiner.locator("#queue a").nth(1).wait_for()
        links = [a.get_attribute("href") for a in examiner.locator("#queue a").all()]
        jobs = [analyze(examiner, link) for link in links]

        examiner.goto(jobs[0])
        examiner.locator(".finding:has-text('Segmen video berulang')").wait_for()
        examiner.fill("#frame-number", "65")
        examiner.press("#frame-number", "Enter")
        examiner.locator("#frame-time:has-text('00:00:02.600')").wait_for()
        examiner.click("[data-tab=frames]")
        examiner.fill("#ca", "30")
        examiner.fill("#cb", "130")
        examiner.click("#compare-form button")
        examiner.locator("#compare-result img").first.wait_for()
        examiner.screenshot(path=OUT / "analisis.png", full_page=True)
        examiner.goto(jobs[1])
        examiner.locator(".finding:has-text('Senyap digital mutlak')").wait_for()

        examiner.goto(jobs[0])
        examiner.click("text=Buat laporan")
        examiner.click("button:has-text('Buat laporan')")
        examiner.locator("#pdf").wait_for(timeout=120000)
        examiner.click("text=Ajukan untuk review")
        examiner.locator(".alert-success").wait_for()

        reviewer = new_page(browser)
        login(reviewer, "peninjau@uji.test", second, "SandiTinjau-2026")
        reviewer.goto(URL + "/review")
        reviewer.locator("table a").first.click()
        reviewer.click("text=Mulai tinjau")
        for label in ("Setujui laporan", "Terbitkan PDF final"):
            reviewer.click(f"button:has-text('{label}')")
            reviewer.click(".swal2-confirm")
        reviewer.locator("text=Dokumen final").wait_for(timeout=120000)
        with reviewer.expect_download() as download:
            reviewer.click("text=Unduh PDF")
        download.value.save_as(OUT / "laporan.pdf")

        guest = new_page(browser)
        guest.goto(reviewer.locator("text=Buka halaman verifikasi").get_attribute("href"))
        guest.set_input_files("[name=pdf]", OUT / "laporan.pdf")
        guest.click("text=Periksa dokumen")
        guest.locator("text=Dokumen cocok").wait_for()

        examiner.goto(links[0])
        examiner.click("[data-verify]")
        examiner.locator("text=Barang bukti utuh").wait_for()
        admin.goto(URL + "/")
        admin.wait_for_timeout(1000)
        admin.screenshot(path=OUT / "dashboard.png", full_page=True)
        browser.close()
    print("\n".join(problems) or "Alur penuh lulus tanpa galat browser.")
    return bool(problems)


if __name__ == "__main__":
    sys.exit(main())
