@echo off
setlocal EnableExtensions DisableDelayedExpansion
pushd "%~dp0" || exit /b 1
chcp 65001 >nul
set "PYTHONUTF8=1"
set "PYTHONUNBUFFERED=1"
set "PYTHONPATH="
if not exist ".venv\Scripts\python.exe" (
    python -m venv .venv
    if errorlevel 1 goto failed
)
".venv\Scripts\python.exe" windows_launcher.py
if errorlevel 1 goto failed
popd
exit /b 0

:failed
echo Startup failed. See the message above and the .windows logs.
popd
if /i not "%~1"=="--no-pause" pause
exit /b 1
