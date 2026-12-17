# Keamanan

Laporkan kerentanan secara tertutup lewat menu **Security → Report a vulnerability** di GitHub, bukan lewat issue publik. Sertakan langkah pengulangan dan dampaknya, tanpa data perkara sungguhan. Versi yang didukung adalah rilis terbaru.

## Yang dilindungi aplikasi

Berkas asli disimpan di luar web root dengan nama acak dan atribut read-only. Tipe berkas diperiksa dari isinya, lalu dari FFprobe dengan daftar putih format dan protokol, sehingga playlist yang menyamar sebagai video tidak dapat memancing FFmpeg membuka berkas lain atau jaringan. FFmpeg selalu dipanggil dengan daftar argumen, tidak pernah lewat shell. Mesin Python hanya mendengarkan di loopback, menuntut token acak 64 karakter, dan hanya dapat menyentuh satu direktori penyimpanan. Halaman web memakai CSP tanpa skrip sebaris, proteksi CSRF, pembatasan percobaan masuk, dan sesi terenkripsi.

## Yang tidak dijamin

Chain of custody dan audit log bersifat append-only lewat trigger database dan terikat HMAC, sehingga perubahan dapat **terdeteksi**. Ini bukan penyimpanan yang mustahil diubah: orang yang menguasai server sekaligus `VFA_CHAIN_KEY` dapat menulis ulang seluruh rantai. Simpan kunci dan cadangan di tempat terpisah, dan cantumkan hash PDF final pada berita acara di luar sistem.

XAMPP ditujukan untuk pengembangan. Bila aplikasi dibuka ke jaringan, beri kata sandi pada akun root MySQL, batasi phpMyAdmin, aktifkan HTTPS, lalu ubah `SESSION_SECURE_COOKIE` menjadi `true`. Enkripsi disk tempat barang bukti disimpan.
