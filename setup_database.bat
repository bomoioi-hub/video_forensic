@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
if not exist .env "%PHP%" scripts\setup.php env || goto :fail
"%PHP%" scripts\setup.php database || goto :fail
"%PHP%" artisan migrate --force || goto :fail
"%PHP%" artisan db:seed --force || goto :fail
echo [OK] Database siap.
if not defined VFA_NOPAUSE pause
exit /b 0
:fail
echo [GAGAL] Penyiapan database berhenti. Baca pesan di atas.
if not defined VFA_NOPAUSE pause
exit /b 1
