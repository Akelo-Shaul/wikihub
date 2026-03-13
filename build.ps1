# WikiHub Build Script
# Produces:
#   deploy.zip        — Self-hosted app: React frontend + PHP API backend
#                       Extract directly into public_html/ on your WikiHub server
#   deploy-saas.zip   — SaaS app: React frontend + PHP API backend
#                       Extract into public_html/app.yourdomain.ke/ on Hostinger
#                       Then visit /api/public/saas-setup.php to complete first-run setup
#   deploy-relay.zip  — Relay server files only (oauth.wpfoss.com)
#                       Extract into public_html/ on oauth.wpfoss.com
#   deploy-wikihub.zip — WikiHub purchase pages (wpfoss.ke/wikihub/)
#                       Extract into public_html/wikihub/ on wpfoss.ke
#
# Requirements:
#   - Node.js + npm  (for React builds)
#   - php-server/vendor/ must exist in BOTH Application/ and Application/Application SAAS/
#     (run: composer install --no-dev in each php-server/ directory first)
#
# Usage:
#   .\build.ps1

$root        = $PSScriptRoot
$saasRoot    = Join-Path $root "Application SAAS"
$deployOut   = Join-Path $root "deploy.zip"
$saasOut     = Join-Path $root "deploy-saas.zip"
$relayOut    = Join-Path $root "deploy-relay.zip"
$wikihubOut  = Join-Path $root "deploy-wikihub.zip"
$tmpDir      = Join-Path $root "_build_tmp"
$saasTmpDir  = Join-Path $root "_build_saas_tmp"

# ── Clean previous builds ─────────────────────────────────────────────────────
Remove-Item $deployOut  -ErrorAction SilentlyContinue
Remove-Item $saasOut    -ErrorAction SilentlyContinue
Remove-Item $relayOut   -ErrorAction SilentlyContinue
Remove-Item $wikihubOut -ErrorAction SilentlyContinue
Remove-Item $tmpDir     -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item $saasTmpDir -Recurse -Force -ErrorAction SilentlyContinue
New-Item    $tmpDir     -ItemType Directory | Out-Null
New-Item    $saasTmpDir -ItemType Directory | Out-Null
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

# ── Step 5: Build and zip SaaS app ───────────────────────────────────────────
Write-Host ""
Write-Host "Building SaaS app (Application SAAS/)..."

$saasBuildSkip = $false

if (-not (Test-Path $saasRoot)) {
    Write-Warning "SaaS directory not found at: $saasRoot"
    Write-Warning "Skipping deploy-saas.zip"
    $saasBuildSkip = $true
}

if ((-not $saasBuildSkip) -and (-not (Test-Path "$saasRoot\php-server\vendor"))) {
    Write-Warning "SaaS vendor/ not found. Run composer install --no-dev in $saasRoot\php-server first."
    Write-Warning "Skipping deploy-saas.zip"
    $saasBuildSkip = $true
}

if (-not $saasBuildSkip) {

    # 5a: Build SaaS React app
    # Force production env vars so .env.local cannot override .env.production
    Write-Host "  Building SaaS React app..."
    Push-Location "$saasRoot\document-management"
    $env:REACT_APP_API_URL              = "https://fundibora.ke/api/index.php?_url="
    $env:REACT_APP_GOOGLE_CLIENT_ID     = "579306323990-q3s5klr7tqenr4r9s1k4mu7b6j5amot2.apps.googleusercontent.com"
    npm run build 2>&1 | Tee-Object -Variable saasBuildLog | Out-Null
    $saasBuildOk = ($LASTEXITCODE -eq 0)
    Remove-Item Env:REACT_APP_API_URL           -ErrorAction SilentlyContinue
    Remove-Item Env:REACT_APP_GOOGLE_CLIENT_ID  -ErrorAction SilentlyContinue
    Pop-Location

    if (-not $saasBuildOk) {
        Write-Host $saasBuildLog
        Write-Warning "SaaS React build failed. Skipping deploy-saas.zip"
        $saasBuildSkip = $true
    }
}

if (-not $saasBuildSkip) {

    Write-Host "  SaaS React build complete"

    # 5b: Stage React build to saas tmp root
    Copy-Item "$saasRoot\document-management\build\*" $saasTmpDir -Recurse -Force

    # 5c: Stage PHP backend to saas tmp/api/
    $saasApiTmp = Join-Path $saasTmpDir "api"
    New-Item $saasApiTmp -ItemType Directory | Out-Null

    Copy-Item "$saasRoot\php-server\public\*"      $saasApiTmp                          -Recurse -Force
    Copy-Item "$saasRoot\php-server\src"           (Join-Path $saasApiTmp "src")         -Recurse -Force
    Copy-Item "$saasRoot\php-server\vendor"        (Join-Path $saasApiTmp "vendor")      -Recurse -Force
    Copy-Item "$saasRoot\php-server\composer.json" $saasApiTmp                          -Force
    Copy-Item "$saasRoot\php-server\composer.lock" $saasApiTmp                          -Force

    if (Test-Path "$saasRoot\php-server\database") {
        Copy-Item "$saasRoot\php-server\database" (Join-Path $saasTmpDir "database") -Recurse -Force
    }

    # Safety: never include .env in the ZIP
    Get-ChildItem $saasApiTmp -Recurse -Filter ".env*" | Remove-Item -Force -ErrorAction SilentlyContinue

    Write-Host "  SaaS PHP backend staged"

    # 5d: Zip (same New-ZipFromDirectory used by deploy.zip - forward-slash paths, full folder tree)
    New-ZipFromDirectory -SourceDir $saasTmpDir -ZipPath $saasOut
    $saasMB = [math]::Round((Get-Item $saasOut).Length / 1MB, 1)
    Write-Host "  deploy-saas.zip created (${saasMB} MB)"
}

# ── Step 7: Compress deploy-relay.zip ────────────────────────────────────────
$relayFiles = @(
    "$root\relay\relay.php",
    "$root\relay\register.php",
    "$root\relay\admin.php",
    "$root\relay\admin-login.php",
    "$root\relay\auth-check.php",
    "$root\relay\logout.php",
    "$root\relay\relay-setup.php",
    "$root\relay\.htaccess",
    "$root\relay\license-admin.php",
    "$root\relay\license-create.php",
    "$root\relay\validate-license.php",
    "$root\relay\audit-log.php",
    "$root\relay\admins.php",
    "$root\relay\version.php",
    "$root\relay\rollout-admin.php",
    "$root\relay\payments-config.php",
    "$root\relay\license-helpers.php",
    "$root\relay\stripe-webhook.php",
    "$root\relay\mpesa-stk.php",
    "$root\relay\mpesa-callback.php",
    "$root\relay\mpesa-status.php",
    "$root\relay\create-checkout-session.php",
    "$root\relay\resend-api.php",
    "$root\relay\buy.php",
    "$root\relay\purchase-success.php",
    "$root\relay\purchase-cancel.php",
    "$root\relay\resend.php",
    "$root\relay\saas-checkout.php",
    "$root\relay\saas-webhook.php",
    "$root\relay\saas-mpesa-stk.php",
    "$root\relay\saas-mpesa-status.php",
    "$root\relay\saas-admin.php"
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

# ── Step 8: Compress deploy-wikihub.zip ──────────────────────────────────────
$wikihubFiles = @(
    "$root\wikihub\index.php",
    "$root\wikihub\buy.php",
    "$root\wikihub\purchase-success.php",
    "$root\wikihub\purchase-cancel.php",
    "$root\wikihub\resend.php"
)
$missingWh = $wikihubFiles | Where-Object { -not (Test-Path $_) }
if ($missingWh) {
    Write-Warning "Missing wikihub files: $($missingWh -join ', ')"
    Write-Warning "deploy-wikihub.zip was not created."
} else {
    New-ZipFromFiles -Files $wikihubFiles -ZipPath $wikihubOut
    $whKB = [math]::Round((Get-Item $wikihubOut).Length / 1KB, 1)
    Write-Host "  deploy-wikihub.zip created (${whKB} KB)"
}

# ── Step 9: Cleanup ───────────────────────────────────────────────────────────
Remove-Item $tmpDir     -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item $saasTmpDir -Recurse -Force -ErrorAction SilentlyContinue

# ── Done ──────────────────────────────────────────────────────────────────────
Write-Host ""
Write-Host "Build complete!"
Write-Host ""
Write-Host "  deploy.zip         -> self-hosted app: extract to public_html/ on WikiHub server"
Write-Host "  deploy-saas.zip    -> SaaS app:        extract to public_html/app.yourdomain.ke/"
Write-Host "  deploy-relay.zip   -> relay server:    extract to public_html/ on oauth.wpfoss.com"
Write-Host "  deploy-wikihub.zip -> purchase pages:  extract to public_html/wikihub/ on wpfoss.ke"
Write-Host ""
Write-Host "SaaS (deploy-saas.zip) deployment reminders:"
Write-Host "  - On first deploy: visit https://app.yourdomain.ke/api/saas-setup.php"
Write-Host "    This creates all DB tables, writes .env, and self-deletes"
Write-Host "  - Both .htaccess files must be created manually (see DEPLOYMENT-GUIDE.md Step 3g)"
Write-Host "  - REACT_APP_API_URL in document-management/.env.production must match your subdomain"
Write-Host ""
Write-Host "Relay (oauth.wpfoss.com) deployment reminders:"
Write-Host "  - On first deploy: visit https://oauth.wpfoss.com/relay-setup.php to create DB tables + first admin"
Write-Host "  - relay-setup.php creates db-config.php on the server - never in ZIP"
Write-Host "  - Skip overwriting: rollout.json, purchases.json, payments-config.php (has live credentials) if they already exist"
Write-Host "  - Create rollout.json INSIDE public_html/ (blocked from HTTP via .htaccess):"
Write-Host '      Contents: {"channels":{"default":"1.0.0","early_access":"1.0.0"},"early_access_keys":[]}'
Write-Host "  - SaaS webhook: register oauth.wpfoss.com/saas-webhook.php in Stripe dashboard"
Write-Host "  - Update payments-config.php with live Stripe keys before going live"
Write-Host ""
Write-Host "WikiHub purchase pages (wpfoss.ke/wikihub/) deployment reminders:"
Write-Host "  - Extract deploy-wikihub.zip into public_html/wikihub/ on wpfoss.ke"
Write-Host "  - Ensure header.php and footer.php exist at the site root (DOCUMENT_ROOT)"
Write-Host ""
Write-Host "Self-hosted (deploy.zip) deployment reminders:"
Write-Host "  - Create .env on the server via install.php"
Write-Host "  - Versioning: tag with 'git tag vX.X.X && git push --tags'"
Write-Host "    GitHub Actions will build and publish to wikihub-releases automatically"
Write-Host ""
