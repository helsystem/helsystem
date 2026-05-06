<?php
session_start();

if (empty($_SESSION['kunde_id'])) {
    header('Location: /ts/cloud.php');
    exit;
}

require_once __DIR__ . '/../ts/inc/db.php';
require_once __DIR__ . '/../ts/admin/inc/portal_layout.php';

ini_set('display_errors', 0);
header('Content-Type: text/html; charset=utf-8');

if (!empty($_POST['token'])) {
    $token = trim($_POST['token']);
} elseif (!empty($_SESSION['cloud_server_api'])) {
    $token = trim((string) $_SESSION['cloud_server_api']);
} else {
    die('Kein API-Token übergeben.');
}

$base = 'https://api.hetzner.cloud/v1';

$endpoints = [
    'servers'   => '/servers',
    'volumes'   => '/volumes',
    'networks'  => '/networks',
    'firewalls' => '/firewalls',
    'snapshots' => '/images?type=snapshot',
];

function hc_request(string $url, string $token): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$token}",
        'Accept: application/json',
    ]);
    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http !== 200) {
        return ['error' => "HTTP {$http}", 'body' => $resp];
    }

    $decoded = json_decode($resp, true);
    return is_array($decoded) ? $decoded : [];
}

$data = [];
foreach ($endpoints as $key => $endpoint) {
    $data[$key] = hc_request($base . $endpoint, $token);
}

$location_map = [
    'fsn1' => 'Falkenstein',
    'nbg1' => 'Nürnberg',
    'hel1' => 'Helsinki',
    'ash'  => 'Ashburn (USA)',
    'hil'  => 'Hillsboro (USA)',
];

$network_gateways = [];
foreach ($data['networks']['networks'] ?? [] as $network) {
    foreach ($network['subnets'] ?? [] as $subnet) {
        if (!empty($subnet['gateway'])) {
            $network_gateways[$network['id']] = $subnet['gateway'];
        }
    }
}

$server_map = [];
foreach ($data['servers']['servers'] ?? [] as $server) {
    $server_map[$server['id']] = $server['name'];
}

$servers   = is_array($data['servers']['servers'] ?? null) ? $data['servers']['servers'] : [];
$snapshots = is_array($data['snapshots']['images'] ?? null) ? $data['snapshots']['images'] : [];
$volumes   = is_array($data['volumes']['volumes'] ?? null) ? $data['volumes']['volumes'] : [];
$firewalls = is_array($data['firewalls']['firewalls'] ?? null) ? $data['firewalls']['firewalls'] : [];
$networks  = is_array($data['networks']['networks'] ?? null) ? $data['networks']['networks'] : [];

$serverCount   = count($servers);
$runningCount  = 0;
$snapshotCount = count($snapshots);
$volumeCount   = count($volumes);
$firewallCount = count($firewalls);
$networkCount  = count($networks);
$subnetCount   = 0;
$routeCount    = 0;

foreach ($servers as $server) {
    if (($server['status'] ?? '') === 'running') {
        $runningCount++;
    }
}

foreach ($networks as $network) {
    $subnetCount += count($network['subnets'] ?? []);
    $routeCount  += count($network['routes'] ?? []);
}

$resourceLabels = [
    'servers'   => 'Server',
    'snapshots' => 'Snapshots',
    'volumes'   => 'Volumes',
    'firewalls' => 'Firewalls',
    'networks'  => 'Netzwerke',
];

$resourceErrors = [];
foreach ($resourceLabels as $key => $label) {
    $errorMessage = $data[$key]['error'] ?? '';
    if (is_string($errorMessage) && $errorMessage !== '') {
        $resourceErrors[] = $label . ' konnten nicht geladen werden (' . $errorMessage . ')';
    }
}

function format_number(int $value): string
{
    return number_format($value, 0, ',', '.');
}

// Styles defined in ts/admin/css/cloud-dashboard.css

admin_portal_layout_start(
    'helsystem Cloud-Server',
    'helsystem Cloud',
    'Cloud-Portal',
    [
        ['href' => '/ts/dashboard.php', 'label' => 'Ticket-System', 'icon' => 'dashboard'],
        ['href' => '/ts/logout.php', 'label' => 'Abmelden', 'icon' => 'arrow-left', 'class' => 'logout'],
    ],
    '',
    'cloud-dashboard',
    'cloud',
    'helsystem IT Support \u00b7 Cloud-Portal.',
    ['/ts/admin/css/cloud-dashboard.css']
);
?>
        <section class="panel">
            <div class="panel-header">
                <h1 class="with-icon"><?= icon_svg('cloud', 'icon heading-icon') ?><span>Cloud-Server Übersicht</span></h1>
            </div>

            <?php foreach ($resourceErrors as $error): ?>
                <div class="admin-alert admin-alert--error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endforeach; ?>

            <div class="summary-grid">
                <div class="summary-card">
                    <span class="label">Server</span>
                    <span class="value"><?= format_number($serverCount) ?></span>
                    <span class="trend">davon aktiv: <?= format_number($runningCount) ?></span>
                </div>
                <div class="summary-card">
                    <span class="label">Snapshots</span>
                    <span class="value"><?= format_number($snapshotCount) ?></span>
                    <span class="trend">Gesicherte Abbilder</span>
                </div>
                <div class="summary-card">
                    <span class="label">Volumes</span>
                    <span class="value"><?= format_number($volumeCount) ?></span>
                    <span class="trend">Datenlaufwerke</span>
                </div>
                <div class="summary-card">
                    <span class="label">Firewalls</span>
                    <span class="value"><?= format_number($firewallCount) ?></span>
                    <span class="trend">Regelsätze aktiv</span>
                </div>
                <div class="summary-card">
                    <span class="label">Netzwerke</span>
                    <span class="value"><?= format_number($networkCount) ?></span>
                    <span class="trend">Subnets: <?= format_number($subnetCount) ?> · Routen: <?= format_number($routeCount) ?></span>
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('activity', 'icon heading-icon') ?><span>Server</span></h2>
                <p>Compute-Instanzen mit Status, Ressourcen und Netzwerkanbindung.</p>
            </div>

            <?php if (!empty($data['servers']['error'] ?? '')): ?>
                <div class="admin-alert admin-alert--error">Die Serverliste konnte nicht geladen werden (<?= htmlspecialchars($data['servers']['error'], ENT_QUOTES, 'UTF-8') ?>).</div>
            <?php elseif (!$servers): ?>
                <p class="empty-state">Keine Server vorhanden.</p>
            <?php else: ?>
                <div class="portal-table-wrapper">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Standort</th>
                                <th>Öffentliche IPs</th>
                                <th>Private IP</th>
                                <th>Gateway</th>
                                <th>CPU</th>
                                <th>RAM (GB)</th>
                                <th>Disk (GB)</th>
                                <th>Backups</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($servers as $server): ?>
                            <?php
                                $type = $server['server_type'] ?? [];
                                $cpu = trim(($type['cores'] ?? '-') . 'x ' . ($type['cpu_type'] ?? ''));
                                $ram = $type['memory'] ?? '-';
                                $disk = $server['primary_disk_size'] ?? ($type['disk'] ?? '-');

                                $location_code = $server['datacenter']['location']['name'] ?? ($server['datacenter']['location'] ?? '-');
                                $datacenter_code = $server['datacenter']['name'] ?? '-';
                                $standort = $location_map[$location_code] ?? ($location_map[substr((string) $datacenter_code, 0, 3)] ?? ucfirst((string) $location_code));

                                $private_ip = '-';
                                $gateway = '-';
                                if (!empty($server['private_net'][0])) {
                                    $private_ip = $server['private_net'][0]['ip'] ?? '-';
                                    $networkId = $server['private_net'][0]['network'] ?? null;
                                    if ($networkId && isset($network_gateways[$networkId])) {
                                        $gateway = $network_gateways[$networkId];
                                    }
                                }

                                $status = (string) ($server['status'] ?? '');
                                $statusClass = 'status-chip';
                                if ($status === 'running') {
                                    $statusClass .= ' success';
                                } elseif (in_array($status, ['starting', 'initializing', 'rebuilding'], true)) {
                                    $statusClass .= ' warning';
                                } elseif ($status !== '') {
                                    $statusClass .= ' error';
                                }
                            ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($server['name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span class="table-meta">ID: <?= htmlspecialchars((string) ($server['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($status ?: '-', ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td>
                                    <?= htmlspecialchars($standort ?? '-', ENT_QUOTES, 'UTF-8') ?>
                                    <span class="table-meta"><?= htmlspecialchars($datacenter_code ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <?= htmlspecialchars($server['public_net']['ipv4']['ip'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                                    <span class="table-meta"><?= htmlspecialchars($server['public_net']['ipv6']['ip'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td><?= htmlspecialchars($private_ip, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($gateway, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($cpu !== 'x' ? $cpu : '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) $ram, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) $disk, ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php if (!empty($server['backups'])): ?>
                                        <?php foreach ($server['backups'] as $backup): ?>
                                            <span class="table-meta">Backup-ID: <?= htmlspecialchars((string) $backup, ENT_QUOTES, 'UTF-8') ?></span><br>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="table-meta">Keine Backups aktiviert</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('quota', 'icon heading-icon') ?><span>Snapshots</span></h2>
                <p>Schnappschüsse Ihrer Server für Rollbacks und Tests.</p>
            </div>

            <?php if (!empty($data['snapshots']['error'] ?? '')): ?>
                <div class="admin-alert admin-alert--error">Snapshots konnten nicht geladen werden (<?= htmlspecialchars($data['snapshots']['error'], ENT_QUOTES, 'UTF-8') ?>).</div>
            <?php elseif (!$snapshots): ?>
                <p class="empty-state">Keine Snapshots vorhanden.</p>
            <?php else: ?>
                <div class="portal-table-wrapper">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Erstellt am</th>
                                <th>Größe (GB)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($snapshots as $snapshot): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) ($snapshot['id'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($snapshot['description'] ?? ($snapshot['name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($snapshot['created'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) ($snapshot['disk_size'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('domain', 'icon heading-icon') ?><span>Volumes</span></h2>
                <p>Zusätzliche Speicherlaufwerke und ihre Zuordnung.</p>
            </div>

            <?php if (!empty($data['volumes']['error'] ?? '')): ?>
                <div class="admin-alert admin-alert--error">Volumes konnten nicht geladen werden (<?= htmlspecialchars($data['volumes']['error'], ENT_QUOTES, 'UTF-8') ?>).</div>
            <?php elseif (!$volumes): ?>
                <p class="empty-state">Keine Volumes vorhanden.</p>
            <?php else: ?>
                <div class="portal-table-wrapper">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Größe (GB)</th>
                                <th>Status</th>
                                <th>Server</th>
                                <th>ID</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($volumes as $volume): ?>
                            <?php
                                $volumeServer = '-';
                                if (!empty($volume['server']) && isset($server_map[$volume['server']])) {
                                    $volumeServer = $server_map[$volume['server']];
                                } elseif (!empty($volume['server'])) {
                                    $volumeServer = 'Server-ID ' . $volume['server'];
                                }
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($volume['name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) ($volume['size'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($volume['status'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($volumeServer, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="table-meta"><?= htmlspecialchars((string) ($volume['id'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('shield', 'icon heading-icon') ?><span>Firewalls</span></h2>
                <p>Übersicht Ihrer aktiven Firewalls.</p>
            </div>

            <?php if (!empty($data['firewalls']['error'] ?? '')): ?>
                <div class="admin-alert admin-alert--error">Firewalls konnten nicht geladen werden (<?= htmlspecialchars($data['firewalls']['error'], ENT_QUOTES, 'UTF-8') ?>).</div>
            <?php elseif (!$firewalls): ?>
                <p class="empty-state">Keine Firewalls vorhanden.</p>
            <?php else: ?>
                <div class="portal-table-wrapper">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>ID</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($firewalls as $firewall): ?>
                            <tr>
                                <td><?= htmlspecialchars($firewall['name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="table-meta"><?= htmlspecialchars((string) ($firewall['id'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('domain', 'icon heading-icon') ?><span>Netzwerke</span></h2>
                <p>Private Netzwerke inklusive Subnetzen und Routen.</p>
            </div>

            <?php if (!empty($data['networks']['error'] ?? '')): ?>
                <div class="admin-alert admin-alert--error">Netzwerke konnten nicht geladen werden (<?= htmlspecialchars($data['networks']['error'], ENT_QUOTES, 'UTF-8') ?>).</div>
            <?php elseif (!$networks): ?>
                <p class="empty-state">Keine Netzwerke vorhanden.</p>
            <?php else: ?>
                <?php foreach ($networks as $network): ?>
                    <div class="network-block">
                        <div>
                            <h3 class="with-icon">
                                <?= icon_svg('domain', 'icon heading-icon') ?>
                                <span><?= htmlspecialchars($network['name'] ?? ('Network ' . ($network['id'] ?? '-')), ENT_QUOTES, 'UTF-8') ?></span>
                            </h3>
                            <p class="network-subtitle">
                                ID: <?= htmlspecialchars((string) ($network['id'] ?? '-'), ENT_QUOTES, 'UTF-8') ?> · IP Range: <?= htmlspecialchars($network['ip_range'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        </div>

                        <div>
                            <h4 class="network-subtitle">Subnets</h4>
                            <?php if (!empty($network['subnets'])): ?>
                                <div class="portal-table-wrapper">
                                    <table class="portal-table">
                                        <thead>
                                            <tr>
                                                <th>Typ</th>
                                                <th>IP Range</th>
                                                <th>Gateway</th>
                                                <th>DNS</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($network['subnets'] as $subnet): ?>
                                            <?php
                                                $dnsEntries = $subnet['dns'] ?? [];
                                                if (!is_array($dnsEntries)) {
                                                    $dnsEntries = $dnsEntries !== null && $dnsEntries !== '' ? [(string) $dnsEntries] : [];
                                                }
                                                $dnsList = $dnsEntries ? implode(', ', $dnsEntries) : '-';
                                            ?>
                                            <tr>
                                                <td><?= htmlspecialchars($subnet['type'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars($subnet['ip_range'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars($subnet['gateway'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars($dnsList, ENT_QUOTES, 'UTF-8') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="empty-state">Keine Subnetze definiert.</p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <h4 class="network-subtitle">Routen</h4>
                            <?php if (!empty($network['routes'])): ?>
                                <div class="portal-table-wrapper">
                                    <table class="portal-table">
                                        <thead>
                                            <tr>
                                                <th>Destination</th>
                                                <th>Gateway</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($network['routes'] as $route): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($route['destination'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars($route['gateway'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="empty-state">Keine Routen definiert.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
<?php
admin_portal_layout_end();

