@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
"%PHP%" artisan queue:restart
"%PHP%" scripts\setup.php stop-engine
echo Queue worker berhenti setelah pekerjaan yang sedang dipegangnya selesai.
echo Apache dan MySQL tidak dihentikan karena mungkin dipakai aplikasi lain. Hentikan lewat XAMPP Control Panel bila perlu.
if not defined VFA_UNATTENDED pause
