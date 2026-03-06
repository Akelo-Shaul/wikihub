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

# ── Step 3.5: Obfuscate PHP code ──────────────────────────────────────────────
Write-Host "Obfuscating PHP code..."

# Robust PHP Detection
$phpExe = "php"
$phpFound = $false

if (Get-Command $phpExe -ErrorAction SilentlyContinue) {
    $phpFound = $true
} else {
    # Try Laragon default paths
    $laragonPhpDir = "C:\laragon\bin\php"
    if (Test-Path $laragonPhpDir) {
        $foundPhp = Get-ChildItem "$laragonPhpDir\*\php.exe" | Select-Object -First 1
        if ($foundPhp) {
            $phpExe = $foundPhp.FullName
            $phpFound = $true
            Write-Host "  Detected Laragon PHP: $phpExe"
        }
    }
}

$yakproPath = "C:\Tools\yakpro-po\yakpro-po.php"
if (Test-Path $yakproPath) {
    if ($phpFound) {
        # Obfuscate the staged src directory
        $srcTmp = Join-Path $apiTmp "src"
        $obfTmp = Join-Path $apiTmp "src_obfuscated"
        
        # Run Yakpro-PO (output goes to $obfTmp/yakpro-po/obfuscated)
        & $phpExe $yakproPath $srcTmp -o $obfTmp | Out-Null
        
        if (Test-Path "$obfTmp/yakpro-po/obfuscated") {
            Remove-Item $srcTmp -Recurse -Force
            Move-Item "$obfTmp/yakpro-po/obfuscated" $srcTmp
            Remove-Item $obfTmp -Recurse -Force
            Write-Host "  Obfuscation complete"
        } else {
            Write-Warning "Obfuscation failed or produced no output. Using original source."
            Remove-Item $obfTmp -Recurse -Force -ErrorAction SilentlyContinue
        }
    } else {
        Write-Warning "PHP executable not found. Skipping obfuscation."
        Write-Host "  Tip: Add PHP to your PATH or install Laragon in C:\laragon"
    }
} else {
    Write-Warning "Yakpro-PO not found at $yakproPath. Skipping obfuscation."
}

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
    "$root\relay\.htaccess",
    "$root\relay\license-admin.php",
    "$root\relay\license-create.php",
    "$root\relay\validate-license.php",
    "$root\relay\version.php",
    "$root\relay\rollout-admin.php"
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
Write-Host "  deploy.zip       -> extract to public_html/ on your WikiHub server"
Write-Host "  deploy-relay.zip -> extract to public_html/ on oauth.wpfoss.com"
Write-Host ""
Write-Host "Relay deployment reminders:"
Write-Host "  - Upload .htpasswd manually to oauth.wpfoss.com (never included in ZIP)"
Write-Host "  - Create rollout.json INSIDE public_html/ (blocked from HTTP via .htaccess):"
Write-Host '      Contents: {"channels":{"default":"1.0.0","early_access":"1.0.0"},"early_access_keys":[]}'
Write-Host "  - version-cache.json is auto-created by version.php - no action needed"
Write-Host ""
Write-Host "WikiHub server reminders:"
Write-Host "  - Create .env on the server via install.php or manually"
Write-Host "  - Versioning: tag with 'git tag vX.X.X && git push --tags'"
Write-Host "    GitHub Actions will build and publish to wikihub-releases automatically"
Write-Host "  - Manage rollout channels at: https://oauth.wpfoss.com/rollout-admin.php"
Write-Host ""
