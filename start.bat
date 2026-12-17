@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
if not exist .env (
  echo Aplikasi belum dipasang. Jalankan install.bat.
  pause
  exit /b 1
)
"%PHP%" scripts\setup.php port-open db
if errorlevel 1 if exist "%XAMPP_HOME%\mysql_start.bat" (
  echo Menyalakan MySQL...
  start "VFA-MySQL" /min /d "%XAMPP_HOME%" cmd /c mysql_start.bat
  timeout /t 6 /nobreak >nul
)
for /f "usebackq delims=" %%U in (`call "%PHP%" scripts\setup.php url`) do set "URL=%%U"
"%PHP%" scripts\setup.php port-open app
if errorlevel 1 if exist "%XAMPP_HOME%\apache_start.bat" (
  echo Menyalakan Apache...
  start "VFA-Apache" /min /d "%XAMPP_HOME%" cmd /c apache_start.bat
  timeout /t 4 /nobreak >nul
)
start "VFA-Engine" /min cmd /c start_python_engine.bat
start "VFA-Queue" /min cmd /c start_queue.bat
echo Menunggu layanan menyala...
timeout /t 10 /nobreak >nul
"%PHP%" artisan vfa:check --engine
start "" "%URL%"
echo Aplikasi dibuka di %URL%. Jalankan stop.bat untuk menghentikan mesin dan antrean.
pause
