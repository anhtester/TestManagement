@echo off
chcp 65001 >nul
if not exist "%~dp0tools\windows\tm.ps1" (
  echo.
  echo DỪNG LẠI: file này đang nằm trong file zip chưa giải nén, hoặc thiếu các file đi kèm.
  echo Bấm chuột phải vào file zip, chọn Extract All, rồi mở thư mục vừa giải nén và chạy lại %~nx0.
  echo.
  if not defined TM_NO_PAUSE pause
  exit /b 1
)
"%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe" -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\windows\tm.ps1" -Action start %*
set TM_EXIT=%errorlevel%
if not "%TM_EXIT%"=="0" if not defined TM_NO_PAUSE pause
exit /b %TM_EXIT%
