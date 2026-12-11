# Bank Sampah Digital

Proyek ini dipisahkan menjadi dua folder:

- `frontend/`: HTML, CSS, JavaScript, ikon, manifest, dan aset statis.
- `backend/`: CodeIgniter 4, API, konfigurasi, database, dan vendor PHP.

`backend/public/index.php` menyajikan file dari `frontend/` dan meneruskan
request API ke CodeIgniter. Dengan demikian frontend dan backend tetap memakai
origin yang sama serta tidak memerlukan konfigurasi CORS.

## Menjalankan

Windows:

```powershell
.\run.bat
```

Atau dari folder `backend`:

```powershell
php spark serve --host 0.0.0.0 --port 8080
```

Buka `http://localhost:8080/` dari komputer. Untuk membuka dari HP, hubungkan
HP dan komputer ke Wi-Fi yang sama, lalu buka alamat IP komputer pada port 8080,
misalnya `http://192.168.18.29:8080/`.

## Database

Pastikan database `bank_sampah_ci4` sudah dibuat dan konfigurasi
`backend/.env` sesuai dengan MySQL/MariaDB yang digunakan.

Untuk membuat tabel dan akun administrator:

```powershell
cd backend
php spark migrate
php spark db:seed AdminSeeder
```

Akun administrator bawaan:

- ID pengguna: `admin`
- Kata sandi: `sadil123`
