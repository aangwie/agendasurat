# Membuat ikon launcher Android (rose-600 seperti tema web) tanpa aset biner
# dari luar. Jalankan: powershell -ExecutionPolicy Bypass -File tool/generate_launcher_icons.ps1
Add-Type -AssemblyName System.Drawing

function New-RoundedRect([float]$x, [float]$y, [float]$w, [float]$h, [float]$r) {
    $path = New-Object System.Drawing.Drawing2D.GraphicsPath
    $d = $r * 2
    $path.AddArc($x, $y, $d, $d, 180, 90)
    $path.AddArc($x + $w - $d, $y, $d, $d, 270, 90)
    $path.AddArc($x + $w - $d, $y + $h - $d, $d, $d, 0, 90)
    $path.AddArc($x, $y + $h - $d, $d, $d, 90, 90)
    $path.CloseFigure()
    return $path
}

function New-Icon([int]$size, [string]$file) {
    $bitmap = New-Object System.Drawing.Bitmap($size, $size)
    $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
    $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $graphics.Clear([System.Drawing.Color]::Transparent)

    $rect = New-Object System.Drawing.Rectangle(0, 0, $size, $size)
    $path = New-RoundedRect 0 0 $size $size ([float]($size * 0.22))
    $brush = New-Object System.Drawing.Drawing2D.LinearGradientBrush(
        $rect,
        [System.Drawing.Color]::FromArgb(244, 63, 94),
        [System.Drawing.Color]::FromArgb(159, 18, 57),
        45
    )
    $graphics.FillPath($brush, $path)

    # Amplop putih
    $penWidth = [float]([math]::Max(2, $size * 0.045))
    $pen = New-Object System.Drawing.Pen([System.Drawing.Color]::White, $penWidth)
    $pen.LineJoin = [System.Drawing.Drawing2D.LineJoin]::Round

    $left = [float]($size * 0.24)
    $top = [float]($size * 0.32)
    $width = [float]($size * 0.52)
    $height = [float]($size * 0.36)

    $envelope = New-RoundedRect $left $top $width $height ([float]($size * 0.05))
    $graphics.DrawPath($pen, $envelope)

    $graphics.DrawLine($pen, $left, $top, [float]($left + $width / 2), [float]($top + $height * 0.55))
    $graphics.DrawLine($pen, [float]($left + $width), $top, [float]($left + $width / 2), [float]($top + $height * 0.55))

    $bitmap.Save($file, [System.Drawing.Imaging.ImageFormat]::Png)

    $pen.Dispose()
    $envelope.Dispose()
    $brush.Dispose()
    $path.Dispose()
    $graphics.Dispose()
    $bitmap.Dispose()
}

$root = Split-Path -Parent $PSScriptRoot
$res = Join-Path $root 'android/app/src/main/res'

$densities = [ordered]@{
    'mdpi'    = 48
    'hdpi'    = 72
    'xhdpi'   = 96
    'xxhdpi'  = 144
    'xxxhdpi' = 192
}

foreach ($density in $densities.Keys) {
    $directory = Join-Path $res ("mipmap-" + $density)
    New-Item -ItemType Directory -Force -Path $directory | Out-Null
    New-Icon $densities[$density] (Join-Path $directory 'ic_launcher.png')
    Write-Host ("Ikon dibuat: " + $directory)
}

$storeDirectory = Join-Path $root 'assets/icon'
New-Item -ItemType Directory -Force -Path $storeDirectory | Out-Null
New-Icon 512 (Join-Path $storeDirectory 'playstore-icon.png')
Write-Host 'Selesai.'
