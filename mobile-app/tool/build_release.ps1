# Build APK rilis per arsitektur (ARMv7 / ARM64 / x86_64) dengan API hosting.
# Jalankan dari folder mobile-app:
#   powershell -ExecutionPolicy Bypass -File tool/build_release.ps1
# Parameter opsional:
#   -Version 1.0.6 -BaseUrl https://agendasurat.mufind.net
param(
    [string]$Version = '1.0.9',
    [string]$BaseUrl = 'https://agendasurat.mufind.net'
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
Set-Location $projectRoot

Write-Host "Membangun APK Agenda Surat $Version untuk $BaseUrl ..." -ForegroundColor Cyan

flutter pub get
if ($LASTEXITCODE -ne 0) {
    throw "flutter pub get gagal (kode $LASTEXITCODE)."
}

flutter build apk --release --split-per-abi --dart-define=API_BASE_URL=$BaseUrl
if ($LASTEXITCODE -ne 0) {
    throw "Build APK gagal (kode $LASTEXITCODE). APK lama tidak disalin ke folder releases/."
}

$outputDir = Join-Path $projectRoot 'build\app\outputs\flutter-apk'
$releaseDir = Join-Path $projectRoot 'releases'
New-Item -ItemType Directory -Force -Path $releaseDir | Out-Null

$targets = @(
    @{ Abi = 'armeabi-v7a'; Label = 'ARMv7 (Android 7 / 32-bit)' },
    @{ Abi = 'arm64-v8a';   Label = 'ARM64 (Android 8 / 64-bit)' },
    @{ Abi = 'x86_64';      Label = 'x86_64 (PC / emulator)' }
)

foreach ($target in $targets) {
    $source = Join-Path $outputDir ("app-{0}-release.apk" -f $target.Abi)
    $destination = Join-Path $releaseDir ("agenda-surat-{0}-{1}.apk" -f $Version, $target.Abi)

    if (-not (Test-Path $source)) {
        throw "Berkas APK tidak ditemukan: $source"
    }

    Copy-Item -Path $source -Destination $destination -Force
    $hash = (Get-FileHash -Algorithm SHA256 -Path $destination).Hash.ToLowerInvariant()

    Write-Host ("  {0,-12} {1,-34} {2}" -f $target.Abi, $target.Label, (Split-Path -Leaf $destination)) -ForegroundColor Green
    Write-Host ("               SHA-256: {0}" -f $hash) -ForegroundColor DarkGray
}

Write-Host "Selesai. APK tersedia di folder releases/." -ForegroundColor Cyan
