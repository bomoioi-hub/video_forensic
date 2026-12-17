@echo off
setlocal
title VFA-Engine
cd /d "%~dp0python-engine"
if not exist ".venv\Scripts\python.exe" (
  echo [GAGAL] Lingkungan Python belum dipasang. Jalankan install.bat.
  pause
  exit /b 1
)
set PYTHONUTF8=1
".venv\Scripts\python.exe" -m api.server
if errorlevel 1 if not defined VFA_UNATTENDED pause
