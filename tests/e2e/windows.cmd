@echo off
rem Uji pemasangan di Windows bersih. Semua langkah berada dalam satu proses karena runner CI mematikan proses latar di akhir tiap langkah.
cd /d C:\video-forensics-ai
set PHP=C:\xampp\php\php.exe
where composer
call :step mysql || exit /b 1
call :step install || exit /b 1
call :step reinstall || exit /b 1
rem Runner memiliki IIS pada port 80: start.bat harus menjelaskan bentrokan itu, lalu berhasil setelah port bebas.
call :step bentrok || exit /b 1
call :step start || goto :apache
call :step rahasia || exit /b 1
call :step alur || exit /b 1
call :step cadangan || exit /b 1
call :step stop || exit /b 1
echo SEMUA LANGKAH LULUS
exit /b 0

:step
echo.
echo ================ %1 ================
call :%1
if errorlevel 1 (
  echo GAGAL PADA LANGKAH: %1
  exit /b 1
)
exit /b 0

:mysql
start "" /min /d C:\xampp cmd /c mysql_start.bat
%PHP% scripts\setup.php port-open 3306 --wait=60
exit /b %ERRORLEVEL%

:install
call install.bat > C:\install.log 2>&1
type C:\install.log
findstr /C:"[SELESAI]" C:\install.log >nul
exit /b %ERRORLEVEL%

:reinstall
call install.bat > C:\install2.log 2>&1
type C:\install2.log
findstr /C:"langkah ini dilewati" C:\install2.log >nul || exit /b 1
findstr /C:"[SELESAI]" C:\install2.log >nul
exit /b %ERRORLEVEL%

:bentrok
call start.bat > C:\bentrok.txt 2>&1
type C:\bentrok.txt
findstr /C:"Port 80 dipakai" C:\bentrok.txt >nul || exit /b 1
findstr /C:"Aplikasi siap" C:\bentrok.txt >nul && exit /b 1
net stop W3SVC /y
net stop http /y
call stop.bat
%PHP% scripts\setup.php port-open 80 && exit /b 1
exit /b 0

:start
call start.bat
%PHP% scripts\setup.php port-open app --wait=30
exit /b %ERRORLEVEL%

:rahasia
curl -fsS -o nul http://localhost:8088/login || exit /b 1
for %%P in (.env storage/logs/laravel.log ../.env composer.json) do (
  curl -s -o nul -w "%%P %%{http_code}" --path-as-is "http://localhost:8088/%%P" > C:\kode.txt
  type C:\kode.txt & echo.
  findstr /E /C:" 200" C:\kode.txt >nul && exit /b 1
)
exit /b 0

:alur
for /f "tokens=2 delims=:" %%A in ('findstr /C:"sekali pakai" C:\install.log') do for /f "tokens=1" %%B in ("%%A") do set VFA_ADMIN_PASSWORD=%%B
python tests\e2e\flow.py
exit /b %ERRORLEVEL%

:cadangan
%PHP% artisan vfa:backup --with-files || exit /b 1
for /f %%B in ('dir /b storage\app\private\backups') do %PHP% artisan vfa:restore %%B --force || exit /b 1
call check_environment.bat
exit /b %ERRORLEVEL%

:stop
call stop.bat
%PHP% scripts\setup.php port-open engine && exit /b 1
exit /b 0

:apache
netstat -ano | findstr /R /C:":80 .*LISTENING" /C:":443 .*LISTENING" /C:":8088 .*LISTENING"
tasklist | findstr /I "httpd inetinfo w3wp nginx java"
cd /d C:\xampp
type apache_start.bat
start /b "" apache\bin\httpd.exe > C:\httpd.txt 2>&1
ping -n 6 127.0.0.1 >nul
type C:\httpd.txt
type apache\logs\error.log
exit /b 1
