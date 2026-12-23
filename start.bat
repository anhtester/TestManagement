@echo off
chcp 65001 >nul
"%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe" -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\windows\tm.ps1" -Action start %*
set TM_EXIT=%errorlevel%
if not "%TM_EXIT%"=="0" if not defined TM_NO_PAUSE pause
exit /b %TM_EXIT%
