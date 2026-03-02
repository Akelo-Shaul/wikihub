# WikiHub Build Script
# Produces:
#   deploy.zip       — Full deployment: React frontend + PHP API backend
#                      Extract directly into public_html/ on your WikiHub server
#   deploy-relay.zip — Relay server files only
#                      Extract into public_html/ on oauth.wpfoss.com
#
# Requirements:
#   - Node.js + npm  (for React build)
#   - php-server/vendor/ must exist (run: composer install --no-dev in php-server/)
#
# Usage:
#   .\build.ps1

$root      = $PSScriptRoot
$deployOut = Join-Path $root "deploy.zip"
$relayOut  = Join-Path $root "deploy-relay.zip"
$tmpDir    = Join-Path $root "_build_tmp"

# ── Clean previous builds ─────────────────────────────────────────────────────
Remove-Item $deployOut -ErrorAction SilentlyContinue
Remove-Item $relayOut  -ErrorAction SilentlyContinue
Remove-Item $tmpDir    -Recurse -Force -ErrorAction SilentlyContinue
New-Item    $tmpDir    -ItemType Directory | Out-Null
Write-Host ""
Write-Host "WikiHub Build Script"
Write-Host "──────────────────────────────"

# ── Step 1: Build React app ───────────────────────────────────────────────────
Write-Host "Building React app..."
Push-Location "$root\document-management"
npm run build 2>&1 | Tee-Object -Variable buildLog | Out-Null
if ($LASTEXITCODE -ne 0) {
    Pop-Location
    Write-Host $buildLog
    Write-Error "React build failed. Aborting."
    Remove-Item $tmpDir -Recurse -Force -ErrorAction SilentlyContinue
    exit 1
}
Pop-Location
Write-Host "  React build complete"

# ── Step 2: Stage React build → tmp root ─────────────────────────────────────
Copy-Item "$root\document-management\build\*" $tmpDir -Recurse -Force

# ── Step 3: Stage PHP backend → tmp/api/ ─────────────────────────────────────
$apiTmp = Join-Path $tmpDir "api"
New-Item $apiTmp -ItemType Directory | Out-Null

# Check vendor/ exists
if (-not (Test-Path "$root\php-server\vendor")) {
    Write-Warning "php-server\vendor\ not found. Run 'composer install --no-dev' in php-server/ first."
    Remove-Item $tmpDir -Recurse -Force
    exit 1
}

# public/ contents: index.php, .htaccess, install.php
Copy-Item "$root\php-server\public\*" $apiTmp -Recurse -Force

# src/ and vendor/ alongside
Copy-Item "$root\php-server\src"           (Join-Path $apiTmp "src")    -Recurse -Force
Copy-Item "$root\php-server\vendor"        (Join-Path $apiTmp "vendor") -Recurse -Force
Copy-Item "$root\php-server\composer.json" $apiTmp -Force
Copy-Item "$root\php-server\composer.lock" $apiTmp -Force

# Safety: never include .env in the ZIP
Get-ChildItem $apiTmp -Recurse -Filter ".env*" | Remove-Item -Force -ErrorAction SilentlyContinue

# Stage database/ at the root (install.php resolves schema via dirname(__DIR__) = public_html/)
if (Test-Path "$root\php-server\database") {
    Copy-Item "$root\php-server\database" (Join-Path $tmpDir "database") -Recurse -Force
} else {
    Write-Warning "php-server\database\ not found - install.php will fail to find schema.sql."
}

Write-Host "  PHP backend staged"

# ── Step 4: Compress deploy.zip ───────────────────────────────────────────────
# Use .NET ZipArchive directly so entry paths are stored with forward slashes.
# Compress-Archive on Windows stores backslashes, which breaks extraction on Linux.
Add-Type -Assembly 'System.IO.Compression'
Add-Type -Assembly 'System.IO.Compression.FileSystem'

function New-ZipFromDirectory {
    param([string]$SourceDir, [string]$ZipPath)
    $fs = [System.IO.File]::Open($ZipPath, [System.IO.FileMode]::Create)
    $zip = [System.IO.Compression.ZipArchive]::new($fs, [System.IO.Compression.ZipArchiveMode]::Create)
    Get-ChildItem $SourceDir -Recurse -File | ForEach-Object {
        $entry = $_.FullName.Substring($SourceDir.Length + 1).Replace('\', '/')
        $e = $zip.CreateEntry($entry, [System.IO.Compression.CompressionLevel]::Optimal)
        $dst = $e.Open()
        $src = [System.IO.File]::OpenRead($_.FullName)
        $src.CopyTo($dst); $src.Dispose(); $dst.Dispose()
    }
    $zip.Dispose(); $fs.Dispose()
}

function New-ZipFromFiles {
    param([string[]]$Files, [string]$ZipPath)
    $fs = [System.IO.File]::Open($ZipPath, [System.IO.FileMode]::Create)
    $zip = [System.IO.Compression.ZipArchive]::new($fs, [System.IO.Compression.ZipArchiveMode]::Create)
    $Files | ForEach-Object {
        $name = [System.IO.Path]::GetFileName($_)
        $e = $zip.CreateEntry($name, [System.IO.Compression.CompressionLevel]::Optimal)
        $dst = $e.Open()
        $src = [System.IO.File]::OpenRead($_)
        $src.CopyTo($dst); $src.Dispose(); $dst.Dispose()
    }
    $zip.Dispose(); $fs.Dispose()
}

New-ZipFromDirectory -SourceDir $tmpDir -ZipPath $deployOut
$sizeMB = [math]::Round((Get-Item $deployOut).Length / 1MB, 1)
Write-Host "  deploy.zip created (${sizeMB} MB)"

# ── Step 5: Compress deploy-relay.zip ────────────────────────────────────────
$relayFiles = @(
    "$root\relay\relay.php",
    "$root\relay\register.php",
    "$root\relay\admin.php",
    "$root\relay\.htaccess"
)
# Verify all relay files exist
$missing = $relayFiles | Where-Object { -not (Test-Path $_) }
if ($missing) {
    Write-Warning "Missing relay files: $($missing -join ', ')"
    Write-Warning "deploy-relay.zip was not created."
} else {
    New-ZipFromFiles -Files $relayFiles -ZipPath $relayOut
    $relKB = [math]::Round((Get-Item $relayOut).Length / 1KB, 1)
    Write-Host "  deploy-relay.zip created (${relKB} KB)"
}

# ── Step 6: Cleanup ───────────────────────────────────────────────────────────
Remove-Item $tmpDir -Recurse -Force

# ── Done ──────────────────────────────────────────────────────────────────────
Write-Host ""
Write-Host "Build complete!"
Write-Host ""
Write-Host "  deploy.zip       → extract to public_html/ on your WikiHub server"
Write-Host "  deploy-relay.zip → extract to public_html/ on oauth.wpfoss.com"
Write-Host ""
Write-Host "Reminders:"
Write-Host "  - Upload .htpasswd manually to oauth.wpfoss.com (never included in ZIP)"
Write-Host "  - Create .env on the server via install.php or manually"
Write-Host "  - See relay\setup-relay.md for full deployment instructions"
Write-Host ""
