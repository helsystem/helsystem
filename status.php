<?php
declare(strict_types=1);

/**
 * nextcloud_status.php (IT-Pro / helsystem style)
 * - Fetches Nextcloud Serverinfo via NC-Token (token stays server-side)
 * - UI polls this page (ajax=1) for live-ish updates
 * - Small cache to reduce load
 */

// ----------------------------
// CONFIG
// ----------------------------
$NC_BASE_URL = 'https://tmc.helsystem.com';
$NC_SERVERINFO_ENDPOINT = '/ocs/v2.php/apps/serverinfo/api/v1/info?format=json';
$NC_TOKEN = 'e51cdf158bc61656666f52d653779e4db75a04918b0aefec76786a4d0b5efb7b'; // keep secret (server-side only)

$CACHE_SECONDS = 1;                    // near-live
$CACHE_FILE = __DIR__ . '/.cache_nextcloud_serverinfo.json';
$UI_REFRESH_SECONDS = 2;

// Fallback disk total if API does not provide detailed filesystem totals
$DISK_TOTAL_FALLBACK_GB = 96.44;

// "Health" thresholds
$THRESH = [
    'mem_warn'  => 85.0,
'swap_warn' => 50.0,
'disk_warn' => 85.0,
'load_warn' => 85.0, // load-per-core% proxy
];

// ----------------------------
// HELPERS
// ----------------------------
function http_json_with_token(string $url, string $token, int $timeout = 8): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Could not init cURL.');
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'NC-Token: ' . $token,
            'OCS-APIRequest: true',
        ],
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'helsystem-nextcloud-dashboard/2.0',
    ]);

    $body = curl_exec($ch);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('cURL error: ' . $err);
    }

    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($status < 200 || $status >= 300) {
        throw new RuntimeException("HTTP $status from Nextcloud serverinfo endpoint.");
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new RuntimeException('Invalid JSON received.');
    }
    return $data;
}

function read_cache(string $file, int $maxAgeSeconds): ?array
{
    if (!is_file($file)) return null;
    if ((time() - filemtime($file)) > $maxAgeSeconds) return null;
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') return null;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function write_cache(string $file, array $data): void
{
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_SLASHES));
    @chmod($tmp, 0600);
    @rename($tmp, $file);
}

function bytes_to_gb(float $bytes): float { return $bytes / 1024 / 1024 / 1024; }
function kb_to_gb(float $kb): float { return $kb / 1024 / 1024; }
function pct(float $num, float $den): float { return $den > 0 ? max(0.0, min(100.0, ($num / $den) * 100.0)) : 0.0; }
function fmt_num($v, int $dec = 2): string { return is_numeric($v) ? number_format((float)$v, $dec, ',', '.') : '-'; }
function fmt_int($v): string { return is_numeric($v) ? number_format((float)$v, 0, ',', '.') : '-'; }
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function pick_first(array $arr, array $paths) {
    foreach ($paths as $path) {
        $cur = $arr;
        $ok = true;
        foreach ($path as $k) {
            if (!is_array($cur) || !array_key_exists($k, $cur)) { $ok = false; break; }
            $cur = $cur[$k];
        }
        if ($ok) return $cur;
    }
    return null;
}

// ----------------------------
// LOAD DATA (cache first)
// ----------------------------
$apiUrl = rtrim($NC_BASE_URL, '/') . $NC_SERVERINFO_ENDPOINT;

$payload = read_cache($CACHE_FILE, $CACHE_SECONDS);
$fromCache = true;
$error = null;
$fetchMs = null;

if ($payload === null) {
    $fromCache = false;
    $t0 = microtime(true);
    try {
        $payload = http_json_with_token($apiUrl, $NC_TOKEN);
        $fetchMs = (int)round((microtime(true) - $t0) * 1000);
        write_cache($CACHE_FILE, $payload);
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $stale = read_cache($CACHE_FILE, 365 * 24 * 3600);
        if (is_array($stale)) {
            $payload = $stale;
            $fromCache = true;
        } else {
            $payload = null;
        }
    }
}

// ----------------------------
// EXTRACT METRICS
// ----------------------------
$nc = $payload['ocs']['data'] ?? [];
$sys = $nc['nextcloud']['system'] ?? [];
$storage = $nc['nextcloud']['storage'] ?? [];
$shares = $nc['nextcloud']['shares'] ?? [];
$server = $nc['server'] ?? [];
$db = $server['database'] ?? [];
$php = $server['php'] ?? [];
$opcache = $php['opcache'] ?? [];
$apcu = $php['apcu'] ?? [];
$fpm = $server['fpm'] ?? [];
$activeUsers = $nc['activeUsers'] ?? [];

$version = (string)($sys['version'] ?? '-');
$theme = (string)($sys['theme'] ?? '-');

$cpunum = (int)($sys['cpunum'] ?? 0);
$cpuload = $sys['cpuload'] ?? [0,0,0];
$load1  = isset($cpuload[0]) ? (float)$cpuload[0] : 0.0;
$load5  = isset($cpuload[1]) ? (float)$cpuload[1] : 0.0;
$load15 = isset($cpuload[2]) ? (float)$cpuload[2] : 0.0;
// "loadPct" as a proxy: load per core * 100 (not CPU%!)
$loadPerCore = $cpunum > 0 ? ($load5 / $cpunum) : $load5;
$loadPct = min(100.0, max(0.0, $loadPerCore * 100.0));

$memTotalGb = kb_to_gb((float)($sys['mem_total'] ?? 0));
$memFreeGb  = kb_to_gb((float)($sys['mem_free'] ?? 0));
$memUsedGb  = max(0.0, $memTotalGb - $memFreeGb);
$memUsedPct = pct($memUsedGb, $memTotalGb);

$swapTotalGb = kb_to_gb((float)($sys['swap_total'] ?? 0));
$swapFreeGb  = kb_to_gb((float)($sys['swap_free'] ?? 0));
$swapUsedGb  = max(0.0, $swapTotalGb - $swapFreeGb);
$swapUsedPct = pct($swapUsedGb, $swapTotalGb);

$freeGb_fromSys = bytes_to_gb((float)($sys['freespace'] ?? 0)); // free disk

$numUsers = (int)($storage['num_users'] ?? 0);
$numDisabledUsers = (int)($storage['num_disabled_users'] ?? 0);
$numFiles = (int)($storage['num_files'] ?? 0);

$shareTotal = (int)($shares['num_shares'] ?? 0);
$shareGroups = (int)($shares['num_shares_groups'] ?? 0);
$shareLinks  = (int)($shares['num_shares_link'] ?? 0);
$shareMail   = (int)($shares['num_shares_mail'] ?? 0);

$webserver = (string)($server['webserver'] ?? '-');
$phpVersion = (string)($php['version'] ?? '-');
$phpMemLimit = isset($php['memory_limit']) ? (int)$php['memory_limit'] : null;
$phpUploadMax = isset($php['upload_max_filesize']) ? (int)$php['upload_max_filesize'] : null;

$dbType = (string)($db['type'] ?? '-');
$dbVersion = (string)($db['version'] ?? '-');
$dbSizeGb = bytes_to_gb((float)($db['size'] ?? 0));

$active5m  = (int)($activeUsers['last5minutes'] ?? 0);
$active1h  = (int)($activeUsers['last1hour'] ?? 0);
$active24h = (int)($activeUsers['last24hours'] ?? 0);

$opHitRate = isset($opcache['opcache_hit_rate']) ? (float)$opcache['opcache_hit_rate'] : null;
$opUsedMem = isset($opcache['memory_usage']['used_memory']) ? bytes_to_gb((float)$opcache['memory_usage']['used_memory']) : null;
$opFreeMem = isset($opcache['memory_usage']['free_memory']) ? bytes_to_gb((float)$opcache['memory_usage']['free_memory']) : null;
$opNumScripts = isset($opcache['opcache_statistics']['num_cached_scripts']) ? (int)$opcache['opcache_statistics']['num_cached_scripts'] : null;

$apcuEntries = isset($apcu['cache']['num_entries']) ? (int)$apcu['cache']['num_entries'] : null;
$apcuSizeMb = isset($apcu['cache']['mem_size']) ? ((float)$apcu['cache']['mem_size'] / 1024 / 1024) : null;
$apcuHits = isset($apcu['cache']['num_hits']) ? (int)$apcu['cache']['num_hits'] : null;
$apcuMisses = isset($apcu['cache']['num_misses']) ? (int)$apcu['cache']['num_misses'] : null;

$fpmPool = (string)($fpm['pool'] ?? '-');
$fpmActive = isset($fpm['active-processes']) ? (int)$fpm['active-processes'] : null;
$fpmIdle = isset($fpm['idle-processes']) ? (int)$fpm['idle-processes'] : null;
$fpmTotal = isset($fpm['total-processes']) ? (int)$fpm['total-processes'] : null;
$fpmMaxActive = isset($fpm['max-active-processes']) ? (int)$fpm['max-active-processes'] : null;

// ----------------------------
// DISK (prefer detailed filesystem stats if present; fallback to freespace + configured total)
// ----------------------------
$diskLabel = 'sda2';
$diskMount = null;
$diskFsType = null;

$diskTotalGb = null;
$diskFreeGb  = null;
$diskUsedGb  = null;
$diskUsedPct = null;

// Try to locate a filesystem block (structure differs by version)
$fsBlock = pick_first($nc, [
    ['server', 'filesystem'],
    ['server', 'filesystems'],
    ['nextcloud', 'filesystem'],
    ['nextcloud', 'filesystems'],
]);

$fs = null;
if (is_array($fsBlock)) {
    if (array_is_list($fsBlock) && isset($fsBlock[0]) && is_array($fsBlock[0])) {
        $fs = $fsBlock[0];
    } else {
        foreach ($fsBlock as $k => $v) {
            if (is_array($v)) { $fs = $v; $diskLabel = (string)$k; break; }
        }
    }
}

if (is_array($fs)) {
    $diskLabel  = (string)($fs['device'] ?? $fs['name'] ?? $fs['label'] ?? $diskLabel);
    $diskMount  = $fs['mount'] ?? $fs['mountpoint'] ?? null;
    $diskFsType = $fs['fstype'] ?? $fs['filesystem'] ?? null;

    $sizeRaw = $fs['size'] ?? $fs['total'] ?? $fs['capacity'] ?? null;
    $freeRaw = $fs['free'] ?? $fs['available'] ?? $fs['avail'] ?? null;
    $usedRaw = $fs['used'] ?? null;

    $toGb = function($v) {
        if (!is_numeric($v)) return null;
        $v = (float)$v;
        return ($v > 5000) ? ($v / 1024 / 1024 / 1024) : $v;
    };

    $diskTotalGb = $toGb($sizeRaw);
    $diskFreeGb  = $toGb($freeRaw);
    $diskUsedGb  = $toGb($usedRaw);

    if ($diskTotalGb !== null && $diskFreeGb !== null && $diskUsedGb === null) {
        $diskUsedGb = max(0.0, $diskTotalGb - $diskFreeGb);
    }
    if ($diskTotalGb !== null && $diskUsedGb !== null) {
        $diskUsedPct = pct($diskUsedGb, $diskTotalGb);
    }
}

// Fallbacks
if ($diskFreeGb === null) {
    $diskFreeGb = $freeGb_fromSys;
}
if ($diskTotalGb === null) {
    $diskTotalGb = $DISK_TOTAL_FALLBACK_GB;
}
if ($diskUsedGb === null) {
    $diskUsedGb = max(0.0, $diskTotalGb - $diskFreeGb);
}
if ($diskUsedPct === null) {
    $diskUsedPct = pct($diskUsedGb, $diskTotalGb);
}

// ----------------------------
// HEALTH
// ----------------------------
$warnings = [];
if ($memUsedPct >= $THRESH['mem_warn'])  $warnings[] = 'RAM hoch';
if ($swapUsedPct >= $THRESH['swap_warn'] && $swapTotalGb > 0.1) $warnings[] = 'Swap hoch';
if ($diskUsedPct >= $THRESH['disk_warn']) $warnings[] = 'Disk fast voll';
if ($loadPct >= $THRESH['load_warn'] && $cpunum > 0) $warnings[] = 'Load hoch';

$health = 'OK';
$healthLevel = 'ok'; // ok|warn
if (count($warnings) > 0) { $health = 'WARN'; $healthLevel = 'warn'; }

$ageSec = is_file($CACHE_FILE) ? (time() - filemtime($CACHE_FILE)) : null;

// ----------------------------
// AJAX MODE
// ----------------------------
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => $payload !== null && $error === null,
        'error' => $error,
        'meta' => [
            'fromCache' => $fromCache,
            'cacheAgeSec' => $ageSec,
            'fetchMs' => $fetchMs,
            'ts' => time(),
        ],
        'metrics' => [
            'health' => $health,
            'healthLevel' => $healthLevel,
            'warnings' => $warnings,

            'version' => $version,
            'theme' => $theme,

            'cpunum' => $cpunum,
            'load1' => $load1,
            'load5' => $load5,
            'load15' => $load15,
            'loadPct' => $loadPct,

            'memTotalGb' => $memTotalGb,
            'memUsedGb' => $memUsedGb,
            'memFreeGb' => $memFreeGb,
            'memUsedPct' => $memUsedPct,

            'swapTotalGb' => $swapTotalGb,
            'swapUsedGb' => $swapUsedGb,
            'swapFreeGb' => $swapFreeGb,
            'swapUsedPct' => $swapUsedPct,

            'diskLabel' => $diskLabel,
            'diskMount' => $diskMount,
            'diskFsType' => $diskFsType,
            'diskTotalGb' => $diskTotalGb,
            'diskUsedGb'  => $diskUsedGb,
            'diskFreeGb'  => $diskFreeGb,
            'diskUsedPct' => $diskUsedPct,

            'numUsers' => $numUsers,
            'numDisabledUsers' => $numDisabledUsers,
            'numFiles' => $numFiles,

            'shareTotal' => $shareTotal,
            'shareGroups' => $shareGroups,
            'shareLinks' => $shareLinks,
            'shareMail' => $shareMail,

            'active5m' => $active5m,
            'active1h' => $active1h,
            'active24h' => $active24h,

            'webserver' => $webserver,
            'phpVersion' => $phpVersion,
            'phpMemLimit' => $phpMemLimit,
            'phpUploadMax' => $phpUploadMax,

            'dbType' => $dbType,
            'dbVersion' => $dbVersion,
            'dbSizeGb' => $dbSizeGb,

            'opHitRate' => $opHitRate,
            'opUsedMemGb' => $opUsedMem,
            'opFreeMemGb' => $opFreeMem,
            'opNumScripts' => $opNumScripts,

            'apcuEntries' => $apcuEntries,
            'apcuSizeMb' => $apcuSizeMb,
            'apcuHits' => $apcuHits,
            'apcuMisses' => $apcuMisses,

            'fpmPool' => $fpmPool,
            'fpmActive' => $fpmActive,
            'fpmIdle' => $fpmIdle,
            'fpmTotal' => $fpmTotal,
            'fpmMaxActive' => $fpmMaxActive,
        ],
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>helsystem – Nextcloud Status (IT-Pro)</title>
<style>
:root{
    --bg:#0b0f16; --card:#0f1623; --text:#e7eefc; --muted:#9fb0cc;
    --line:rgba(255,255,255,.08); --shadow:0 10px 30px rgba(0,0,0,.45);
    --radius:18px; --accent:#49b6ff; --accent2:#7c5cff;
    --ok:#2ee59d; --warn:#ffb020;
}
*{box-sizing:border-box}
body{
    margin:0;
    font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, Cantarell, Arial;
    background: radial-gradient(1200px 600px at 20% -10%, rgba(124,92,255,.25), transparent 50%),
    radial-gradient(900px 500px at 90% 0%, rgba(73,182,255,.22), transparent 45%),
    var(--bg);
    color:var(--text);
    min-height:100vh;
}
.wrap{max-width:1180px;margin:0 auto;padding:28px 18px 44px;}
.topbar{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:18px;}
.title h1{font-size:20px;margin:0;font-weight:900;letter-spacing:.2px;}
.subtitle{color:var(--muted);font-size:13px;margin-top:6px;line-height:1.35;}
.chips{display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:flex-end;}
.chip{
    border:1px solid var(--line);
    background:rgba(255,255,255,.04);
    border-radius:999px;
    padding:8px 12px;
    font-size:12px;
    color:var(--muted);
    box-shadow:var(--shadow);
    display:flex;gap:8px;align-items:center;
}
.dot{width:10px;height:10px;border-radius:999px;background:rgba(255,255,255,.25);}
.dot.ok{background:var(--ok)}
.dot.warn{background:var(--warn)}
.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:14px;margin-top:14px;}
.card{
    grid-column:span 4;
    background:linear-gradient(180deg,rgba(255,255,255,.05),rgba(255,255,255,.02));
    border:1px solid var(--line);
    border-radius:var(--radius);
    padding:16px;
    box-shadow:var(--shadow);
    position:relative;
    overflow:hidden;
}
.wide{grid-column:span 8;}
.full{grid-column:span 12;}
.card h2{margin:0 0 10px 0;font-size:13px;color:var(--muted);font-weight:800;letter-spacing:.2px;}
.kpi{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;}
.value{font-size:18px;font-weight:900;}
.unit{font-size:12px;color:var(--muted);}
.row{display:flex;justify-content:space-between;gap:10px;margin-top:10px;color:var(--muted);font-size:12px;flex-wrap:wrap;}
.bar{margin-top:12px;height:10px;border-radius:999px;background:rgba(255,255,255,.06);border:1px solid var(--line);overflow:hidden;}
.bar > i{display:block;height:100%;width:0%;background:linear-gradient(90deg,var(--accent),var(--accent2));border-radius:999px;}
.note{color:var(--muted);font-size:12px;margin-top:10px;line-height:1.45;}
.error{border:1px solid rgba(255,80,80,.35);background:rgba(255,80,80,.08);color:#ffd5d5;padding:12px 14px;border-radius:14px;margin-bottom:14px;}
.mini{
    display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-top:10px;
}
.pill{
    border:1px solid var(--line);
    background:rgba(255,255,255,.03);
    border-radius:14px;
    padding:10px 12px;
}
.pill .t{font-size:11px;color:var(--muted);font-weight:800;letter-spacing:.15px}
.pill .v{margin-top:6px;font-size:14px;font-weight:900}
@media (max-width: 1000px){ .card,.wide{grid-column:span 12;} .mini{grid-template-columns:repeat(2,1fr);} }
</style>
<link rel="stylesheet" href="/status-preview2.css?v=1">
</head>
<body class="status-preview2">
<div class="wrap">
<div class="topbar">
<div class="title">
<h1>Nextcloud Status <span style="opacity:.6;font-weight:800;">IT-Pro</span></h1>
<div class="subtitle">
helsystem Kundenbereich • <?=h(parse_url($NC_BASE_URL, PHP_URL_HOST) ?: $NC_BASE_URL)?>
<br>Live-Refresh: <?=h((string)$UI_REFRESH_SECONDS)?>s • Cache: <?=h((string)$CACHE_SECONDS)?>s
</div>
</div>

<div class="chips">
<div class="chip" id="chipHealth">
<span class="dot <?= $healthLevel === 'warn' ? 'warn' : 'ok' ?>" id="dotHealth"></span>
<span>Status: <b id="healthText"><?=h($health)?></b></span>
</div>
<div class="chip"><span>Aktiv (5m): <b id="chipActive5m"><?=h((string)$active5m)?></b></span></div>
<div class="chip"><span>Files: <b id="chipFiles"><?=h(fmt_int($numFiles))?></b></span></div>
<div class="chip"><span>Disk: <b id="chipDisk"><?=h(fmt_num($diskUsedPct,1))?>%</b></span></div>
<div class="chip" id="chipVer">Nextcloud <b><?=h($version)?></b></div>
<div class="chip" id="chipCache">Quelle: <?=h($fromCache ? 'Cache' : 'Live')?><?= $ageSec !== null ? ' • ' . h((string)$ageSec) . 's' : '' ?></div>
<div class="chip" id="chipTs">–</div>
</div>
</div>

<?php if ($error !== null): ?>
<div class="error"><b>Hinweis:</b> Live-Abruf fehlgeschlagen (<?=h($error)?>). Falls vorhanden, wird ein Cache angezeigt.</div>
<?php endif; ?>

<div class="grid">

<div class="card wide">
<h2>Überblick</h2>
<div class="mini">
<div class="pill">
<div class="t">Nextcloud</div>
<div class="v"><span id="ncVer"><?=h($version)?></span></div>
</div>
<div class="pill">
<div class="t">Web / PHP</div>
<div class="v"><span id="webPhp"><?=h($phpVersion)?></span></div>
<div class="note" style="margin:6px 0 0 0; font-size:11px;"><?=h($webserver)?></div>
</div>
<div class="pill">
<div class="t">DB</div>
<div class="v"><span id="dbMain"><?=h($dbType)?></span></div>
<div class="note" style="margin:6px 0 0 0; font-size:11px;">Size: <b id="dbSize"><?=h(fmt_num($dbSizeGb,2))?></b> GB</div>
</div>
<div class="pill">
<div class="t">User</div>
<div class="v"><span id="usersMain"><?=h((string)$numUsers)?></span></div>
<div class="note" style="margin:6px 0 0 0; font-size:11px;">Disabled: <b id="usersDisabled"><?=h((string)$numDisabledUsers)?></b></div>
</div>
</div>
<div class="note" id="healthNote">
<?= $healthLevel === 'warn'
? 'Auffälligkeiten: <b>' . h(implode(' • ', $warnings)) . '</b>'
: 'Keine Auffälligkeiten erkannt.' ?>
</div>
</div>

<div class="card">
<h2>CPU Load</h2>
<div class="kpi">
<div class="value" id="cpuCores"><?=h((string)$cpunum)?></div><div class="unit">vCPU</div>
</div>
<div class="row">
<div>1m: <b id="load1"><?=h(fmt_num($load1,2))?></b></div>
<div>5m: <b id="load5"><?=h(fmt_num($load5,2))?></b></div>
<div>15m: <b id="load15"><?=h(fmt_num($load15,2))?></b></div>
</div>
<div class="bar"><i id="barLoad" style="width: <?=h((string)$loadPct)?>%"></i></div>
<div class="note">Load/Core (5m): <b id="loadPerCore"><?=h(fmt_num($loadPerCore,2))?></b></div>
</div>

<div class="card">
<h2>RAM</h2>
<div class="kpi">
<div class="value" id="memUsed"><?=h(fmt_num($memUsedGb,2))?></div><div class="unit">GB genutzt</div>
</div>
<div class="row">
<div>Total: <b id="memTotal"><?=h(fmt_num($memTotalGb,2))?></b> GB</div>
<div>Frei: <b id="memFree"><?=h(fmt_num($memFreeGb,2))?></b> GB</div>
</div>
<div class="bar"><i id="barMem" style="width: <?=h((string)$memUsedPct)?>%"></i></div>
<div class="note">PHP memory_limit: <b id="phpMemLimit"><?= $phpMemLimit ? h(fmt_num($phpMemLimit / 1024 / 1024, 0)) . ' MB' : '-' ?></b></div>
</div>

<div class="card">
<h2>Swap</h2>
<div class="kpi">
<div class="value" id="swapUsed"><?=h(fmt_num($swapUsedGb,2))?></div><div class="unit">GB genutzt</div>
</div>
<div class="row">
<div>Total: <b id="swapTotal"><?=h(fmt_num($swapTotalGb,2))?></b> GB</div>
<div>Frei: <b id="swapFree"><?=h(fmt_num($swapFreeGb,2))?></b> GB</div>
</div>
<div class="bar"><i id="barSwap" style="width: <?=h((string)$swapUsedPct)?>%"></i></div>
</div>

<div class="card wide">
<h2>Disk / Speicher</h2>

<div class="row">
<div>
<span id="diskLabel"><?=h($diskLabel)?></span>
<?php if ($diskFsType): ?> • <?=h((string)$diskFsType)?><?php endif; ?>
<?php if ($diskMount): ?> • Mount: <?=h((string)$diskMount)?><?php endif; ?>
</div>
<div>Auslastung: <b id="diskPct"><?=h(fmt_num($diskUsedPct,2))?></b>%</div>
</div>

<div class="row" style="margin-top:8px;">
<div>Belegt: <b id="diskUsed"><?=h(fmt_num($diskUsedGb,2))?></b> GB</div>
<div>Frei: <b id="diskFree"><?=h(fmt_num($diskFreeGb,2))?></b> GB</div>
<div>Gesamt: <b id="diskTotal"><?=h(fmt_num($diskTotalGb,2))?></b> GB</div>
</div>

<div class="bar"><i id="barDisk" style="width: <?=h((string)$diskUsedPct)?>%"></i></div>

<div class="row" style="margin-top:12px;">
<div>Dateien: <b id="numFiles"><?=h(fmt_int($numFiles))?></b></div>
<div>User: <b id="numUsers"><?=h((string)$numUsers)?></b> • Aktiv (5m): <b id="active5m"><?=h((string)$active5m)?></b></div>
</div>
</div>

<div class="card wide">
<h2>Aktivität & Freigaben</h2>
<div class="mini">
<div class="pill">
<div class="t">Aktiv (5 Min)</div>
<div class="v" id="a5"><?=h((string)$active5m)?></div>
</div>
<div class="pill">
<div class="t">Aktiv (1 Std)</div>
<div class="v" id="a1"><?=h((string)$active1h)?></div>
</div>
<div class="pill">
<div class="t">Aktiv (24 Std)</div>
<div class="v" id="a24"><?=h((string)$active24h)?></div>
</div>
<div class="pill">
<div class="t">Freigaben</div>
<div class="v"><span id="sAll"><?=h((string)$shareTotal)?></span></div>
<div class="note" style="margin:6px 0 0 0; font-size:11px;">
Gruppen: <b id="sGrp"><?=h((string)$shareGroups)?></b> • Links: <b id="sLnk"><?=h((string)$shareLinks)?></b> • Mail: <b id="sMail"><?=h((string)$shareMail)?></b>
</div>
</div>
</div>
<div class="note">Upload max: <b id="phpUpMax"><?= $phpUploadMax ? h(fmt_num($phpUploadMax / 1024 / 1024, 0)) . ' MB' : '-' ?></b></div>
</div>

<div class="card">
<h2>PHP-FPM</h2>
<div class="kpi">
<div class="value" id="fpmPool"><?=h($fpmPool)?></div><div class="unit">Pool</div>
</div>
<div class="row">
<div>Aktiv: <b id="fpmActive"><?= $fpmActive !== null ? h((string)$fpmActive) : '-' ?></b></div>
<div>Idle: <b id="fpmIdle"><?= $fpmIdle !== null ? h((string)$fpmIdle) : '-' ?></b></div>
<div>Total: <b id="fpmTotal"><?= $fpmTotal !== null ? h((string)$fpmTotal) : '-' ?></b></div>
</div>
<div class="note">Max Active (seen): <b id="fpmMax"><?= $fpmMaxActive !== null ? h((string)$fpmMaxActive) : '-' ?></b></div>
</div>

<div class="card">
<h2>OPcache</h2>
<div class="kpi">
<div class="value" id="opHit"><?= $opHitRate !== null ? h(fmt_num($opHitRate,2)) : '-' ?></div><div class="unit">% Hit-Rate</div>
</div>
<div class="row">
<div>Used: <b id="opUsed"><?= $opUsedMem !== null ? h(fmt_num($opUsedMem,2)) : '-' ?></b> GB</div>
<div>Free: <b id="opFree"><?= $opFreeMem !== null ? h(fmt_num($opFreeMem,2)) : '-' ?></b> GB</div>
</div>
<div class="note">Cached scripts: <b id="opScripts"><?= $opNumScripts !== null ? h((string)$opNumScripts) : '-' ?></b></div>
</div>

<div class="card">
<h2>APCu</h2>
<div class="kpi">
<div class="value" id="apEntries"><?= $apcuEntries !== null ? h((string)$apcuEntries) : '-' ?></div><div class="unit">Entries</div>
</div>
<div class="row">
<div>Size: <b id="apSize"><?= $apcuSizeMb !== null ? h(fmt_num($apcuSizeMb,1)) : '-' ?></b> MB</div>
<div>Hits/Miss: <b id="apHM"><?= ($apcuHits !== null && $apcuMisses !== null) ? h(fmt_int($apcuHits)) . '/' . h(fmt_int($apcuMisses)) : '-' ?></b></div>
</div>
</div>

<div class="card full">
<h2>Live-Status</h2>
<div class="note" id="liveNote">–</div>
</div>

</div>
</div>

<script>
(() => {
    const refreshSec = <?= (int)$UI_REFRESH_SECONDS ?>;
    const url = new URL(window.location.href);
    url.searchParams.set('ajax', '1');

    function setText(id, val) {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    }
    function setBar(id, pct) {
        const el = document.getElementById(id);
        if (el) el.style.width = Math.max(0, Math.min(100, pct)) + '%';
    }
    function setDot(level){
        const dot = document.getElementById('dotHealth');
        if (!dot) return;
        dot.classList.remove('ok','warn');
        dot.classList.add(level === 'warn' ? 'warn' : 'ok');
    }

    async function tick() {
        try {
            const res = await fetch(url.toString(), {cache: 'no-store'});
            const j = await res.json();
            if (!j || !j.metrics) return;

            const m = j.metrics;
            const meta = j.meta || {};
            const dt = new Date((meta.ts || Date.now()/1000) * 1000);

            // top chips
            setText('chipTs', dt.toLocaleTimeString());
            setText('chipCache', 'Quelle: ' + (meta.fromCache ? 'Cache' : 'Live') + (meta.cacheAgeSec != null ? (' • ' + meta.cacheAgeSec + 's') : ''));
            setText('chipActive5m', m.active5m);
            setText('chipFiles', String(m.numFiles).replace(/\B(?=(\d{3})+(?!\d))/g, '.'));
            setText('chipDisk', Number(m.diskUsedPct).toFixed(1).replace('.', ',') + '%');

            // health
            setText('healthText', m.health);
            setDot(m.healthLevel);
            const warn = (m.warnings && m.warnings.length) ? ('Auffälligkeiten: ' + m.warnings.join(' • ')) : 'Keine Auffälligkeiten erkannt.';
setText('healthNote', warn);

// overview
setText('ncVer', m.version);
setText('webPhp', m.phpVersion);
setText('dbMain', m.dbType);
setText('dbSize', Number(m.dbSizeGb).toFixed(2).replace('.', ','));
setText('usersMain', m.numUsers);
setText('usersDisabled', m.numDisabledUsers);

// CPU
setText('cpuCores', m.cpunum);
setText('load1', Number(m.load1).toFixed(2).replace('.', ','));
setText('load5', Number(m.load5).toFixed(2).replace('.', ','));
setText('load15', Number(m.load15).toFixed(2).replace('.', ','));
setText('loadPerCore', (m.cpunum > 0 ? (Number(m.load5) / Number(m.cpunum)) : Number(m.load5)).toFixed(2).replace('.', ','));
setBar('barLoad', m.loadPct);

// RAM
setText('memUsed', Number(m.memUsedGb).toFixed(2).replace('.', ','));
setText('memTotal', Number(m.memTotalGb).toFixed(2).replace('.', ','));
setText('memFree', Number(m.memFreeGb).toFixed(2).replace('.', ','));
setBar('barMem', m.memUsedPct);
if (m.phpMemLimit) setText('phpMemLimit', Math.round(m.phpMemLimit / 1024 / 1024) + ' MB');

// Swap
setText('swapUsed', Number(m.swapUsedGb).toFixed(2).replace('.', ','));
setText('swapTotal', Number(m.swapTotalGb).toFixed(2).replace('.', ','));
setText('swapFree', Number(m.swapFreeGb).toFixed(2).replace('.', ','));
setBar('barSwap', m.swapUsedPct);

// Disk
setText('diskLabel', m.diskLabel || 'Disk');
setText('diskPct', Number(m.diskUsedPct).toFixed(2).replace('.', ','));
setText('diskUsed', Number(m.diskUsedGb).toFixed(2).replace('.', ','));
setText('diskFree', Number(m.diskFreeGb).toFixed(2).replace('.', ','));
setText('diskTotal', Number(m.diskTotalGb).toFixed(2).replace('.', ','));
setBar('barDisk', m.diskUsedPct);

// storage stats
setText('numFiles', String(m.numFiles).replace(/\B(?=(\d{3})+(?!\d))/g, '.'));
setText('numUsers', m.numUsers);
setText('active5m', m.active5m);

// activity/shares
setText('a5', m.active5m);
setText('a1', m.active1h);
setText('a24', m.active24h);
setText('sAll', m.shareTotal);
setText('sGrp', m.shareGroups);
setText('sLnk', m.shareLinks);
setText('sMail', m.shareMail);
if (m.phpUploadMax) setText('phpUpMax', Math.round(m.phpUploadMax / 1024 / 1024) + ' MB');

// FPM
setText('fpmPool', m.fpmPool || '-');
if (m.fpmActive != null) setText('fpmActive', m.fpmActive);
if (m.fpmIdle != null) setText('fpmIdle', m.fpmIdle);
if (m.fpmTotal != null) setText('fpmTotal', m.fpmTotal);
if (m.fpmMaxActive != null) setText('fpmMax', m.fpmMaxActive);

// OPcache
if (m.opHitRate != null) setText('opHit', Number(m.opHitRate).toFixed(2).replace('.', ','));
if (m.opUsedMemGb != null) setText('opUsed', Number(m.opUsedMemGb).toFixed(2).replace('.', ','));
if (m.opFreeMemGb != null) setText('opFree', Number(m.opFreeMemGb).toFixed(2).replace('.', ','));
if (m.opNumScripts != null) setText('opScripts', m.opNumScripts);

// APCu
if (m.apcuEntries != null) setText('apEntries', m.apcuEntries);
if (m.apcuSizeMb != null) setText('apSize', Number(m.apcuSizeMb).toFixed(1).replace('.', ','));
if (m.apcuHits != null && m.apcuMisses != null) setText('apHM', String(m.apcuHits).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + '/' + String(m.apcuMisses).replace(/\B(?=(\d{3})+(?!\d))/g, '.'));

// footer
const fetchInfo = meta.fetchMs ? ('Fetch: ' + meta.fetchMs + 'ms') : '';
setText('liveNote', 'Aktualisiert: ' + dt.toLocaleTimeString() + (fetchInfo ? (' • ' + fetchInfo) : '') + (meta.fromCache ? ' • Cache' : ' • Live'));
setText('chipVer', 'Nextcloud ' + m.version);
        } catch (e) {
            setText('liveNote', 'Live-Update fehlgeschlagen: ' + (e?.message || e));
        }
    }

    tick();
    setInterval(tick, refreshSec * 1000);
})();
</script>
</body>
</html>
