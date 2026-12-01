@echo off
REM Starts the Folder Comparison app on http://localhost:8000
REM Only the "public" folder is served; source code and config stay private.
cd /d "%~dp0"

where php >nul 2>nul
if errorlevel 1 (
    echo PHP was not found on PATH. Install it with:  winget install PHP.PHP.8.3
    pause
    exit /b 1
)
if not exist vendor\autoload.php (
    echo Dependencies missing - run "composer install" first.
    pause
    exit /b 1
)

echo Folder Comparison running at http://localhost:8000  (Ctrl+C to stop)
start "" http://localhost:8000
php -S localhost:8000 -t public
