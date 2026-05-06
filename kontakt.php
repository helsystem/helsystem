<?php
require_once __DIR__ . '/inc/page-shell.php';

helsystem_render_page_start('Kontakt - helsystem', 'page-contact', 'kontakt');
?>
    <section class="hero card">
      <div class="inner hero-grid">
        <div class="hero-copy">
          <div>
            <span class="eyebrow">Kontakt</span>
            <h1>Direkter Draht statt Support-Limbo.</h1>
          </div>
          <p>Wenn Sie Unterstützung für den laufenden Betrieb, eine Störung oder ein neues Infrastrukturprojekt brauchen, melden Sie sich. Wir antworten klar und ohne unnötigen Zirkus.</p>
          <p class="hero-note">Für Bestandskunden ist das Ticketsystem der schnellste Weg. Für neue Anfragen reichen ein kurzer Kontext und eine Rückrufmöglichkeit.</p>
          <div class="hero-actions">
            <a class="btn-primary" href="/ts/index.php">Ticket erstellen</a>
            <a class="btn-secondary" href="mailto:info@helsystem.de">E-Mail senden</a>
          </div>
        </div>
        <div class="hero-side">
          <article class="signal-card accent-cyan">
            <span class="signal-label">Erreichbarkeit</span>
            <strong class="signal-value">Mo. bis Fr. 08:00 bis 17:00 Uhr</strong>
            <p>Für reguläre Supportanfragen und Abstimmungen sind wir in diesem Zeitfenster direkt erreichbar.</p>
          </article>
          <article class="signal-card accent-yellow">
            <span class="signal-label">Bearbeitung</span>
            <strong class="signal-value">Saubere Rückmeldung mit technischem Kontext</strong>
            <p>Keine leeren Autoresponder, sondern eine brauchbare Einordnung Ihres Anliegens.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section card">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">Kontaktwege</span>
          <h2>So erreichen Sie uns am schnellsten</h2>
          <p>Wählen Sie den Kanal, der zu Ihrem Anliegen passt. Für operative Themen ist das Ticketsystem meist die sauberste Route.</p>
        </div>
        <div class="info-grid">
          <article class="info-card">
            <span class="tile-kicker">Telefon</span>
            <strong>+49 2244 9029678</strong>
            <a href="tel:+4922449029678">Jetzt anrufen</a>
            <span>Für Rückfragen, Abstimmungen und akute Einordnung während der Geschäftszeiten.</span>
          </article>
          <article class="info-card">
            <span class="tile-kicker">E-Mail</span>
            <strong>info@helsystem.de</strong>
            <a href="mailto:info@helsystem.de">E-Mail schreiben</a>
            <span>Ideal für Erstkontakt, Angebotsanfragen oder Themen mit etwas mehr Kontext.</span>
          </article>
          <article class="info-card">
            <span class="tile-kicker">Adresse</span>
            <strong>helsystem IT Support</strong>
            <span>Siebengebirgsstr. 128</span>
            <span>53639 Königswinter</span>
          </article>
          <article class="info-card">
            <span class="tile-kicker">Ticketsystem</span>
            <strong>Supportfälle strukturiert melden</strong>
            <a href="/ts/index.php">Zum Ticketsystem</a>
            <span>Für Bestandskunden mit Statusverfolgung, Rückfragen und sauberer Historie.</span>
          </article>
        </div>
      </div>
    </section>

    <section class="section card">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">So läuft es ab</span>
          <h2>Vom ersten Kontakt zur sauberen Bearbeitung</h2>
        </div>
        <div class="feature-grid">
          <article class="tile">
            <span class="tile-kicker">01</span>
            <h3>Anliegen einordnen</h3>
            <p>Wir prüfen, ob es um Support, Projektarbeit, Sicherheit, Cloud oder eine Mischlage geht.</p>
          </article>
          <article class="tile">
            <span class="tile-kicker">02</span>
            <h3>Priorität festlegen</h3>
            <p>Dringende Betriebsprobleme werden anders behandelt als planbare Änderungen. Klingt banal, wird aber oft vergeigt.</p>
          </article>
          <article class="tile">
            <span class="tile-kicker">03</span>
            <h3>Nächsten Schritt starten</h3>
            <p>Sie bekommen eine konkrete Rückmeldung, wie es weitergeht, statt im Antwortvakuum zu hängen.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section cta">
      <div class="inner">
        <span class="eyebrow">Support</span>
        <h3>Schnelle Hilfe für Ihr Team</h3>
        <p>Wenn bereits ein Kundenkonto vorhanden ist, kommen Sie über das Ticketsystem am direktesten zur sauberen Bearbeitung.</p>
        <div class="cta-actions">
          <a class="btn-primary" href="/ts/index.php">Ticketsystem öffnen</a>
          <a class="btn-secondary" href="mailto:info@helsystem.de">Anfrage per E-Mail</a>
        </div>
      </div>
    </section>

<?php helsystem_render_page_end(); ?>
