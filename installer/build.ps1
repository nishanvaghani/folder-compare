<#
.SYNOPSIS
  Builds installer\dist\FolderCompare-Setup.exe — a single-file, per-user Windows installer
  that contains the app, a trimmed copy of PHP and the demo data.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File installer\build.ps1
  powershell -ExecutionPolicy Bypass -File installer\build.ps1 -Version 1.1.0

  Needs (build machine only): PHP 8.2+ (winget install PHP.PHP.8.3) and internet access for
  Composer the first time. The C# compiler of .NET Framework 4 is part of Windows.
  End users need nothing: double-click the setup file.
#>
param(
    [string]$Version = '1.0.0',
    [string]$PhpDir,        # PHP folder to bundle (default: the installed php)
    [string]$Composer       # composer.phar (default: downloaded once to installer\build\tools)
)

$ErrorActionPreference = 'Stop'
$installer = $PSScriptRoot
$root = Split-Path $installer
$build = Join-Path $installer 'build'
$stage = Join-Path $build 'stage'
$dist = Join-Path $installer 'dist'
$csc = Join-Path $env:WINDIR 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'

function Step($text) { Write-Host "`n==> $text" -ForegroundColor Cyan }
function Copy-Tree($from, $to) { New-Item -ItemType Directory -Force $to | Out-Null; Copy-Item -Path (Join-Path $from '*') -Destination $to -Recurse -Force }

# ---------------------------------------------------------------- locate tools
Step 'Locating PHP'
if (-not $PhpDir) {
    $candidates = @(Get-ChildItem "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.*\php.exe" -ErrorAction SilentlyContinue)
    $command = Get-Command php -ErrorAction SilentlyContinue
    if ($command) { $candidates += Get-Item $command.Source }
    $phpExe = $candidates | Where-Object { Test-Path (Join-Path $_.DirectoryName 'ext') } | Select-Object -First 1
    if (-not $phpExe) { throw 'PHP not found. Install it (winget install PHP.PHP.8.3) or pass -PhpDir.' }
    $PhpDir = $phpExe.DirectoryName
}
$hostPhp = Join-Path $PhpDir 'php.exe'
Write-Host "  $PhpDir"
if (-not (Test-Path $csc)) { throw "C# compiler not found: $csc" }

if (-not $Composer) {
    $Composer = Join-Path $build 'tools\composer.phar'
    if (-not (Test-Path $Composer)) {
        Step 'Downloading Composer'
        New-Item -ItemType Directory -Force (Split-Path $Composer) | Out-Null
        Invoke-WebRequest 'https://getcomposer.org/download/latest-stable/composer.phar' -OutFile $Composer -UseBasicParsing
    }
}

# ---------------------------------------------------------------- stage
Step 'Preparing files'
if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
New-Item -ItemType Directory -Force $stage, $dist | Out-Null

# Application (production dependencies only)
$app = Join-Path $stage 'app'
foreach ($dir in 'config', 'public', 'src', 'templates') { Copy-Tree (Join-Path $root $dir) (Join-Path $app $dir) }
Copy-Item (Join-Path $root 'composer.json'), (Join-Path $root 'composer.lock') $app
& $hostPhp -d memory_limit=-1 $Composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --working-dir $app
if ($LASTEXITCODE -ne 0) { throw 'composer install failed' }
Remove-Item (Join-Path $app 'composer.json'), (Join-Path $app 'composer.lock')

# PHP: only what the app needs
$php = Join-Path $stage 'php'
New-Item -ItemType Directory -Force (Join-Path $php 'ext') | Out-Null
$runtimeDlls = 'php8ts.dll', 'libcrypto-3-x64.dll', 'libssl-3-x64.dll', 'libssh2.dll', 'nghttp2.dll', 'brotlicommon.dll', 'brotlidec.dll', 'brotlienc.dll', 'libsasl.dll'
Copy-Item (Join-Path $PhpDir 'php.exe') $php
foreach ($dll in $runtimeDlls) { $src = Join-Path $PhpDir $dll; if (Test-Path $src) { Copy-Item $src $php } }
foreach ($ext in 'curl', 'fileinfo', 'gd', 'mbstring', 'openssl', 'zip', 'opcache') {
    Copy-Item (Join-Path $PhpDir "ext\php_$ext.dll") (Join-Path $php 'ext')
}
Copy-Item (Join-Path $installer 'php.ini') $php
foreach ($license in 'license.txt', 'LICENSE') { $src = Join-Path $PhpDir $license; if (Test-Path $src) { Copy-Item $src (Join-Path $php 'PHP-LICENSE.txt') } }
# Visual C++ runtime next to php.exe, so the target PC needs no separate install (app-local deployment).
foreach ($dll in 'vcruntime140.dll', 'vcruntime140_1.dll') { Copy-Item (Join-Path $env:WINDIR "System32\$dll") $php }

# Demo data and icon
Copy-Tree (Join-Path $root 'test-data') (Join-Path $stage 'demo')
Copy-Item (Join-Path $installer 'assets\app.ico') $stage

# ---------------------------------------------------------------- compile launcher
Step 'Compiling FolderCompare.exe'
$versionFile = Join-Path $build 'Version.cs'
@"
[assembly: System.Reflection.AssemblyVersion("$Version.0")]
[assembly: System.Reflection.AssemblyFileVersion("$Version.0")]
namespace FolderCompare { static class BuildInfo { public const string Version = "$Version"; } }
"@ | Set-Content $versionFile -Encoding UTF8

$common = @('/nologo', '/optimize+', '/platform:anycpu', '/target:winexe', "/win32icon:$(Join-Path $installer 'assets\app.ico')",
    '/reference:System.Windows.Forms.dll', '/reference:System.Drawing.dll')
& $csc @common "/out:$(Join-Path $stage 'FolderCompare.exe')" $versionFile (Join-Path $installer 'src\Common.cs') (Join-Path $installer 'src\Launcher.cs')
if ($LASTEXITCODE -ne 0) { throw 'Launcher compilation failed' }

# ---------------------------------------------------------------- self-test
Step 'Testing the bundled PHP and app'
$modules = & (Join-Path $php 'php.exe') -n -c (Join-Path $php 'php.ini') -d "extension_dir=$(Join-Path $php 'ext')" -m
foreach ($m in 'curl', 'fileinfo', 'gd', 'mbstring', 'openssl', 'zip', 'Zend OPcache') {
    if ($modules -notcontains $m) { throw "Bundled PHP is missing extension: $m" }
}
$testData = Join-Path $build 'selftest-data'
if (Test-Path $testData) { Remove-Item $testData -Recurse -Force }
Copy-Tree (Join-Path $stage 'demo') (Join-Path $testData 'Demo')
New-Item -ItemType Directory -Force (Join-Path $testData 'sessions'), (Join-Path $testData 'logs'), (Join-Path $testData 'opcache') | Out-Null
$port = Get-Random -Minimum 49200 -Maximum 49900
$env:FOLDER_COMPARE_DESKTOP = '1'; $env:FOLDER_COMPARE_DATA = $testData
$server = Start-Process (Join-Path $php 'php.exe') -WorkingDirectory $app -WindowStyle Hidden -PassThru -ArgumentList @(
    '-c', "`"$(Join-Path $php 'php.ini')`"", '-d', "`"extension_dir=$(Join-Path $php 'ext')`"",
    '-d', "`"session.save_path=$(Join-Path $testData 'sessions')`"", '-d', 'opcache.cache_id=FolderCompare-selftest',
    '-d', "`"opcache.file_cache=$(Join-Path $testData 'opcache')`"", '-d', 'opcache.file_cache_fallback=1',
    '-S', "127.0.0.1:$port", '-t', "`"$(Join-Path $app 'public')`"")
Remove-Item Env:FOLDER_COMPARE_DESKTOP, Env:FOLDER_COMPARE_DATA
try {
    $page = $null
    for ($i = 0; $i -lt 60 -and -not $page; $i++) {
        if ($server.HasExited) { throw 'Bundled PHP server exited during the self-test.' }
        try { $page = Invoke-WebRequest "http://127.0.0.1:$port/" -SessionVariable session -UseBasicParsing -TimeoutSec 5 }
        catch { Start-Sleep -Milliseconds 250 }
    }
    if (-not $page) { throw 'Bundled PHP server did not answer within 15 seconds.' }
    $token = [regex]::Match($page.Content, '"csrf":"([0-9a-f]+)"').Groups[1].Value
    $session.Headers['X-CSRF-TOKEN'] = $token
    $summary = (Invoke-RestMethod "http://127.0.0.1:$port/api/compare.php" -WebSession $session).summary
    if ($summary.different -lt 1) { throw "Self-test compare returned no differences: $($summary | ConvertTo-Json -Compress)" }
    Write-Host "  page OK, demo compare OK ($($summary.different) different files)"
    try { Invoke-WebRequest "http://localhost.:$port/" -UseBasicParsing | Out-Null; throw 'Host check is not active' }
    catch { if ($_.Exception.Message -eq 'Host check is not active') { throw }; Write-Host '  foreign Host header rejected OK' }
} finally {
    Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue
}
Remove-Item $testData -Recurse -Force -ErrorAction SilentlyContinue

# ---------------------------------------------------------------- package
Step 'Packing payload'
$payload = Join-Path $build 'payload.zip'
if (Test-Path $payload) { Remove-Item $payload }
Add-Type -AssemblyName System.IO.Compression.FileSystem
[System.IO.Compression.ZipFile]::CreateFromDirectory($stage, $payload, [System.IO.Compression.CompressionLevel]::Optimal, $false)

Step 'Compiling FolderCompare-Setup.exe'
$setup = Join-Path $dist 'FolderCompare-Setup.exe'
& $csc @common '/reference:System.IO.Compression.dll' "/resource:$payload,payload.zip" "/resource:$(Join-Path $installer 'assets\app.ico'),app.ico" `
    "/out:$setup" $versionFile (Join-Path $installer 'src\Common.cs') (Join-Path $installer 'src\Setup.cs')
if ($LASTEXITCODE -ne 0) { throw 'Setup compilation failed' }

$size = [math]::Round((Get-Item $setup).Length / 1MB, 1)
Write-Host "`nDone: $setup ($size MB, version $Version)" -ForegroundColor Green
