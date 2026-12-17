@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
set ARGS=
choice /c YT /m "Sertakan barang bukti asli, hasil analisis, dan laporan"
if errorlevel 2 goto :run
set ARGS=--with-files
:run
"%PHP%" artisan vfa:backup %ARGS%
pause
