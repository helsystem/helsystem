<?php
declare(strict_types=1);

function helsystem_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function helsystem_render_shared_font_head(bool $includeMaterialSymbols = false): string
{
    $html = [];
    $html[] = '<link rel="preconnect" href="https://fonts.googleapis.com">';
    $html[] = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    $html[] = '<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@500;700&family=Ubuntu:wght@300;400;500;700&display=swap" rel="stylesheet">';

    if ($includeMaterialSymbols) {
        $html[] = '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0">';
    }

    return implode("\n  ", $html);
}

function helsystem_render_page_start(string $pageTitle, string $bodyClass = '', ?string $activeNav = null): void
{
    $title = helsystem_escape($pageTitle);
    $fullBodyClass = trim('site-shell ' . $bodyClass);
    $bodyClassAttr = ' class="' . helsystem_escape($fullBodyClass) . '"';
    $navHtml = helsystem_render_main_nav($activeNav, true);
    $sharedFontHead = helsystem_render_shared_font_head();

    echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>{$title}</title>
  {$sharedFontHead}

  <style>
    :root {
      --bg: #07090f;
      --bg-2: #0d1119;
      --panel: rgba(14, 16, 24, 0.9);
      --panel-2: rgba(19, 23, 34, 0.94);
      --line: rgba(255, 196, 0, 0.18);
      --line-strong: rgba(255, 196, 0, 0.3);
      --yellow: #ffd43b;
      --amber: #ffb703;
      --orange: #ff7b00;
      --red: #ff4d6d;
      --cyan: #00e5ff;
      --text: #f8fafc;
      --muted: #b7c2d0;
      --steel: #94a3b8;
      --shadow: 0 28px 80px rgba(0, 0, 0, 0.42);
      --radius-lg: 24px;
      --radius-md: 18px;
      --radius-sm: 14px;
      --wrap: min(1440px, calc(100% - 40px));
    }

    * { box-sizing: border-box; }
    html, body { min-height: 100%; }

    body {
      margin: 0;
      font-family: "Ubuntu", sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at 18% 18%, rgba(255, 179, 0, 0.16), transparent 22%),
        radial-gradient(circle at 82% 12%, rgba(255, 77, 109, 0.14), transparent 26%),
        radial-gradient(circle at 50% 80%, rgba(0, 229, 255, 0.08), transparent 24%),
        linear-gradient(160deg, #05070d 0%, #090c14 42%, #0d1119 100%);
      overflow-x: hidden;
      line-height: 1.65;
      position: relative;
    }

    body::before {
      content: "";
      position: fixed;
      inset: 0;
      pointer-events: none;
      background:
        repeating-linear-gradient(to bottom, rgba(255,255,255,.022) 0 1px, transparent 1px 4px),
        linear-gradient(90deg, rgba(255,200,0,.02), transparent 18%, transparent 82%, rgba(0,229,255,.025));
      opacity: .22;
      mix-blend-mode: screen;
    }

    body::after {
      content: "";
      position: fixed;
      inset: 0;
      pointer-events: none;
      background: radial-gradient(circle at center, transparent 55%, rgba(0, 0, 0, .25) 100%);
    }

    a {
      color: inherit;
      text-decoration: none;
    }

    img {
      max-width: 100%;
      display: block;
    }

    .wrap {
      width: var(--wrap);
      margin: 0 auto;
      position: relative;
      z-index: 1;
    }

    .topbar {
      padding: 28px 0 16px;
      position: relative;
      z-index: 5;
    }

    .topbar-inner,
    .card,
    .tile,
    .info-card,
    .download-card,
    .legal-section {
      position: relative;
      overflow: hidden;
      background: linear-gradient(180deg, rgba(17, 20, 30, 0.96), rgba(10, 12, 20, 0.92));
      border: 1px solid var(--line);
      box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, var(--shadow);
      backdrop-filter: blur(14px);
    }

    .topbar-inner::before,
    .card::before,
    .tile::before,
    .info-card::before,
    .download-card::before,
    .legal-section::before {
      content: "";
      position: absolute;
      inset: 0;
      pointer-events: none;
      background: linear-gradient(135deg, rgba(255,255,255,.03), transparent 34%, transparent 70%, rgba(0,229,255,.035));
    }

    .topbar-inner {
      display: grid;
      grid-template-columns: auto minmax(0, 1fr);
      gap: 18px;
      align-items: center;
      padding: 18px 22px;
      clip-path: polygon(0 0, 98% 0, 100% 22%, 100% 100%, 2% 100%, 0 78%);
    }

    .brand {
      display: inline-flex;
      align-items: center;
      gap: 14px;
      min-width: 0;
      color: var(--text);
    }

    .brand-icon {
      width: 48px;
      height: 48px;
      padding: 10px;
      border-radius: 14px;
      color: var(--yellow);
      background: linear-gradient(180deg, rgba(255, 196, 0, 0.16), rgba(255, 123, 0, 0.08));
      box-shadow: 0 0 14px rgba(255, 212, 59, 0.3);
      flex-shrink: 0;
    }

    .brand-label {
      display: flex;
      flex-direction: column;
      line-height: 1;
      min-width: 0;
    }

    .brand-title {
      display: inline-flex;
      align-items: baseline;
      gap: 4px;
      font-family: "Orbitron", sans-serif;
      text-transform: uppercase;
      letter-spacing: .09em;
      font-size: clamp(1.05rem, 1.8vw, 1.35rem);
    }

    .brand-title .word-hel {
      color: var(--text);
    }

    .brand-title .word-system {
      color: var(--yellow);
      text-shadow: 0 0 7px rgba(255, 212, 59, .92), 0 0 20px rgba(255, 123, 0, .35);
    }

    .brand small {
      margin-top: 7px;
      font-size: .76rem;
      letter-spacing: .16em;
      text-transform: uppercase;
      color: var(--muted);
    }

    .main-nav {
      min-width: 0;
      display: flex;
      justify-content: flex-end;
    }

    .main-nav-list {
      margin: 0;
      padding: 0;
      list-style: none;
      display: flex;
      justify-content: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .nav-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 11px 16px;
      min-width: 132px;
      text-transform: uppercase;
      letter-spacing: .08em;
      font-size: .82rem;
      font-weight: 500;
      color: var(--muted);
      background: rgba(255,255,255,.015);
      border: 1px solid rgba(255,255,255,.05);
      clip-path: polygon(0 0, 92% 0, 100% 35%, 100% 100%, 8% 100%, 0 65%);
      transition: color .18s ease, border-color .18s ease, background .18s ease, transform .18s ease, box-shadow .18s ease;
    }

    .nav-link:hover,
    .nav-link:focus-visible {
      color: var(--text);
      border-color: rgba(255, 196, 0, 0.22);
      background: rgba(255, 183, 3, 0.06);
      transform: translateY(-1px);
      box-shadow: 0 12px 22px rgba(255, 123, 0, 0.16);
    }

    .nav-link.is-active {
      border-color: var(--line-strong);
      box-shadow: 0 0 18px rgba(255, 123, 0, 0.16);
    }

    .nav-link--home:hover,
    .nav-link--home:focus-visible,
    .nav-link--home.is-active {
      color: var(--yellow);
      border-color: rgba(255, 196, 0, 0.26);
      background: rgba(255, 183, 3, 0.08);
      box-shadow: 0 12px 22px rgba(255, 123, 0, 0.16);
    }

    .nav-link--leistungen:hover,
    .nav-link--leistungen:focus-visible,
    .nav-link--leistungen.is-active {
      color: #7dd3fc;
      border-color: rgba(125, 211, 252, 0.28);
      background: rgba(14, 165, 233, 0.08);
      box-shadow: 0 12px 22px rgba(14, 165, 233, 0.16);
    }

    .nav-link--downloads:hover,
    .nav-link--downloads:focus-visible,
    .nav-link--downloads.is-active {
      color: #fb7185;
      border-color: rgba(251, 113, 133, 0.28);
      background: rgba(251, 113, 133, 0.08);
      box-shadow: 0 12px 22px rgba(225, 29, 72, 0.16);
    }

    .nav-link--kontakt:hover,
    .nav-link--kontakt:focus-visible,
    .nav-link--kontakt.is-active {
      color: #c084fc;
      border-color: rgba(192, 132, 252, 0.28);
      background: rgba(168, 85, 247, 0.08);
      box-shadow: 0 12px 22px rgba(147, 51, 234, 0.16);
    }

    .nav-link--ticketsystem:hover,
    .nav-link--ticketsystem:focus-visible,
    .nav-link--ticketsystem.is-active {
      color: #34d399;
      border-color: rgba(52, 211, 153, 0.28);
      background: rgba(16, 185, 129, 0.08);
      box-shadow: 0 12px 22px rgba(5, 150, 105, 0.16);
    }

    .nav-link--login:hover,
    .nav-link--login:focus-visible,
    .nav-link--login.is-active {
      color: var(--cyan);
      border-color: rgba(0, 229, 255, 0.28);
      background: rgba(0, 229, 255, 0.08);
      box-shadow: 0 12px 22px rgba(0, 229, 255, 0.14);
    }

    main.wrap {
      padding-bottom: 36px;
    }

    .hero,
    .section,
    .cta {
      clip-path: polygon(0 0, 98% 0, 100% 14%, 100% 100%, 2% 100%, 0 86%);
    }

    .hero {
      margin-top: 12px;
    }

    .section {
      margin-top: 22px;
    }

    .hero .inner,
    .section .inner,
    .cta .inner {
      position: relative;
      z-index: 1;
      padding: 30px;
    }

    .hero .inner {
      padding: 36px 34px;
    }

    .eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 14px;
      color: var(--cyan);
      font-size: .76rem;
      font-weight: 500;
      letter-spacing: .16em;
      text-transform: uppercase;
      text-shadow: 0 0 10px rgba(0, 229, 255, .55);
    }

    .eyebrow::before {
      content: "";
      width: 36px;
      height: 1px;
      background: linear-gradient(90deg, rgba(0, 229, 255, 0), rgba(0, 229, 255, .9));
    }

    h1,
    h2,
    h3,
    h4 {
      margin: 0;
      color: var(--text);
    }

    h1,
    h2 {
      font-family: "Orbitron", sans-serif;
      text-transform: uppercase;
      letter-spacing: .05em;
    }

    .hero h1 {
      font-size: clamp(2rem, 4vw, 3.5rem);
      color: var(--yellow);
      line-height: 1.08;
      text-shadow: 0 0 8px rgba(255, 212, 59, .85), 0 0 22px rgba(255, 123, 0, .35);
      max-width: 14ch;
    }

    .hero p,
    .section p,
    .section li,
    .cta p,
    .download-card li,
    .legal-section li,
    .legal-section p {
      color: var(--muted);
    }

    .hero p {
      margin: 0;
      max-width: 66ch;
      font-size: 1.02rem;
    }

    .hero-note {
      margin-top: 14px;
      color: #d4dde8;
    }

    .hero-grid,
    .split-grid,
    .contact-layout,
    .detail-grid {
      display: grid;
      gap: 22px;
    }

    .hero-grid {
      grid-template-columns: minmax(0, 1.2fr) minmax(280px, .8fr);
      align-items: stretch;
    }

    .hero-copy {
      display: flex;
      flex-direction: column;
      gap: 16px;
      justify-content: center;
    }

    .hero-side,
    .signal-stack,
    .detail-stack {
      display: grid;
      gap: 14px;
    }

    .signal-card,
    .detail-card,
    .bullet-panel {
      position: relative;
      padding: 18px 18px 16px;
      border: 1px solid rgba(255,255,255,.06);
      background: linear-gradient(180deg, rgba(21, 25, 37, .96), rgba(11, 14, 22, .88));
      clip-path: polygon(0 0, 94% 0, 100% 20%, 100% 100%, 6% 100%, 0 80%);
      overflow: hidden;
    }

    .signal-card::before,
    .detail-card::before,
    .bullet-panel::before {
      content: "";
      position: absolute;
      inset: 0;
      pointer-events: none;
      background: linear-gradient(135deg, rgba(255,255,255,.03), transparent 42%, transparent 75%, rgba(255,255,255,.02));
    }

    .signal-card.accent-yellow { box-shadow: inset 0 0 0 1px rgba(255, 212, 59, .03), 0 0 20px rgba(255, 183, 3, .08); }
    .signal-card.accent-cyan { box-shadow: inset 0 0 0 1px rgba(0, 229, 255, .03), 0 0 20px rgba(0, 229, 255, .08); }
    .signal-card.accent-red { box-shadow: inset 0 0 0 1px rgba(255, 77, 109, .03), 0 0 20px rgba(255, 77, 109, .08); }

    .signal-label,
    .detail-kicker {
      display: inline-block;
      margin-bottom: 10px;
      font-size: .72rem;
      letter-spacing: .12em;
      text-transform: uppercase;
      color: var(--steel);
    }

    .signal-value {
      display: block;
      font-family: "Orbitron", sans-serif;
      font-size: 1.1rem;
      letter-spacing: .04em;
      color: var(--text);
      margin-bottom: 6px;
    }

    .signal-card.accent-yellow .signal-value { color: var(--yellow); }
    .signal-card.accent-cyan .signal-value { color: var(--cyan); }
    .signal-card.accent-red .signal-value { color: var(--red); }

    .signal-card p,
    .detail-card p,
    .bullet-panel p {
      margin: 0;
      font-size: .95rem;
    }

    .hero-actions,
    .cta-actions,
    .download-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: center;
    }

    .btn-primary,
    .btn-secondary,
    .download-actions a {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      min-height: 46px;
      padding: 12px 20px;
      border: 1px solid transparent;
      font-size: .85rem;
      font-weight: 500;
      letter-spacing: .12em;
      text-transform: uppercase;
      clip-path: polygon(0 0, 95% 0, 100% 34%, 100% 100%, 5% 100%, 0 66%);
      transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease, background .18s ease, color .18s ease;
    }

    .btn-primary {
      color: #11131a;
      background: linear-gradient(90deg, rgba(255, 212, 59, .98), rgba(255, 123, 0, .88));
      box-shadow: 0 18px 32px rgba(255, 123, 0, .24);
    }

    .btn-secondary,
    .download-actions a {
      color: var(--cyan);
      background: linear-gradient(180deg, rgba(0, 229, 255, .08), rgba(18, 22, 32, .92));
      border-color: rgba(0, 229, 255, .18);
    }

    .btn-primary:hover,
    .btn-primary:focus-visible,
    .btn-secondary:hover,
    .btn-secondary:focus-visible,
    .download-actions a:hover,
    .download-actions a:focus-visible {
      transform: translateY(-1px);
    }

    .btn-primary:hover,
    .btn-primary:focus-visible {
      box-shadow: 0 24px 40px rgba(255, 123, 0, .32);
    }

    .btn-secondary:hover,
    .btn-secondary:focus-visible,
    .download-actions a:hover,
    .download-actions a:focus-visible {
      border-color: rgba(0, 229, 255, .34);
      box-shadow: 0 18px 30px rgba(0, 229, 255, .16);
    }

    .section-header {
      display: flex;
      flex-direction: column;
      gap: 10px;
      margin-bottom: 22px;
      max-width: 78ch;
    }

    .section h2,
    .cta h3,
    .legal-section h2 {
      font-size: clamp(1.3rem, 2.6vw, 2rem);
      color: var(--orange);
      text-shadow: 0 0 8px rgba(255, 123, 0, .35);
    }

    .section h3,
    .legal-section h3,
    .legal-section h4,
    .tile h3,
    .download-card h3,
    .info-card strong,
    .detail-card h3 {
      color: var(--text);
    }

    .split-grid,
    .detail-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
      align-items: start;
    }

    .copy-block {
      display: grid;
      gap: 14px;
    }

    .copy-block p {
      margin: 0;
    }

    .bullet-list,
    .detail-card ul,
    .section ul,
    .download-card ul,
    .legal-section ul {
      margin: 0;
      padding-left: 18px;
      display: grid;
      gap: 8px;
    }

    .bullet-list li::marker,
    .detail-card li::marker,
    .section li::marker,
    .download-card li::marker,
    .legal-section li::marker {
      color: var(--amber);
    }

    .grid,
    .feature-grid,
    .info-grid,
    .download-grid {
      display: grid;
      gap: 16px;
    }

    .grid,
    .feature-grid {
      grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    }

    .tile,
    .download-card,
    .info-card {
      padding: 22px;
      clip-path: polygon(0 0, 96% 0, 100% 16%, 100% 100%, 4% 100%, 0 84%);
    }

    .tile h3,
    .download-card h3,
    .detail-card h3 {
      margin-bottom: 8px;
      font-size: 1.02rem;
    }

    .tile p,
    .download-card p,
    .info-card span,
    .info-card a {
      margin: 0;
      color: var(--muted);
    }

    .tile .tile-kicker,
    .info-card .tile-kicker {
      display: inline-block;
      margin-bottom: 10px;
      font-size: .72rem;
      letter-spacing: .12em;
      text-transform: uppercase;
      color: var(--cyan);
    }

    .info-grid {
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    }

    .info-card {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .info-card a {
      color: var(--yellow);
    }

    .info-card a:hover,
    .info-card a:focus-visible {
      color: #ffe27d;
    }

    .download-card {
      display: flex;
      flex-direction: column;
      gap: 14px;
      height: 100%;
    }

    .download-grid {
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      margin-top: 16px;
    }

    .download-card-header {
      display: flex;
      gap: 14px;
      align-items: flex-start;
    }

    .download-card-header svg {
      width: 28px;
      height: 28px;
      color: var(--cyan);
      flex-shrink: 0;
    }

    .download-actions {
      margin-top: auto;
    }

    .legal-section {
      padding: 28px;
      clip-path: polygon(0 0, 98% 0, 100% 10%, 100% 100%, 2% 100%, 0 90%);
    }

    .legal-section > * + * {
      margin-top: 14px;
    }

    .cta {
      margin-top: 22px;
      background:
        radial-gradient(circle at 0 0, rgba(255, 183, 3, 0.14), transparent 36%),
        radial-gradient(circle at 100% 100%, rgba(0, 229, 255, 0.12), transparent 40%),
        linear-gradient(180deg, rgba(18, 23, 34, 0.96), rgba(10, 12, 20, 0.94));
    }

    .cta .inner {
      text-align: center;
      display: grid;
      gap: 14px;
      justify-items: center;
    }

    .cta p {
      margin: 0;
      max-width: 60ch;
    }

    footer {
      width: var(--wrap);
      margin: 0 auto 36px;
      padding: 22px 24px;
      background: linear-gradient(180deg, rgba(16, 19, 29, 0.96), rgba(10, 12, 20, 0.92));
      border: 1px solid var(--line);
      box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, var(--shadow);
      clip-path: polygon(0 0, 98% 0, 100% 28%, 100% 100%, 2% 100%, 0 72%);
      position: relative;
      z-index: 1;
    }

    .footer-top {
      padding-bottom: 10px;
      border-bottom: 1px solid rgba(255,255,255,.05);
    }

    .foot-links {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 12px;
      font-size: .9rem;
      color: var(--muted);
    }

    .foot-links a:hover,
    .foot-links a:focus-visible {
      color: var(--yellow);
    }

    .footer-bottom {
      padding-top: 12px;
      text-align: center;
      color: var(--steel);
      font-size: .82rem;
      letter-spacing: .08em;
      text-transform: uppercase;
    }

    @media (max-width: 1100px) {
      .topbar-inner {
        grid-template-columns: 1fr;
        align-items: start;
      }

      .main-nav {
        grid-column: 1 / -1;
        width: 100%;
      }

      .main-nav-list {
        justify-content: flex-start;
      }

      .hero-grid,
      .split-grid,
      .contact-layout,
      .detail-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 720px) {
      :root {
        --wrap: min(100%, calc(100% - 24px));
      }

      .topbar {
        padding-top: 12px;
      }

      .topbar-inner,
      .hero .inner,
      .section .inner,
      .cta .inner,
      .legal-section,
      footer {
        padding-left: 20px;
        padding-right: 20px;
      }

      .topbar-inner {
        grid-template-columns: 1fr;
        gap: 14px;
      }

      .brand {
        min-width: 0;
      }

      .main-nav {
        overflow-x: auto;
        padding-bottom: 2px;
        -webkit-overflow-scrolling: touch;
      }

      .main-nav-list {
        flex-wrap: nowrap;
        justify-content: flex-start;
        width: max-content;
        min-width: 100%;
      }

      .nav-link,
      .btn-primary,
      .btn-secondary,
      .download-actions a {
        width: 100%;
      }

      .nav-link {
        width: auto;
        min-width: max-content;
        flex: 0 0 auto;
      }

      .hero h1 {
        max-width: none;
      }

      .hero-actions,
      .cta-actions,
      .download-actions {
        flex-direction: column;
        align-items: stretch;
      }

      .tile,
      .download-card,
      .info-card,
      .signal-card,
      .detail-card,
      .bullet-panel {
        clip-path: none;
        border-radius: var(--radius-sm);
      }

      .hero,
      .section,
      .cta,
      .topbar-inner,
      footer,
      .legal-section {
        clip-path: none;
        border-radius: var(--radius-md);
      }
    }
  </style>
</head>
<body{$bodyClassAttr}>

  <div class="topbar">
    <div class="wrap topbar-inner">
      <div class="brand" aria-label="helsystem - IT Support">
        <svg class="brand-icon" viewBox="0 0 32 32" role="img" aria-hidden="true">
          <path d="M16 4 27 9v7c0 7.732-4.268 12-11 12S5 23.732 5 16V9z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"></path>
          <path d="m12.5 15.5 3 3 5-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"></path>
        </svg>
        <div class="brand-label">
          <span class="brand-title"><span class="word-hel">hel</span><span class="word-system">system</span></span>
          <small>IT Support</small>
        </div>
      </div>

      {$navHtml}
    </div>
  </div>

  <main class="wrap">
HTML;
}

function helsystem_render_main_nav(?string $active = null, bool $return = false)
{
    $links = [
        'home' => ['href' => '/index.php', 'label' => 'Home'],
        'leistungen' => ['href' => '/leistungen.php', 'label' => 'Leistungen'],
        'downloads' => ['href' => '/downloads.php', 'label' => 'Downloads'],
        'kontakt' => ['href' => '/kontakt.php', 'label' => 'Kontakt'],
        'ticketsystem' => ['href' => '/ts/index.php', 'label' => 'Ticketsystem'],
        'login' => ['href' => '/login.php', 'label' => 'Login'],
    ];

    ob_start();
    echo "      <nav class=\"main-nav\" aria-label=\"Hauptmenü\">\n";
    echo "        <ul class=\"main-nav-list\">\n";

    foreach ($links as $key => $link) {
        $isActive = $active !== null && $active === $key;
        $classes = 'nav-link nav-link--' . $key . ($isActive ? ' is-active' : '');
        $label = helsystem_escape($link['label']);
        $href = helsystem_escape($link['href']);
        $ariaCurrent = $isActive ? ' aria-current="page"' : '';

        echo '          <li><a class="' . $classes . '" href="' . $href . '"' . $ariaCurrent . '>' . $label . "</a></li>\n";
    }

    echo "        </ul>\n";
    echo "      </nav>\n";

    $navMarkup = ob_get_clean();

    if ($return) {
        return $navMarkup;
    }

    echo $navMarkup;
}

function helsystem_render_page_end(): void
{
    $year = date('Y');

    echo <<<HTML
  </main>

  <footer>
    <div class="footer-top">
      <div class="foot-links">
        <a href="/dsgvo-impressum.php#impressum">Impressum</a>
        <span>·</span>
        <a href="/dsgvo-impressum.php#datenschutz">Datenschutz</a>
        <span>·</span>
        <a href="/leistungen.php">Leistungen</a>
        <span>·</span>
        <a href="/ts/index.php">Ticketsystem</a>
      </div>
    </div>
    <div class="footer-bottom">
      © {$year} helsystem IT Support
    </div>
  </footer>

</body>
</html>
HTML;
}
