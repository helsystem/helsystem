<?php
require_once __DIR__ . '/inc/page-shell.php';

function helsystem_portal_icon(string $name, string $class = 'icon'): string
{
    static $icons = [
        'dashboard' => '<rect x="3" y="3" width="8" height="8" rx="1.5"></rect><rect x="13" y="3" width="8" height="5" rx="1.5"></rect><rect x="13" y="10" width="8" height="11" rx="1.5"></rect><rect x="3" y="13" width="8" height="8" rx="1.5"></rect>',
        'login'     => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"></path><path d="M10 17l5-5-5-5"></path><path d="M15 12H3"></path>',
        'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path>',
        'billing'   => '<path d="M8 2h8a2 2 0 0 1 2 2v16l-6-3-6 3V4a2 2 0 0 1 2-2z"></path><path d="M9 8h6"></path><path d="M9 12h6"></path>',
        'shield'    => '<path d="M12 3l8 4v5c0 5-3.5 9-8 9s-8-4-8-9V7l8-4z"></path><path d="M9.5 12.5l2.5 2.5 4-5"></path>',
        'cloud'     => '<path d="M7.5 18a4.5 4.5 0 010-9 5.5 5.5 0 0110.1-1.9A4 4 0 0120 10a4 4 0 01-.5 8H7.5z"></path>',
        'support'   => '<path d="M18 20a4 4 0 004-4v-1a6 6 0 10-12 0v1a4 4 0 004 4"></path><path d="M12 5a6 6 0 0112 0"></path><path d="M12 10h2"></path><path d="M22 10h-2"></path>',
    ];

    if (!isset($icons[$name])) {
        $name = 'dashboard';
    }

    $classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

    return '<svg class="' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
}

$summaryCards = [
    [
        'label' => 'Ticket-System',
        'value' => 'Supportfälle sauber verfolgen',
        'trend' => 'Tickets eröffnen, Antworten prüfen und komplette Historien im Blick behalten.',
        'tone'  => 'accent-yellow',
    ],
    [
        'label' => 'Mail-Admin',
        'value' => 'Postfächer und Aliasse steuern',
        'trend' => 'Domains, Passwörter und Zustellungen an einem Ort verwalten.',
        'tone'  => 'accent-cyan',
    ],
    [
        'label' => 'Rechnungen',
        'value' => 'Belege ohne Sucherei abrufen',
        'trend' => 'Dokumente und Freigaben direkt im Kundenbereich erreichen.',
        'tone'  => 'accent-red',
    ],
];

$portalCards = [
    [
        'icon'        => 'dashboard',
        'title'       => 'Ticket-System',
        'description' => 'Neue Supportfälle melden, Rückfragen beantworten und laufende Tickets strukturiert verfolgen.',
        'details'     => [
            'Login mit Kundennummer und Passwort',
            'Status, Antworten und Anhänge zentral verfügbar',
        ],
        'primary_label' => 'Zum Ticket-System',
        'primary_href'  => '/ts/index.php#kunden-login',
    ],
    [
        'icon'        => 'billing',
        'title'       => 'Rechnungsportal',
        'description' => 'Belege einsehen, Freigaben verwalten und Buchhaltungsdokumente schnell aufrufen.',
        'details'     => [
            'Login mit freigeschalteter Rechnungs-E-Mail',
            'Optional mit 2FA für Buchhaltungsteams',
        ],
        'primary_label' => 'Zum Rechnungsportal',
        'primary_href'  => '/ts/invoices/index.php',
    ],
    [
        'icon'        => 'mail',
        'title'       => 'Mail-Admin',
        'description' => 'Postfächer, Aliasse und Verteiler Ihrer Domains mit sicherem Login verwalten.',
        'details'     => [
            '2-Faktor-Anmeldung für erhöhte Sicherheit',
            'Schneller Wechsel zwischen zugewiesenen Domains',
        ],
        'primary_label' => 'Zum Mail-Admin',
        'primary_href'  => '/mail/index.php#mail-login',
    ],
    [
        'icon'        => 'cloud',
        'title'       => 'Cloud-Server',
        'description' => 'Server, Volumes, Snapshots und Netzwerke im direkten Kundenkontext prüfen.',
        'details'     => [
            'Login mit den Daten aus dem Ticketsystem',
            'Für Infrastruktur mit Hetzner-Cloud-Anbindung',
        ],
        'primary_label' => 'Zur Cloud-Ansicht',
        'primary_href'  => '/ts/cloud.php#cloud-login',
    ],
];

helsystem_render_page_start('Kundenportal Login - helsystem', 'page-portal', 'login');
?>
    <section class="hero card">
      <div class="inner hero-grid">
        <div class="hero-copy">
          <div>
            <span class="eyebrow">Kundenportal</span>
            <h1>Ein Zugang, mehrere saubere Wege.</h1>
          </div>
          <p>Hier kommen Sie direkt in den passenden Bereich, egal ob es um Support-Tickets, Rechnungen, Mailverwaltung oder Cloud-Ressourcen geht.</p>
          <p class="hero-note">Statt Link-Salat gibt es einen klaren Einstieg mit denselben Designlinien wie auf der restlichen Seite. War ja auch langsam nötig.</p>
          <div class="hero-actions">
            <a class="btn-primary" href="/ts/index.php#kunden-login">Ticketsystem öffnen</a>
            <a class="btn-secondary" href="/index.php">Zur Startseite</a>
          </div>
        </div>
        <div class="hero-side">
<?php foreach ($summaryCards as $card): ?>
          <article class="signal-card <?= htmlspecialchars($card['tone'], ENT_QUOTES, 'UTF-8') ?>">
            <span class="signal-label"><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></span>
            <strong class="signal-value"><?= htmlspecialchars($card['value'], ENT_QUOTES, 'UTF-8') ?></strong>
            <p><?= htmlspecialchars($card['trend'], ENT_QUOTES, 'UTF-8') ?></p>
          </article>
<?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="section card">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">Portalbereiche</span>
          <h2>Direkter Einstieg in die relevanten Kundendienste</h2>
          <p>Jeder Bereich hat seinen eigenen Zweck. Sie müssen also nicht raten, wo ein Thema hingehört.</p>
        </div>
        <div class="feature-grid">
<?php foreach ($portalCards as $card): ?>
          <article class="tile">
            <span class="tile-kicker"><?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?></span>
            <h3><?= helsystem_portal_icon($card['icon'], 'icon') ?> <?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?></h3>
            <p><?= htmlspecialchars($card['description'], ENT_QUOTES, 'UTF-8') ?></p>
<?php if (!empty($card['details'])): ?>
            <ul>
<?php foreach ($card['details'] as $detail): ?>
              <li><?= htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') ?></li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
            <div class="download-actions">
              <a href="<?= htmlspecialchars($card['primary_href'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($card['primary_label'], ENT_QUOTES, 'UTF-8') ?></a>
            </div>
          </article>
<?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="section card">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">Orientierung</span>
          <h2>Wohin für welches Anliegen?</h2>
        </div>
        <div class="detail-grid">
          <article class="detail-card">
            <span class="detail-kicker">Support</span>
            <h3>Technische Probleme, Rückfragen, Status</h3>
            <p>Wenn etwas nicht funktioniert oder ein laufender Vorgang weitergeführt werden soll, ist das Ticketsystem die richtige Stelle.</p>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">Buchhaltung</span>
            <h3>Rechnungen, Freigaben, Belege</h3>
            <p>Für kaufmännische Themen bleibt das Rechnungsportal sauber getrennt, damit Support und Buchhaltung sich nicht gegenseitig im Weg stehen.</p>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">Kommunikation</span>
            <h3>Postfächer, Aliasse, Domain-Zuordnung</h3>
            <p>Die Mail-Administration richtet sich an Teams, die ihre Postfächer kontrolliert selbst pflegen möchten.</p>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">Infrastruktur</span>
            <h3>Server, Snapshots, Netzwerke</h3>
            <p>Die Cloud-Ansicht ist für Kunden gedacht, die ihre Hetzner-Ressourcen mit direktem Überblick sehen wollen.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section cta">
      <div class="inner">
        <span class="eyebrow">Schnellstart</span>
        <h3>Sie wollen einfach nur Hilfe?</h3>
        <p>Dann sparen wir uns die Ehrenrunde und springen direkt ins Ticketsystem.</p>
        <div class="cta-actions">
          <a class="btn-primary" href="/ts/index.php#kunden-login">Zum Ticketsystem</a>
          <a class="btn-secondary" href="/kontakt.php">Kontakt</a>
        </div>
      </div>
    </section>

<?php helsystem_render_page_end(); ?>
