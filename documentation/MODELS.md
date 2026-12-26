# Memasang model deteksi deepfake

Proyek ini sengaja tidak menyertakan atau merekomendasikan model tertentu, karena kinerja dan lisensi bobot harus dinilai laboratorium sendiri. Model apa pun dapat dipakai selama berformat ONNX, menerima satu gambar, dan mengeluarkan skor 0 sampai 1 (langsung, sigmoid, atau softmax).

1. Buat folder `python-engine/models/nama-model/` dan letakkan berkas `.onnx` di dalamnya.
2. Salin `python-engine/models/manifest.example.json` menjadi `manifest.json` di folder yang sama, lalu isi sesuai dokumentasi model.
3. Buka **Pengaturan sistem → Model deteksi deepfake → Pindai folder model**.
4. Bila statusnya `READY`, tekan **Aktifkan**. Model baru selalu nonaktif, dan model yang bobotnya berubah dinonaktifkan kembali.

| Kunci | Arti |
|---|---|
| `id`, `name`, `version`, `license`, `source` | Identitas yang dicetak pada laporan |
| `task` | `deepfake`, `face_swap`, `face_manipulation`, `synthetic_face`, atau `ai_generated` |
| `scope` | `face` (wajah terdeteksi lebih dulu) atau `frame` (seluruh frame) |
| `sha256` | Opsional. Bila diisi, bobot yang berbeda ditolak |
| `threshold` | Ambang skor. Ambil dari evaluasi model, jangan ditebak |
| `input` | `width`, `height`, `color` (RGB/BGR), `layout` (NCHW/NHWC), `scale`, `mean`, `std`. Kesalahan di sini membuat skor tidak bermakna |
| `output` | `activation` (`none`, `sigmoid`, `softmax`) dan `fake_index` |
| `evaluation`, `limitations` | Ikut dicetak pada laporan |

Hanya ONNX yang diterima karena format berbasis pickle PyTorch dapat menjalankan kode saat dimuat. Model PyTorch dikonversi dengan `torch.onnx.export`. Sebelum dipakai dalam perkara, uji model pada video yang keasliannya Anda ketahui dan yang kompresinya serupa dengan barang bukti.
