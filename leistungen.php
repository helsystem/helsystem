<?php
require_once __DIR__ . '/inc/page-shell.php';

helsystem_render_page_start('Unsere Leistungen - helsystem', 'page-services', 'leistungen');
?>
    <section class="hero card">
      <div class="inner hero-grid">
        <div class="hero-copy">
          <div>
            <span class="eyebrow">Leistungen</span>
            <h1>IT-Support mit System statt Stückwerk.</h1>
          </div>
          <p>Wir planen, bauen und betreiben IT-Umgebungen so, dass Stabilität, Sicherheit und Reaktionsgeschwindigkeit im Alltag zusammenpassen.</p>
          <p class="hero-note">Das reicht von klassischem Support über Infrastrukturprojekte bis zu Monitoring, Backup und sauber betreuten Cloud-Workloads.</p>
          <div class="hero-actions">
            <a class="btn-primary" href="/kontakt.php">Anfrage senden</a>
            <a class="btn-secondary" href="/ts/index.php">Support-Ticket erstellen</a>
          </div>
        </div>
        <div class="hero-side">
          <article class="signal-card accent-cyan">
            <span class="signal-label">Analyse</span>
            <strong class="signal-value">Bestehende Systeme verstehen</strong>
            <p>Wir schauen uns Infrastruktur, Engpässe, Risiken und operative Schwächen zuerst sauber an.</p>
          </article>
          <article class="signal-card accent-yellow">
            <span class="signal-label">Umsetzung</span>
            <strong class="signal-value">Änderungen kontrolliert einführen</strong>
            <p>Neue Lösungen werden geplant, dokumentiert und ohne unnötiges Chaos in den Betrieb gebracht.</p>
          </article>
          <article class="signal-card accent-red">
            <span class="signal-label">Betrieb</span>
            <strong class="signal-value">Störungen schnell einkreisen</strong>
            <p>Wenn es knallt, zählt keine PowerPoint, sondern eine saubere Reaktion mit klarer Priorisierung.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section card">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">Schwerpunkte</span>
          <h2>Was wir für unsere Kunden operativ übernehmen</h2>
        </div>
        <div class="feature-grid">
          <article class="tile">
            <span class="tile-kicker">Beratung</span>
            <h3>Bedarfsanalyse & Architektur</h3>
            <p>Wir prüfen Ist-Zustand, Risiken, Abhängigkeiten und entwickeln daraus ein realistisches Zielbild.</p>
          </article>
          <article class="tile">
            <span class="tile-kicker">Rollout</span>
            <h3>Planung & Implementierung</h3>
            <p>Netzwerke, Server, Clients und Fachanwendungen werden sauber aufgesetzt oder kontrolliert migriert.</p>
          </article>
          <article class="tile">
            <span class="tile-kicker">Betrieb</span>
            <h3>Wartung & Monitoring</h3>
            <p>Regelmäßige Prüfungen, Patch-Management und Sichtbarkeit auf kritische Zustände gehören zum Tagesgeschäft.</p>
          </article>
          <article class="tile">
            <span class="tile-kicker">Sicherheit</span>
            <h3>Hardening & Schutzmaßnahmen</h3>
            <p>Wir reduzieren Angriffsfläche, härten Systeme und denken Sicherheit als Betriebsaufgabe, nicht als Nachtrag.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section card">
      <div class="inner">
        <div class="section-header">
          <span class="eyebrow">Arbeitsweise</span>
          <h2>Von der ersten Analyse bis zum laufenden Betrieb</h2>
        </div>
        <div class="detail-grid">
          <article class="detail-card">
            <span class="detail-kicker">01</span>
            <h3>Analyse & Priorisierung</h3>
            <p>Wir erfassen die vorhandene Umgebung, priorisieren Probleme und trennen dringend von wichtig. Das spart Zeit, Nerven und spätere Rückbauten.</p>
            <ul>
              <li>Bestandsaufnahme der Infrastruktur</li>
              <li>Risiko- und Engpassanalyse</li>
              <li>Saubere Maßnahmenreihenfolge</li>
            </ul>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">02</span>
            <h3>Umsetzung & Übergabe</h3>
            <p>Neue Lösungen werden nicht nur installiert, sondern sauber eingeführt, getestet und für den laufenden Betrieb vorbereitet.</p>
            <ul>
              <li>Rollouts mit Rückfallplan</li>
              <li>Dokumentierte Änderungen</li>
              <li>Abstimmung mit produktiven Abläufen</li>
            </ul>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">03</span>
            <h3>Monitoring & Support</h3>
            <p>Im Alltag zählt Transparenz. Deshalb koppeln wir Monitoring, Ticketfluss und operative Reaktion eng miteinander.</p>
            <ul>
              <li>Alarmierung bei relevanten Ereignissen</li>
              <li>Support über nachvollziehbare Tickets</li>
              <li>Kurze Wege bei Störungen</li>
            </ul>
          </article>
          <article class="detail-card">
            <span class="detail-kicker">04</span>
            <h3>Backup & Recovery</h3>
            <p>Datensicherung ist nur dann etwas wert, wenn sie sich im Ernstfall zügig zurückholen lässt. Genau darauf legen wir Wert.</p>
            <ul>
              <li>Backup-Strategien mit Wiederherstellungsfokus</li>
              <li>Off-Site- und Cloud-Szenarien</li>
              <li>Praktische Recovery-Pfade</li>
            </ul>
          </article>
        </div>
      </div>
    </section>

    <section class="section cta">
      <div class="inner">
        <span class="eyebrow">Kontakt</span>
        <h3>Sie wollen Ihre IT sauber aufstellen?</h3>
        <p>Dann sprechen wir über Ihre aktuelle Lage, die kritischen Punkte und einen realistischen nächsten Schritt.</p>
        <div class="cta-actions">
          <a class="btn-primary" href="/kontakt.php">Kontakt aufnehmen</a>
          <a class="btn-secondary" href="/downloads.php">Downloads ansehen</a>
        </div>
      </div>
    </section>

<?php helsystem_render_page_end(); ?>
