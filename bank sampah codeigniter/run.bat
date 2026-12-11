@echo off
setlocal

cd /d "%~dp0backend"
where php >nul 2>nul
if errorlevel 1 (
    echo PHP tidak ditemukan di PATH.
    echo Aktifkan PHP Laragon atau tambahkan PHP ke PATH.
    pause
    exit /b 1
)

echo Menjalankan aplikasi dari folder backend...
echo Buka http://localhost:8080/ dari komputer ini.
php spark serve --host 0.0.0.0 --port 8080
