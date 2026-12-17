@echo off
setlocal EnableExtensions
cd /d "%~dp0"
call scripts\_locate.bat || exit /b 1
title VFA-Queue
"%PHP%" artisan vfa:maintenance
start "VFA-Queue-Analysis" /min "%PHP%" artisan queue:work --queue=analysis --timeout=0 --sleep=2
"%PHP%" artisan queue:work --queue=default --timeout=0 --sleep=2
