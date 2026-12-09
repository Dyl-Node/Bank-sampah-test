# Bank Sampah Laravel

Aplikasi web untuk mengelola operasional bank sampah: data nasabah, kategori sampah, setoran, penarikan, dan saldo.

## Fitur

- Admin mengelola data nasabah, kategori sampah, dan transaksi.
- Nasabah dapat mendaftar akun sendiri, memperbarui profil dan kata sandi, serta melihat saldo dan riwayat transaksi.
- Nasabah dapat menyaring, mengekspor, dan mencetak riwayat; melihat ringkasan bulanan; menetapkan target tabungan; serta menerima notifikasi dalam aplikasi.
- Permintaan penarikan dicadangkan dari saldo tersedia dan harus disetujui admin sebelum dibukukan.
- Admin dapat meninjau dan menyetujui atau menolak permintaan penarikan nasabah.
- Data akun nasabah dibatasi agar hanya dapat melihat data miliknya.
- API menggunakan Laravel Sanctum untuk autentikasi.

## Persyaratan

- PHP 8.3 atau lebih baru dengan ekstensi `pdo_mysql` aktif.
- Composer.
- Node.js dan npm untuk memasang serta membangun aset frontend.
- MySQL atau MariaDB (Laragon menyediakannya).

## Instalasi di Windows

Buka PowerShell pada direktori proyek:

```powershell
cd C:\laragon\www\bank-sampah-laravel
```

Sebelum setup, jalankan MySQL/MariaDB dari Laragon dan buat database `bank_sampah_laravel` melalui phpMyAdmin. Jika `.env` belum ada, salin `.env.example` menjadi `.env`, lalu pastikan pengaturan `DB_*` mengarah ke database tersebut. Setelah itu jalankan setup, isi kategori awal, lalu buat akun admin:

```powershell
composer run setup
php artisan db:seed
php artisan app:reset-admin
```

Perintah `composer run setup` memasang dependensi, menyiapkan `.env` dan `APP_KEY`, menjalankan migrasi, serta membangun aset frontend. Perintah pembuatan admin meminta kata sandi dan konfirmasinya; kata sandi harus 8–72 karakter. Tidak ada kata sandi admin bawaan.

Database aplikasi dapat dilihat di phpMyAdmin dengan memilih `bank_sampah_laravel`. Pada perpindahan database, file SQLite lama tetap disimpan sebagai salinan lokal; setup baru tidak memindahkan data SQLite secara otomatis.

## Menjalankan aplikasi

```powershell
composer run serve
```

Buka `http://localhost:8000` pada komputer yang menjalankan aplikasi. Nasabah baru dapat mendaftar melalui halaman login.

### Akses dari perangkat lain

1. Pastikan perangkat berada di jaringan Wi-Fi/LAN yang sama.
2. Jalankan `ipconfig` di komputer server dan catat alamat IPv4.
3. Buka `http://<alamat-IPv4>:8000` dari perangkat lain.
4. Izinkan PHP melalui Windows Firewall jika diminta.

Server ini ditujukan untuk pengembangan di jaringan lokal. Jangan mengekspos server development langsung ke internet publik.
Pemindaian kamera langsung membutuhkan HTTPS atau localhost; saat membuka aplikasi melalui alamat IP HTTP, gunakan tombol **Ambil foto QR** atau ketik kode kartu.

## Tes

Jalankan seluruh tes PHPUnit:

```powershell
php artisan test --compact
```

Untuk membangun ulang aset frontend:

```powershell
npm run build
```

## Panduan kontribusi dan agen kode

- Ikuti pola dan struktur yang sudah digunakan proyek; gunakan ulang komponen yang tersedia.
- Sebelum menggunakan API package, periksa versi terpasang (`composer show --direct` atau `composer show <vendor/package>`; periksa `package.json` untuk package JavaScript). Gunakan dokumentasi Laravel Boost untuk perilaku Laravel yang bergantung versi.
- Aktifkan skill proyek yang sesuai sebelum mengubah backend Laravel, UI, deployment, atau tes. Jika `.ai/rules` tersedia, baca indeks dan aturan yang berlaku sebelum mengedit.
- Jangan menambah dependensi tanpa persetujuan. Gunakan validasi dan otorisasi pada lapisan yang tepat, serta hindari query database di Blade dan masalah N+1.
- Gunakan Artisan untuk membuat file Laravel dan jalankan perintah otomatis dengan `--no-interaction`, kecuali perintah memang perlu meminta input seperti pembuatan admin.
- Proyek menggunakan PHPUnit. Tambahkan tes perilaku yang relevan dan jalankan tes terfokus sebelum suite penuh.
- Setelah mengubah file PHP, jalankan `vendor/bin/pint --dirty --format agent`.
- Buat atau ubah dokumentasi hanya jika diminta.
