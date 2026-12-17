@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
echo === Pemeriksaan lingkungan VIDEO FORENSICS AI ===
"%PHP%" scripts\setup.php check
set RESULT=%ERRORLEVEL%
if exist vendor\autoload.php if exist .env (
  echo.
  echo === Pemeriksaan aplikasi ===
  "%PHP%" artisan vfa:check
)
if not defined VFA_NOPAUSE pause
exit /b %RESULT%
