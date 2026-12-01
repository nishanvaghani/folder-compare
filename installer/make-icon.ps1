<#
  Draws the application icon (two documents being compared) and writes:
    installer/assets/app.ico            - multi-size icon for the .exe, installer and shortcuts
    public/assets/favicon.png           - window / taskbar icon of the app window
  Re-run only when the icon design changes; the outputs are committed.
#>
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing

$root = Split-Path $PSScriptRoot
$icoPath = Join-Path $PSScriptRoot 'assets\app.ico'
$faviconPath = Join-Path $root 'public\assets\favicon.png'
New-Item -ItemType Directory -Force (Split-Path $icoPath) | Out-Null

function New-RoundedRect([float]$x, [float]$y, [float]$w, [float]$h, [float]$r) {
    $p = New-Object System.Drawing.Drawing2D.GraphicsPath
    $d = 2 * $r
    $p.AddArc($x, $y, $d, $d, 180, 90)
    $p.AddArc($x + $w - $d, $y, $d, $d, 270, 90)
    $p.AddArc($x + $w - $d, $y + $h - $d, $d, $d, 0, 90)
    $p.AddArc($x, $y + $h - $d, $d, $d, 90, 90)
    $p.CloseFigure()
    return $p
}

function New-IconPng([int]$size) {
    $bmp = New-Object System.Drawing.Bitmap $size, $size, ([System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = 'AntiAlias'
    $g.Clear([System.Drawing.Color]::Transparent)
    $s = $size / 256.0

    # Blue rounded tile
    $tile = New-RoundedRect (8 * $s) (8 * $s) (240 * $s) (240 * $s) (52 * $s)
    $grad = New-Object System.Drawing.Drawing2D.LinearGradientBrush (New-Object System.Drawing.PointF 0, 0), (New-Object System.Drawing.PointF 0, $size), ([System.Drawing.Color]::FromArgb(59, 130, 246)), ([System.Drawing.Color]::FromArgb(29, 78, 216))
    $g.FillPath($grad, $tile)

    # Two pages
    $white = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::White)
    $pageL = New-RoundedRect (40 * $s) (52 * $s) (80 * $s) (152 * $s) (12 * $s)
    $pageR = New-RoundedRect (136 * $s) (52 * $s) (80 * $s) (152 * $s) (12 * $s)
    $g.FillPath($white, $pageL)
    $g.FillPath($white, $pageR)

    # Text lines; the changed line is highlighted on both pages
    if ($size -ge 24) {
        $line = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(148, 163, 184))
        $red = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(220, 38, 38))
        $green = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(22, 163, 74))
        $h = [Math]::Max(1.5, 14 * $s)
        foreach ($i in 0..4) {
            $y = (76 + $i * 24) * $s
            $bl = $line; $br = $line
            if ($i -eq 2) { $bl = $red; $br = $green }
            $g.FillRectangle($bl, 54 * $s, $y, 52 * $s, $h)
            $g.FillRectangle($br, 150 * $s, $y, 52 * $s, $h)
        }
    }
    $g.Dispose()

    $ms = New-Object System.IO.MemoryStream
    $bmp.Save($ms, [System.Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
    return , $ms.ToArray()
}

$sizes = 16, 20, 24, 32, 40, 48, 64, 128, 256
$images = @{}
foreach ($size in $sizes) { $images[$size] = New-IconPng $size }

# ICO container with PNG-compressed entries (supported since Windows Vista)
$out = New-Object System.IO.MemoryStream
$w = New-Object System.IO.BinaryWriter $out
$w.Write([UInt16]0); $w.Write([UInt16]1); $w.Write([UInt16]$sizes.Count)
$offset = 6 + 16 * $sizes.Count
foreach ($size in $sizes) {
    $dim = if ($size -ge 256) { 0 } else { $size }
    $w.Write([byte]$dim); $w.Write([byte]$dim); $w.Write([byte]0); $w.Write([byte]0)
    $w.Write([UInt16]1); $w.Write([UInt16]32)
    $w.Write([UInt32]$images[$size].Length); $w.Write([UInt32]$offset)
    $offset += $images[$size].Length
}
foreach ($size in $sizes) { $w.Write($images[$size]) }
$w.Flush()
[System.IO.File]::WriteAllBytes($icoPath, $out.ToArray())
[System.IO.File]::WriteAllBytes($faviconPath, $images[64])

Write-Host "Wrote $icoPath"
Write-Host "Wrote $faviconPath"
