@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
echo PERINGATAN: pemulihan mengganti seluruh isi database saat ini.
echo Hentikan aplikasi dengan stop.bat sebelum melanjutkan.
"%PHP%" artisan vfa:restore
pause
