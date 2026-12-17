# Berkontribusi

Laporkan kesalahan atau usulkan fitur lewat GitHub Issues. Jangan pernah melampirkan video barang bukti, data pribadi, atau berkas `.env`; buat ulang masalahnya dengan `python python-engine/tests/synth.py samples`.

Kerjakan perubahan pada branch tersendiri dan sertakan pengujian. Jalankan `vendor/bin/pint`, `vendor/bin/phpunit`, dan `python -m pytest python-engine/tests` sebelum membuka pull request.

Metode deteksi baru harus mengembalikan struktur yang sama dengan metode lain: parameter, pengukuran, hasil, interpretasi, dan keterbatasan. Daftarkan pada `python-engine/core/methods.json`, sertakan video sintetis yang manipulasinya diketahui persis, dan buktikan video `01_normal.mp4` tetap tanpa anomali. Teks temuan harus memisahkan fakta terukur dari penafsiran dan menyebut penjelasan alternatif yang wajar. Perubahan ambang wajib disertai alasan dan hasil sebelum serta sesudahnya.

Dengan mengirim kontribusi, Anda setuju kontribusi tersebut dirilis di bawah lisensi MIT.
