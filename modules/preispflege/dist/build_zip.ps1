# Erzeugt MasterDeskPro-Preispflege-1.0.0.zip fuer den Modulinstaller
$ErrorActionPreference = 'Stop'
$version = '1.0.0'
$src = Split-Path -Parent $PSScriptRoot
$distDir = $PSScriptRoot
$stageRoot = Join-Path $distDir 'stage'
$stage = Join-Path $stageRoot 'preispflege'
$zipPath = Join-Path $distDir "MasterDeskPro-Preispflege-$version.zip"
$utf8 = [System.Text.UTF8Encoding]::new($false)

if (Test-Path $stageRoot) { Remove-Item -Recurse -Force $stageRoot }
New-Item -ItemType Directory -Path $stage -Force | Out-Null

Get-ChildItem -Path $src -Force | Where-Object { $_.Name -ne 'dist' } | ForEach-Object {
    Copy-Item -Path $_.FullName -Destination (Join-Path $stage $_.Name) -Recurse -Force
}

Copy-Item -Path (Join-Path $distDir 'module.addon.json') -Destination (Join-Path $stage 'module.json') -Force
Copy-Item -Path (Join-Path $distDir 'INSTALL.txt') -Destination (Join-Path $stage 'INSTALL.txt') -Force

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
if (Test-Path $zipPath) { Remove-Item -Force $zipPath }
$zip = [System.IO.Compression.ZipFile]::Open($zipPath, 'Create')
Get-ChildItem -Path $stage -Recurse -File | ForEach-Object {
    $rel = $_.FullName.Substring($stageRoot.Length + 1).Replace('\', '/')
    [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $rel, 'Optimal')
}
$zip.Dispose()
Remove-Item -Recurse -Force $stageRoot
Write-Host "Created $zipPath ($((Get-Item $zipPath).Length) bytes)"
