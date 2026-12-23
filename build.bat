@echo off
rem Builds installer\dist\FolderCompare-Setup.exe from the current code.
rem The version comes from src\Application.php (public const VERSION), so the app and the setup always match.
cd /d "%~dp0"
set VERSION=
for /f "tokens=2 delims='" %%v in ('findstr /c:"public const VERSION" src\Application.php') do set VERSION=%%v
if "%VERSION%"=="" (
    echo Could not read the version from src\Application.php.
    pause
    exit /b 1
)
echo Building Folder Compare %VERSION% ...
powershell -NoProfile -ExecutionPolicy Bypass -File installer\build.ps1 -Version %VERSION%
if errorlevel 1 (
    echo.
    echo BUILD FAILED - see the messages above.
    pause
    exit /b 1
)
echo.
echo Done: installer\dist\FolderCompare-Setup.exe (version %VERSION%)
explorer installer\dist
pause