<?php
require_once __DIR__ . '/inc/page-shell.php';

$quickLinks = [
    [
        'kicker' => 'Impressum',
        'title' => 'Unternehmensdaten & Kontakt',
        'text' => 'Alle Pflichtangaben, Anschrift und direkte Kontaktwege an einer Stelle.',
        'href' => '#impressum',
        'label' => 'Zum Impressum',
    ],
    [
        'kicker' => 'Datenschutz',
        'title' => 'Verarbeitung personenbezogener Daten',
        'text' => 'Transparente Hinweise zu Hosting, Formularen, Cookies und Ihren Rechten.',
        'href' => '#datenschutz',
        'label' => 'Zum Datenschutz',
    ],
    [
        'kicker' => 'Fragen',
        'title' => 'Rückfragen direkt klären',
        'text' => 'Wenn etwas unklar ist, lieber kurz anfragen statt juristische Schnitzeljagd.',
        'href' => '/kontakt.php',
        'label' => 'Kontakt',
    ],
];

$summaryCards = [
    [
        'label' => 'Rechtliches',
        'value' => 'Klar strukturiert',
        'text' => 'Impressum und Datenschutz sind direkt erreichbar und sauber getrennt.',
        'tone' => 'accent-yellow',
    ],
    [
        'label' => 'Hosting',
        'value' => 'Transparent benannt',
        'text' => 'Dienstleister, Speicherorte und Verantwortlichkeiten werden offen aufgeführt.',
        'tone' => 'accent-cyan',
    ],
    [
        'label' => 'Ihre Rechte',
        'value' => 'Schnell auffindbar',
        'text' => 'Auskunft, Berichtigung, Löschung und Widerspruch sind klar beschrieben.',
        'tone' => 'accent-red',
    ],
];

helsystem_render_page_start('Datenschutz & Impressum - helsystem', 'page-legal');
?>
    <section class="hero card">
      <div class="inner hero-grid">
        <div class="hero-copy">
          <div>
            <span class="eyebrow">Rechtliches</span>
            <h1>Datenschutz und Impressum ohne Paragraphen-Nebel.</h1>
          </div>
          <p>Auf dieser Seite finden Sie alle gesetzlich erforderlichen Angaben sowie die wichtigsten Informationen zur Verarbeitung personenbezogener Daten in einer klareren, besser lesbaren Struktur.</p>
          <p class="hero-note">Ja, es bleibt Rechtstext. Aber er muss nicht auch noch aussehen wie ein Treppenhausprotokoll von 2009.</p>
          <div class="hero-actions">
            <a class="btn-primary" href="#impressum">Zum Impressum</a>
            <a class="btn-secondary" href="#datenschutz">Zum Datenschutz</a>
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
          <span class="eyebrow">Schnellzugriff</span>
          <h2>Direkt zum passenden Abschnitt</h2>
          <p>Wer nur eine bestimmte Information sucht, soll nicht die komplette Seite von oben bis unten abwandern müssen.</p>
        </div>
        <div class="info-grid">
<?php foreach ($quickLinks as $item): ?>
          <article class="info-card">
            <span class="tile-kicker"><?= helsystem_escape($item['kicker']) ?></span>
            <strong><?= helsystem_escape($item['title']) ?></strong>
            <span><?= helsystem_escape($item['text']) ?></span>
            <a href="<?= helsystem_escape($item['href']) ?>"><?= helsystem_escape($item['label']) ?></a>
          </article>
<?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="section card" id="impressum">
      <div class="inner legal-section">
        <h2>Impressum</h2>
        <h3>Angaben gemäß § 5 DDG</h3>
        <p>
          Jan Helbig<br>
          Siebengebirgsstr.128<br>
          53639 Königswinter
        </p>
        <p>
          <strong>Inhaber:</strong><br>
          Jan Helbig
        </p>
        <p>
          <strong>Kontakt:</strong><br>
          Telefon: +4922449029678 <br>
          E-Mail: <a href="mailto:info@helsystem.de">info@helsystem.de</a><br>
          Internet: <a href="https://helsystem.de/">https://helsystem.de/</a>
        </p>

        <h3>Umsatzsteuer-Identifikationsnummer</h3>
        <p>
          Umsatzsteuer-Identifikationsnummer gemäß § 27a Umsatzsteuergesetz:<br>
          USt-ID: DE243808886
        </p>

        <h3>Verbraucherstreitbeilegung</h3>
        <p>
          Hinweis gemäß § 36 VSBG: Wir sind nicht bereit oder verpflichtet, an Streitbeilegungsverfahren vor einer Verbraucherschlichtungsstelle teilzunehmen.
        </p>

        <h3>Haftung für Inhalte</h3>
        <p>
          Als Diensteanbieter sind wir für eigene Inhalte auf diesen Seiten nach den allgemeinen Gesetzen verantwortlich. Wir sind jedoch nicht verpflichtet, übermittelte oder gespeicherte fremde Informationen zu überwachen oder nach Umständen zu forschen, die auf eine rechtswidrige Tätigkeit hinweisen.
        </p>
        <p>
          Verpflichtungen zur Entfernung oder Sperrung der Nutzung von Informationen nach den allgemeinen Gesetzen bleiben hiervon unberührt. Eine diesbezügliche Haftung ist jedoch erst ab dem Zeitpunkt der Kenntnis einer konkreten Rechtsverletzung möglich. Bei Bekanntwerden von entsprechenden Rechtsverletzungen werden wir diese Inhalte umgehend entfernen.
        </p>

        <h3>Haftung für Links</h3>
        <p>
          Unser Angebot enthält Links zu externen Websites Dritter, auf deren Inhalte wir keinen Einfluss haben. Deshalb können wir für diese fremden Inhalte auch keine Gewähr übernehmen. Für die Inhalte der verlinkten Seiten ist stets der jeweilige Anbieter oder Betreiber der Seiten verantwortlich. Die verlinkten Seiten wurden zum Zeitpunkt der Verlinkung auf mögliche Rechtsverstöße überprüft. Rechtswidrige Inhalte waren zum Zeitpunkt der Verlinkung nicht erkennbar.
        </p>
        <p>
          Eine permanente inhaltliche Kontrolle der verlinkten Seiten ist jedoch ohne konkrete Anhaltspunkte einer Rechtsverletzung nicht zumutbar. Bei Bekanntwerden von Rechtsverletzungen werden wir derartige Links umgehend entfernen.
        </p>

        <h3>Urheberrecht</h3>
        <p>
          Die durch die Seitenbetreiber erstellten Inhalte und Werke auf diesen Seiten unterliegen dem deutschen Urheberrecht. Die Vervielfältigung, Bearbeitung, Verbreitung und jede Art der Verwertung außerhalb der Grenzen des Urheberrechtes bedürfen der schriftlichen Zustimmung des jeweiligen Autors bzw. Erstellers. Downloads und Kopien dieser Seite sind nur für den privaten, nicht kommerziellen Gebrauch gestattet.
        </p>
        <p>
          Soweit die Inhalte auf dieser Seite nicht vom Betreiber erstellt wurden, werden die Urheberrechte Dritter beachtet. Insbesondere werden Inhalte Dritter als solche gekennzeichnet. Sollten Sie trotzdem auf eine Urheberrechtsverletzung aufmerksam werden, bitten wir um einen entsprechenden Hinweis. Bei Bekanntwerden von Rechtsverletzungen werden wir derartige Inhalte umgehend entfernen.
        </p>
      </div>
    </section>

    <section class="section card" id="datenschutz">
      <div class="inner legal-section">
        <h2>Datenschutzerklärung</h2>

        <h3>1. Datenschutz auf einen Blick</h3>
        <h4>Allgemeine Hinweise</h4>
        <p>Die folgenden Hinweise geben einen einfachen Überblick darüber, was mit Ihren personenbezogenen Daten passiert, wenn Sie unsere Website besuchen. Personenbezogene Daten sind alle Daten, mit denen Sie persönlich identifiziert werden können.</p>
        <h4>Datenerfassung auf unserer Website</h4>
        <p><strong>Wer ist verantwortlich für die Datenerfassung auf dieser Website?</strong></p>
        <p>Die Datenverarbeitung auf dieser Website erfolgt durch den Websitebetreiber. Dessen Kontaktdaten können Sie dem Impressum dieser Website entnehmen.</p>
        <p><strong>Wie erfassen wir Ihre Daten?</strong></p>
        <p>Ihre Daten werden zum einen dadurch erhoben, dass Sie uns diese mitteilen. Hierbei kann es sich z.B. um Daten handeln, die Sie in ein Kontaktformular eingeben.</p>
        <p>Andere Daten werden automatisch oder nach Ihrer Einwilligung beim Besuch der Website durch unsere IT-Systeme erfasst. Das sind vor allem technische Daten (z.B. Internetbrowser, Betriebssystem oder Uhrzeit des Seitenaufrufs). Die Erfassung dieser Daten erfolgt automatisch, sobald Sie unsere Website betreten.</p>
        <p><strong>Wofür nutzen wir Ihre Daten?</strong></p>
        <p>Ein Teil der Daten wird erhoben, um eine fehlerfreie Bereitstellung der Website zu gewährleisten. Andere Daten können zur Analyse Ihres Nutzerverhaltens verwendet werden.</p>
        <p><strong>Welche Rechte haben Sie bezüglich Ihrer Daten?</strong></p>
        <p>Sie haben jederzeit das Recht, unentgeltlich Auskunft über Herkunft, Empfänger und Zweck Ihrer gespeicherten personenbezogenen Daten zu erhalten. Sie haben außerdem ein Recht, die Berichtigung oder Löschung dieser Daten zu verlangen. Wenn Sie eine Einwilligung zur Datenverarbeitung erteilt haben, können Sie diese Einwilligung jederzeit für die Zukunft widerrufen. Außerdem haben Sie das Recht, unter bestimmten Umständen die Einschränkung der Verarbeitung Ihrer personenbezogenen Daten zu verlangen. Des Weiteren steht Ihnen ein Beschwerderecht bei der zuständigen Aufsichtsbehörde zu.</p>
        <p>Hierzu sowie zu weiteren Fragen zum Thema Datenschutz können Sie sich jederzeit unter der im Impressum angegebenen Adresse an uns wenden.</p>

        <h3>2. Hosting und Content Delivery Networks (CDN)</h3>
        <h4>Externes Hosting</h4>
        <p>Diese Website wird bei einem externen Dienstleister gehostet (Hoster). Die auf dieser Website erfassten personenbezogenen Daten werden auf den Servern des Hosters gespeichert. Hierbei kann es sich v. a. um IP-Adressen, Kontaktanfragen, Meta- und Kommunikationsdaten, Vertragsdaten, Kontaktdaten, Namen, Websitezugriffe und sonstige Daten, die über eine Website generiert werden, handeln.</p>
        <p>Der Einsatz des Hosters erfolgt zum Zwecke der Vertragserfüllung gegenüber unseren potenziellen und bestehenden Kunden (Art. 6 Abs. 1 lit. b DSGVO) und im Interesse einer sicheren, schnellen und effizienten Bereitstellung unseres Online-Angebots.</p>
        <p><strong>Hinweis:</strong> Wir haben mit der Strato GmbH entsprechende Auftragsverarbeitungsverträge (AVV) gemäß Art. 28 DSGVO abgeschlossen, soweit dies für die Bereitstellung unserer Dienstleistungen erforderlich ist.</p>
        <h4>Hosting von Kunden-Servern (Hetzner Online GmbH)</h4>
        <p>Im Rahmen unserer Dienstleistungen hosten wir ausschließlich Windows Cloud Server für unsere Kunden. Diese Server werden in Rechenzentren der Hetzner Online GmbH bereitgestellt. Alle von uns genutzten Serverstandorte für diese Kundenprojekte befinden sich ausschließlich in Deutschland.</p>
        <p>Der Einsatz der Hetzner Online GmbH für unsere Kundenprojekte erfolgt zum Zwecke der Vertragserfüllung gegenüber unseren Kunden (Art. 6 Abs. 1 lit. b DSGVO) und im Interesse einer sicheren und zuverlässigen Bereitstellung der von uns angebotenen Server-Infrastrukturen durch einen professionellen Anbieter.</p>
        <p>Wir setzen folgenden Dienstleister für das Hosting von Kunden-Servern ein:</p>
        <p>
          <strong>Hetzner Online GmbH</strong><br>
          Industriestr. 25<br>
          91710 Gunzenhausen<br>
          Deutschland
        </p>
        <p>
          Datenschutzerklärung von Hetzner: <a href="https://www.hetzner.com/de/legal/privacy-policy" target="_blank" rel="noopener noreferrer">https://www.hetzner.com/de/legal/privacy-policy</a>
        </p>
        <p><strong>Hinweis:</strong> Wir haben mit der Hetzner Online GmbH entsprechende Auftragsverarbeitungsverträge (AVV) gemäß Art. 28 DSGVO abgeschlossen, soweit dies für die Bereitstellung unserer Dienstleistungen erforderlich ist.</p>

        <h3>3. Datenerfassung auf unserer Website</h3>
        <h4>Cookies</h4>
        <p>Unsere Internetseiten verwenden so genannte „Cookies“. Cookies sind kleine Textdateien, die auf Ihrem Endgerät keinen Schaden anrichten und von Ihrem Browser gespeichert werden. Sie dienen dazu, unser Angebot nutzerfreundlicher, effektiver und sicherer zu machen. Cookies sind kleine Textdateien, die auf Ihrem Rechner abgelegt werden und die Ihr Browser speichert.</p>
        <p>Die meisten der von uns verwendeten Cookies sind so genannte „Session-Cookies“. Sie werden nach Ende Ihres Besuchs automatisch gelöscht. Andere Cookies bleiben auf Ihrem Endgerät gespeichert, bis Sie diese löschen. Diese Cookies ermöglichen es uns, Ihren Browser beim nächsten Besuch wiederzuerkennen.</p>
        <p>Cookies, die zur Durchführung des elektronischen Kommunikationsvorgangs oder zur Bereitstellung bestimmter, von Ihnen ausdrücklich gewünschter Funktionen erforderlich sind (&bdquo;technisch notwendige Cookies&ldquo;), werden auf Grundlage von Art. 6 Abs. 1 lit. f DSGVO verarbeitet und nach § 25 Abs. 2 TDDDG auf Ihrem Endgerät gespeichert/ausgelesen. Der Websitebetreiber hat ein berechtigtes Interesse an der technisch fehlerfreien und optimierten Bereitstellung seiner Dienste. Soweit wir darüber hinaus Cookies oder vergleichbare Technologien einsetzen, die nicht technisch erforderlich sind (z.&nbsp;B. zur Reichweitenmessung/Analyse), erfolgt dies nur auf Grundlage Ihrer Einwilligung (Art. 6 Abs. 1 lit. a DSGVO i.&nbsp;V.&nbsp;m. § 25 Abs. 1 TDDDG); die Einwilligung ist jederzeit mit Wirkung für die Zukunft widerrufbar.</p>
        <p>Sie können Ihren Browser so einstellen, dass Sie über das Setzen von Cookies informiert werden und Cookies nur im Einzelfall erlauben, die Annahme von Cookies für bestimmte Fälle oder generell ausschließen sowie das automatische Löschen der Cookies beim Schließen des Browsers aktivieren. Bei der Deaktivierung von Cookies kann die Funktionalität dieser Website eingeschränkt sein.</p>

        <h4>Server-Log-Dateien</h4>
        <p>Der Provider der Seiten erhebt und speichert automatisch Informationen in so genannten Server-Log-Dateien, die Ihr Browser automatisch an uns übermittelt. Dies sind:</p>
        <ul>
          <li>Browsertyp und Browserversion</li>
          <li>verwendetes Betriebssystem</li>
          <li>Referrer URL</li>
          <li>Hostname des zugreifenden Rechners</li>
          <li>Uhrzeit der Serveranfrage</li>
          <li>IP-Adresse</li>
        </ul>
        <p>Eine Zusammenführung dieser Daten mit anderen Datenquellen wird nicht vorgenommen.</p>
        <p>Die Erfassung dieser Daten erfolgt auf Grundlage von Art. 6 Abs. 1 lit. f DSGVO. Der Websitebetreiber hat ein berechtigtes Interesse an der technisch fehlerfreien Darstellung und der Optimierung seiner Website, hierzu müssen die Server-Log-Files erfasst werden.</p>

        <h4>Kontaktformular</h4>
        <p>Wenn Sie uns per Kontaktformular Anfragen zukommen lassen, werden Ihre Angaben aus dem Anfrageformular inklusive der von Ihnen dort angegebenen Kontaktdaten zwecks Bearbeitung der Anfrage und für den Fall von Anschlussfragen bei uns gespeichert. Diese Daten geben wir nicht ohne Ihre Einwilligung weiter.</p>
        <p>Die Verarbeitung dieser Daten erfolgt auf Grundlage von Art. 6 Abs. 1 lit. b DSGVO, sofern Ihre Anfrage mit der Erfüllung eines Vertrags zusammenhängt oder zur Durchführung vorvertraglicher Maßnahmen erforderlich ist. In allen übrigen Fällen beruht die Verarbeitung auf Ihrer Einwilligung (Art. 6 Abs. 1 lit. a DSGVO) oder auf unserem berechtigten Interesse (Art. 6 Abs. 1 lit. f DSGVO), da wir ein berechtigtes Interesse an der effektiven Bearbeitung der an uns gerichteten Anfragen haben.</p>
        <p>Die von Ihnen im Kontaktformular eingegebenen Daten verbleiben bei uns, bis Sie uns zur Löschung auffordern, Ihre Einwilligung zur Speicherung widerrufen oder der Zweck für die Datenspeicherung entfällt (z.B. nach abgeschlossener Bearbeitung Ihrer Anfrage). Zwingende gesetzliche Bestimmungen, insbesondere Aufbewahrungsfristen, bleiben unberührt.</p>

        <h3>4. Plugins und Tools</h3>
        <h4>Google Fonts (lokales Hosting)</h4>
        <p>Diese Seite nutzt zur einheitlichen Darstellung von Schriftarten sogenannte Google Fonts, die von Google bereitgestellt werden. Diese Google Fonts sind lokal installiert. Es findet keine Verbindung zu Servern von Google statt.</p>
        <p>Weitere Informationen zu Google Fonts finden Sie unter <a href="https://developers.google.com/fonts/faq" target="_blank" rel="noopener noreferrer">https://developers.google.com/fonts/faq</a> und in der Datenschutzerklärung von Google: <a href="https://policies.google.com/privacy?hl=de" target="_blank" rel="noopener noreferrer">https://policies.google.com/privacy?hl=de</a>.</p>

        <h3>5. Ihre Rechte</h3>
        <p>Sie haben das Recht, Auskunft über die von uns verarbeiteten personenbezogenen Daten zu verlangen. Insbesondere können Sie Auskunft über die Verarbeitungszwecke, die Kategorie der personenbezogenen Daten, die Kategorien von Empfängern, gegenüber denen Ihre Daten offengelegt wurden oder werden, die geplante Speicherdauer, das Bestehen eines Rechts auf Berichtigung, Löschung, Einschränkung der Verarbeitung oder Widerspruch, das Bestehen eines Beschwerderechts, die Herkunft ihrer Daten, sofern diese nicht bei uns erhoben wurden, sowie über das Bestehen einer automatisierten Entscheidungsfindung einschließlich Profiling und ggf. aussagekräftigen Informationen zu deren Einzelheiten verlangen.</p>
        <p>Sie haben das Recht, die unverzügliche Berichtigung unrichtiger oder Vervollständigung Ihrer bei uns gespeicherten personenbezogenen Daten zu verlangen.</p>
        <p>Sie haben das Recht, die Löschung Ihrer bei uns gespeicherten personenbezogenen Daten zu verlangen, soweit nicht die Verarbeitung zur Ausübung des Rechts auf freie Meinungsäußerung und Information, zur Erfüllung einer rechtlichen Verpflichtung, aus Gründen des öffentlichen Interesses oder zur Geltendmachung, Ausübung oder Verteidigung von Rechtsansprüchen erforderlich ist.</p>
        <p>Sie haben das Recht, die Einschränkung der Verarbeitung Ihrer personenbezogenen Daten zu verlangen, soweit die Richtigkeit der Daten von Ihnen bestritten wird, die Verarbeitung unrechtmäßig ist, Sie aber deren Löschung ablehnen und wir die Daten nicht mehr benötigen, Sie jedoch diese zur Geltendmachung, Ausübung oder Verteidigung von Rechtsansprüchen benötigen oder Sie gemäß Art. 21 DSGVO Widerspruch gegen die Verarbeitung eingelegt haben.</p>
        <p>Sie haben das Recht, Ihre personenbezogenen Daten, die Sie uns bereitgestellt haben, in einem strukturierten, gängigen und maschinenlesbaren Format zu erhalten oder die Übermittlung an einen anderen Verantwortlichen zu verlangen.</p>
        <p>Sie haben das Recht, eine einmal erteilte Einwilligung jederzeit uns gegenüber zu widerrufen. Dies hat zur Folge, dass wir die Datenverarbeitung, die auf dieser Einwilligung beruhte, für die Zukunft nicht mehr fortführen dürfen.</p>
        <p>Sie haben das Recht, sich bei einer Aufsichtsbehörde zu beschweren. In der Regel können Sie sich hierfür an die Aufsichtsbehörde Ihres üblichen Aufenthaltsortes oder Arbeitsplatzes oder unseres Unternehmenssitzes wenden.</p>

        <h3>6. Widerspruchsrecht</h3>
        <p>Sofern Ihre personenbezogenen Daten auf Grundlage von berechtigten Interessen gemäß Art. 6 Abs. 1 lit. f DSGVO verarbeitet werden, haben Sie das Recht, gemäß Art. 21 DSGVO Widerspruch gegen die Verarbeitung Ihrer personenbezogenen Daten einzulegen, soweit dafür Gründe vorliegen, die sich aus Ihrer besonderen Situation ergeben oder sich der Widerspruch gegen Direktwerbung richtet. Im letzteren Fall haben Sie ein generelles Widerspruchsrecht, das ohne Angabe einer besonderen Situation von uns umgesetzt wird.</p>
        <p>Möchten Sie von Ihrem Widerrufs- oder Widerspruchsrecht Gebrauch machen, genügt eine E-Mail an die im Impressum angegebene E-Mail-Adresse.</p>
        <p><em>Stand: 25. Februar 2026</em></p>
      </div>
    </section>

    <section class="section cta">
      <div class="inner">
        <span class="eyebrow">Rückfragen</span>
        <h3>Etwas unklar geblieben?</h3>
        <p>Dann klären wir das lieber direkt, statt dass man sich durch Rechtsdeutsch mit Leselupe kämpfen muss.</p>
        <div class="cta-actions">
          <a class="btn-primary" href="/kontakt.php">Kontakt aufnehmen</a>
          <a class="btn-secondary" href="/index.php">Zur Startseite</a>
        </div>
      </div>
    </section>

<?php helsystem_render_page_end(); ?>
