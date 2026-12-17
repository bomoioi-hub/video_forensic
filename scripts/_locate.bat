@echo off
rem Menentukan PHP, XAMPP, dan Python untuk seluruh skrip. Atur XAMPP_HOME bila lokasinya tidak lazim.
if not defined XAMPP_HOME (
  for %%D in (C D E F) do if not defined XAMPP_HOME if exist "%%D:\xampp\php\php.exe" set "XAMPP_HOME=%%D:\xampp"
)
set "PHP="
if defined XAMPP_HOME if exist "%XAMPP_HOME%\php\php.exe" set "PHP=%XAMPP_HOME%\php\php.exe"
if not defined PHP for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP set "PHP=%%P"
if not defined PHP (
  echo [GAGAL] PHP tidak ditemukan. Pasang XAMPP atau atur variabel XAMPP_HOME.
  exit /b 1
)
for %%P in ("%PHP%") do set "PATH=%%~dpP;%PATH%"
set "VENV=%~dp0..\python-engine\.venv\Scripts\python.exe"
exit /b 0
