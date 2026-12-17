# Dokumentasi API

## REST API baca-saja

Buat token di **Akun dan kata sandi**. Token berlaku 90 hari, mewarisi izin pemiliknya, dan dibatasi 120 permintaan per menit.

```
curl -H "Authorization: Bearer TOKEN" -H "Accept: application/json" http://localhost:8088/api/v1/cases
```

| Metode dan alamat | Isi |
|---|---|
| `GET /api/v1/me` | Pemilik token |
| `GET /api/v1/cases` | Daftar kasus, 50 per halaman (`?page=`) |
| `GET /api/v1/cases/{uuid}` | Satu kasus dan barang buktinya |
| `GET /api/v1/evidence/{uuid}` | Barang bukti, metadata, dan daftar analisis |
| `GET /api/v1/analyses/{uuid}` | Status, parameter, lingkungan, dan hasil tiap metode |
| `GET /api/v1/analyses/{uuid}/findings` | Seluruh temuan |
| `GET /api/v1/reports` | Laporan dan SHA-256 PDF final |

Objek di luar kewenangan dijawab `404`. Tanpa token `401`, tanpa izin `403`, terlalu sering `429`.

## API internal mesin Python

Hanya dapat diakses dari loopback dengan header `X-VFA-Token`. Semua jalur relatif terhadap penyimpanan privat; jalur absolut dan `..` ditolak dengan `422`.

| Metode dan alamat | Badan | Kegunaan |
|---|---|---|
| `GET /health` | – | Versi, FFmpeg, beban CPU, memori, disk |
| `GET /models` | – | Manifest model dan statusnya |
| `POST /hash` | `input` | SHA-256 |
| `POST /intake` | `input`, `output`, `make_preview` | Validasi, metadata, poster, pratinjau |
| `POST /jobs` | `id`, `input`, `output`, `expected_sha256`, `parameters`, `models` | Memulai analisis. `409` bila mesin sibuk |
| `POST /jobs/{id}/status` | `output` | Status, kemajuan, galat |
| `POST /jobs/{id}/cancel` | `output` | Menghentikan analisis beserta FFmpeg-nya |
| `POST /frame` | `input`, `output`, `frame`, `time` | Satu frame PNG lossless |
| `POST /compare` | `a`, `b`, `output` | SSIM, PSNR, histogram, pHash, peta selisih |

Hasil analisis ditulis ke `result.json` (skema versi 1) di direktori keluaran.
