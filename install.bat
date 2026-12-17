@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
set VFA_NOPAUSE=1
echo ============================================
echo   Instalasi VIDEO FORENSICS AI
echo ============================================
echo.
echo [1/8] Mengaktifkan ekstensi PHP
"%PHP%" scripts\setup.php phpini || goto :fail
echo.
echo [2/8] Memeriksa XAMPP, PHP, Composer, Python, FFmpeg, dan database
"%PHP%" scripts\setup.php check || goto :fail
echo.
echo [3/8] Memasang dependency PHP
if exist composer.phar (
  "%PHP%" composer.phar install --no-dev --optimize-autoloader --no-interaction || goto :fail
) else (
  call composer install --no-dev --optimize-autoloader --no-interaction || goto :fail
)
echo.
echo [4/8] Memasang mesin Python (beberapa menit)
if not exist "%VENV%" (
  for %%V in (3.12 3.13 3.11) do if not exist "%VENV%" py -%%V -m venv python-engine\.venv >nul 2>&1
  if not exist "%VENV%" python -m venv python-engine\.venv || goto :fail
)
"%VENV%" -m pip install --upgrade pip --quiet
"%VENV%" -m pip install -r python-engine\requirements.txt || goto :fail
echo.
echo [5/8] Membuat .env dan kunci acak
"%PHP%" scripts\setup.php env || goto :fail
echo.
echo [6/8] Menyiapkan penyimpanan dan database
for %%F in (framework\cache\data framework\sessions framework\views logs app\private) do if not exist "storage\%%F" mkdir "storage\%%F"
call setup_database.bat || goto :fail
echo.
echo [7/8] Membuat akun Super Admin
if defined VFA_UNATTENDED (
  "%PHP%" artisan vfa:create-admin --if-missing --generate --name="Super Admin" --email="%VFA_ADMIN_EMAIL%" || goto :fail
) else (
  "%PHP%" artisan vfa:create-admin --if-missing || goto :fail
)
echo.
echo [8/8] Mengatur Apache dan memeriksa koneksi Laravel ke Python
"%PHP%" scripts\setup.php vhost
"%PHP%" artisan config:clear >nul
start "VFA-Engine" /min cmd /c start_python_engine.bat
echo Menunggu mesin Python menyala...
"%PHP%" scripts\setup.php port-open engine --wait=90
"%PHP%" artisan vfa:check --engine || goto :fail
echo.
echo [SELESAI] Mulai ulang Apache dari XAMPP Control Panel, lalu jalankan start.bat.
echo Salin berkas .env ke tempat terpisah yang aman. Tanpa VFA_CHAIN_KEY, rantai audit tidak dapat diverifikasi.
if not defined VFA_UNATTENDED pause
exit /b 0
:fail
echo.
echo [GAGAL] Instalasi berhenti. Perbaiki masalah di atas lalu jalankan install.bat lagi; langkah yang sudah selesai aman diulang.
if not defined VFA_UNATTENDED pause
exit /b 1
