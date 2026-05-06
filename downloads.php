<?php
require_once __DIR__ . '/inc/page-shell.php';

function helsystem_icon_svg(string $name, string $class = 'icon'): string
{
    static $icons = [
        'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line>',
        'support'   => '<path d="M18 20a4 4 0 0 0 4-4v-1a6 6 0 1 0-12 0v1a4 4 0 0 0 4 4"></path><path d="M12 5a6 6 0 0 1 12 0"></path><path d="M12 10h2"></path><path d="M22 10h-2"></path>',
        'cloud'     => '<path d="M7.5 18a4.5 4.5 0 1 1 0-9 5.5 5.5 0 0 1 10.1-1.9A4 4 0 0 1 20 10a4 4 0 0 1-.5 8H7.5z"></path>',
        'shield'    => '<path d="M12 3 20 7v5c0 5-3.5 9-8 9s-8-4-8-9V7l8-4z"></path><path d="m9.5 12.5 2.5 2.5 4-5"></path>',
        'gear'      => '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 8 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H2a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 3.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 8 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 20.4 9a1.65 1.65 0 0 0 1.51 1H22a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"></path>',
        'cpu'       => '<rect x="4" y="4" width="16" height="16" rx="2"></rect><rect x="9" y="9" width="6" height="6"></rect><path d="M9 2v2"></path><path d="M15 2v2"></path><path d="M9 20v2"></path><path d="M15 20v2"></path><path d="M2 9h2"></path><path d="M2 15h2"></path><path d="M20 9h2"></path><path d="M20 15h2"></path>',
        'laptop'    => '<path d="M20 16V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v10"></path><rect x="2" y="16" width="20" height="4" rx="1"></rect>',
        'archive'   => '<rect x="3" y="3" width="18" height="4" rx="1"></rect><path d="M12 7v13"></path><path d="M6 7v13"></path><path d="M18 7v13"></path><path d="M3 11h18"></path>',
    ];

    if (!isset($icons[$name])) {
        $name = 'download';
    }

    $classAttr = helsystem_escape($class);

    return '<svg class="' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
}

$downloadCards = [
    [
        'icon' => 'support',
        'title' => 'UniFi VPN WiFiman Desktop (Windows)',
        'description' => 'Für x86_64-Systeme, ideal für den gesicherten Zugriff auf UniFi Netzwerke.',
        'details' => ['Version 1.1.3', 'Unterstützt Windows 10 & 11'],
        'primary_label' => '.exe herunterladen',
        'primary_href' => 'https://desktop.wifiman.com/wifiman-desktop-1.1.3-amd64.exe',
    ],
    [
        'icon' => 'support',
        'title' => 'UniFi VPN WiFiman Desktop (macOS)',
        'description' => 'Empfohlen für Intel-basierte Macs zur Verwaltung von UniFi Umgebungen.',
        'details' => ['Version 1.1.3', 'macOS 11 oder neuer'],
        'primary_label' => '.pkg herunterladen',
        'primary_href' => 'https://desktop.wifiman.com/wifiman-desktop-1.1.3-amd64.pkg',
    ],
    [
        'icon' => 'shield',
        'title' => 'Synology Restore Media',
        'description' => 'Startfähiges ISO für Synology Active Backup for Business.',
        'details' => ['Direkter Download der ISO-Datei', 'Ideal für Bare-Metal-Recovery'],
        'primary_label' => 'ISO herunterladen',
        'primary_href' => '/Syno-Restore.iso',
    ],
    [
        'icon' => 'archive',
        'title' => 'Synology Restore Media Creator',
        'description' => 'Assistent zur Erstellung individueller Wiederherstellungsmedien.',
        'details' => ['Inklusive aktueller Treiberpakete', 'ZIP-Archiv mit Setup-Assistent'],
        'primary_label' => 'ZIP herunterladen',
        'primary_href' => '/Synology Restore Media Creator.zip',
    ],
    [
        'icon' => 'gear',
        'title' => 'Advanced IP Scanner',
        'description' => 'Zuverlässiger Netzwerk-Scanner zur Analyse lokaler Netze.',
        'details' => ['Port- und Geräte-Erkennung', 'Windows Installer (Deutsch/Englisch)'],
        'primary_label' => '.exe herunterladen',
        'primary_href' => 'https://download.advanced-ip-scanner.com/download/files/Advanced_IP_Scanner_2.5.4594.1.exe',
    ],
    [
        'icon' => 'laptop',
        'title' => 'TeamViewer QuickSupport',
        'description' => 'Schneller Fernzugriff ohne Installation, ideal für Ad-hoc-Support.',
        'details' => ['64-bit Version', 'Temporärer Client für Support-Sitzungen'],
        'primary_label' => '.exe herunterladen',
        'primary_href' => 'https://download.teamviewer.com/download/TeamViewerQS_x64.exe',
    ],
    [
        'icon' => 'cpu',
        'title' => 'Windows 11 Pro ohne TPM',
        'description' => 'Optimiertes Installationsmedium für Systeme ohne TPM 2.0.',
        'details' => ['Mehrsprachiges ISO-Image', 'Geeignet für PC & Laptop'],
        'primary_label' => 'Download starten',
        'primary_href' => 'https://ssl.helsystem.com:5001/d/s/11dhtYdIwlNPUNHpCmYgQNetzY553nBV/5km0rF2Rp_K7exBvnhfAXHVjVqKA7iQ0-nrcAGI6v9As',
    ],
    [
        'icon' => 'cpu',
        'title' => 'Windows 11 Home ohne TPM',
        'description' => 'Installationspaket für Geräte ohne vorhandenen TPM-Chip.',
        'details' => ['Mehrsprachiges ISO-Image', 'Ideal für private Endgeräte'],
        'primary_label' => 'Download starten',
        'primary_href' => 'https://ssl.helsystem.com:5001/d/s/14b1TJNOYNKFMyFTDRG7PbU4bPmDAe2O/lDImKoBkZY7yMpKA1cWXZS2U8l3C3h6f-eLbgzDjiggw',
    ],
];

$summaryCards = [
    [
        'label' => 'Fernwartung',
        'value' => 'Direkt einsatzbereit',
        'text' => 'Tools für schnellen Remote-Support ohne Umwege.',
        'tone' => 'accent-cyan',
    ],
    [
        'label' => 'Recovery',
        'value' => 'Wiederherstellung & Medien',
        'text' => 'ISOs und Creator-Pakete für saubere Notfallpfade.',
        'tone' => 'accent-yellow',
    ],
    [
        'label' => 'Utilities',
        'value' => 'Praxisnah sortiert',
        'text' => 'Keine Downloadwüste, sondern die Dinge, die man wirklich braucht.',
        'tone' => 'accent-red',
    ],
];

helsystem_render_page_start('Downloads - helsystem', 'page-downloads', 'downloads');
?>
    <section class="hero card">
      <div class="inner hero-grid">
        <div class="hero-copy">
          <div>
            <span class="eyebrow">Downloads</span>
            <h1>Support-Tools ohne Sucherei.</h1>
          </div>
          <p>Hier liegen die wichtigsten Werkzeuge für Fernwartung, Netzwerkanalyse und Wiederherstellung direkt griffbereit, sauber sortiert und ohne den üblichen Linkfriedhof.</p>
          <p class="hero-note">Kurz gesagt: weniger Wühlen, schneller zum richtigen Paket.</p>
          <div class="hero-actions">
            <a class="btn-primary" href="#downloads-grid">Direkt zu den Downloads</a>
            <a class="btn-secondary" href="/kontakt.php">Support anfragen</a>
          </div>
        </div>
        <div class="hero-side">
<?php foreach ($summaryCards as $card): ?>
          <article class="signal-card <?= helsystem_escape($card['tone']) ?>">
            <span class="signal-label"><?= helsystem_escape($card['label']) ?></span>
            <strong class="signal-value"><?= helsystem_escape($card['value']) ?></strong>
            <p><?= helsystem_escape($card['text']) ?></p>
          </article>
<?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="section card">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">Einsatzbereiche</span>
          <h2>Was Sie hier finden</h2>
          <p>Die Download-Seite ist jetzt stärker auf Orientierung gebaut, damit klar ist, welches Tool für welchen Zweck gedacht ist.</p>
        </div>
        <div class="detail-grid">
          <article class="detail-card">
            <span class="detail-kicker">Remote Support</span>
            <h3>Schnellzugriff für Fernwartung</h3>
            <p>TeamViewer QuickSupport und WiFiman helfen, wenn der Zugriff zügig stehen muss und wir nicht erst mit Installationsabenteuern anfangen wollen.</p>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">Recovery</span>
            <h3>Wiederherstellung für den Ernstfall</h3>
            <p>Synology Restore Media und der Media Creator sind direkt verfügbar, damit Backup- oder Bare-Metal-Szenarien nicht an der Werkzeugbeschaffung scheitern.</p>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">Netzwerk</span>
            <h3>Analyse und Sichtbarkeit</h3>
            <p>Mit Advanced IP Scanner und den VPN-Clients sind Diagnose und Zugriff auf interne Umgebungen schnell vorbereitet.</p>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">Installationsmedien</span>
            <h3>Besondere Systeme sauber versorgen</h3>
            <p>Die Windows-11-Images ohne TPM sind für Spezialfälle direkt verlinkt, statt irgendwo im Maschinenraum versteckt zu liegen.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section card" id="downloads-grid">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">Direktdownloads</span>
          <h2>Kuratierte Werkzeuge für Support und Betrieb</h2>
          <p>Jeder Eintrag enthält einen kurzen Einsatzzweck, damit nicht nur der Dateiname spricht. Das war noch nie ein besonders redseliger Kollege.</p>
        </div>
        <div class="grid download-grid">
<?php foreach ($downloadCards as $card): ?>
<?php
    $title = helsystem_escape($card['title']);
    $description = helsystem_escape($card['description']);
    $primaryLabel = helsystem_escape($card['primary_label']);
    $primaryHref = helsystem_escape($card['primary_href']);
    $icon = helsystem_icon_svg($card['icon'], 'download-icon');
?>
          <article class="tile download-card">
            <div class="download-card-header">
              <?= $icon ?>
              <div>
                <h3><?= $title ?></h3>
                <p><?= $description ?></p>
              </div>
            </div>
<?php if (!empty($card['details'])): ?>
            <ul>
<?php foreach ($card['details'] as $detail): ?>
              <li><?= helsystem_escape($detail) ?></li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
            <div class="download-actions">
              <a href="<?= $primaryHref ?>" target="_blank" rel="noopener"><?= $primaryLabel ?></a>
            </div>
          </article>
<?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="section cta">
      <div class="inner">
        <span class="eyebrow">Direkter Draht</span>
        <h3>Ein Tool fehlt oder Sie brauchen Hilfe beim Einsatz?</h3>
        <p>Dann lieber kurz melden, bevor man mit dem falschen Download in die nächste Sackgasse marschiert.</p>
        <div class="cta-actions">
          <a class="btn-primary" href="/kontakt.php">Kontakt aufnehmen</a>
          <a class="btn-secondary" href="/login.php">Zum Kundenportal</a>
        </div>
      </div>
    </section>

<?php helsystem_render_page_end(); ?>
