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
  "%PHP%" scripts\setup.php port-open db --wait=45
)
for /f "usebackq delims=" %%U in (`call "%PHP%" scripts\setup.php url`) do set "URL=%%U"
"%PHP%" scripts\setup.php port-open app
if not errorlevel 1 goto :services
tasklist /FI "IMAGENAME eq httpd.exe" 2>nul | find /I "httpd.exe" >nul
if not errorlevel 1 (
  echo [PERIKSA] Apache sudah berjalan tetapi belum melayani aplikasi. Hentikan lalu nyalakan lagi Apache dari XAMPP Control Panel.
  goto :services
)
if exist "%XAMPP_HOME%\apache_start.bat" (
  echo Menyalakan Apache...
  start "VFA-Apache" /min /d "%XAMPP_HOME%" cmd /c apache_start.bat
  "%PHP%" scripts\setup.php port-open app --wait=20 || "%PHP%" scripts\setup.php apache-help
)
:services
"%PHP%" artisan queue:restart >nul
start "VFA-Engine" /min cmd /c start_python_engine.bat
start "VFA-Queue" /min cmd /c start_queue.bat
echo Menunggu layanan menyala...
"%PHP%" scripts\setup.php port-open engine --wait=90
"%PHP%" artisan vfa:check --engine
"%PHP%" scripts\setup.php port-open app
if errorlevel 1 (
  echo [GAGAL] Aplikasi belum dapat dibuka di %URL% karena Apache belum melayaninya. Ikuti petunjuk di atas.
) else (
  if not defined VFA_UNATTENDED start "" "%URL%"
  echo Aplikasi siap di %URL%. Jalankan stop.bat untuk menghentikan mesin dan antrean.
)
if not defined VFA_UNATTENDED pause
