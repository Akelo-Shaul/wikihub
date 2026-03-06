<?php
/**
 * WikiHub Version Check Relay
 * Hosted at: https://oauth.wpfoss.com/version.php
 *
 * Called by WikiHub installs every 12 hours to check for updates.
 * Reads rollout.json to determine which version each license key should see.
 * Caches the GitHub API response for 1 hour to avoid rate limits.
 *
 * GET /version.php?current=1.0.0&key=XXXX-XXXX-...
 * → { current, latest, hasUpdate, releaseNotes, publishedAt, assets: { php, react, migrations } }
 */

define('GITHUB_REPO',   'Akelo-Shaul/wikihub-releases');
define('ROLLOUT_FILE',  __DIR__ . '/rollout.json');
define('CACHE_FILE',    __DIR__ . '/version-cache.json');
define('CACHE_TTL',     3600); // 1 hour

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

$current = trim($_GET['current'] ?? '0.0.0');
$key     = trim($_GET['key']     ?? '');

// ── Load rollout config ────────────────────────────────────────────────────────
$rollout = ['channels' => ['default' => '1.0.0', 'early_access' => '1.0.0'], 'early_access_keys' => []];
if (file_exists(ROLLOUT_FILE)) {
    $rollout = json_decode(file_get_contents(ROLLOUT_FILE), true) ?? $rollout;
}

// Determine which channel this install is on
$isEarlyAccess = $key && in_array($key, $rollout['early_access_keys'] ?? [], true);
$advertise     = $isEarlyAccess
    ? ($rollout['channels']['early_access'] ?? $rollout['channels']['default'] ?? '1.0.0')
    : ($rollout['channels']['default'] ?? '1.0.0');

// ── Load or refresh GitHub release cache ──────────────────────────────────────
$cached = null;
if (file_exists(CACHE_FILE)) {
    $cacheData = json_decode(file_get_contents(CACHE_FILE), true) ?? [];
    if (isset($cacheData['fetched_at']) && (time() - $cacheData['fetched_at']) < CACHE_TTL) {
        $cached = $cacheData;
    }
}

if (!$cached) {
    $ch = curl_init('https://api.github.com/repos/' . GITHUB_REPO . '/releases/latest');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/vnd.github+json',
            'User-Agent: WikiHub-Relay/1.0',
        ],
        CURLOPT_TIMEOUT => 10,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200 && $res) {
        $release = json_decode($res, true) ?? [];

        // Parse asset download URLs
        $assets = [];
        foreach ($release['assets'] ?? [] as $asset) {
            $name = $asset['name'] ?? '';
            $url  = $asset['browser_download_url'] ?? '';
            if ($name === 'php-server.zip')  $assets['php']        = $url;
            if ($name === 'react-build.zip') $assets['react']      = $url;
            if ($name === 'migrations.sql')  $assets['migrations'] = $url;
        }

        $cached = [
            'fetched_at'   => time(),
            'tag'          => ltrim($release['tag_name'] ?? '1.0.0', 'v'),
            'release_notes'=> $release['body'] ?? '',
            'published_at' => substr($release['published_at'] ?? '', 0, 10),
            'assets'       => $assets,
        ];
        @file_put_contents(CACHE_FILE, json_encode($cached));
    }
}

// ── Build response ─────────────────────────────────────────────────────────────
// Use the advertised version from rollout, not necessarily the latest on GitHub.
// Only show update if rollout allows it AND GitHub has that version.
$githubLatest = $cached['tag'] ?? '1.0.0';

// The "latest" we tell this install is the minimum of: rollout advertised version
// and what GitHub actually has (can't advertise a version that doesn't exist yet)
$latest    = version_compare($advertise, $githubLatest, '<=') ? $advertise : $githubLatest;
$hasUpdate = version_compare($latest, $current, '>');

echo json_encode([
    'current'      => $current,
    'latest'       => $latest,
    'hasUpdate'    => $hasUpdate,
    'releaseNotes' => $cached['release_notes'] ?? '',
    'publishedAt'  => $cached['published_at']  ?? '',
    'assets'       => $cached['assets']        ?? [],
]);
