<?php
// Rechnungszugriff: Filesystem utilities for invoice folders

function getInvoiceBaseDir(): string {
    $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    if ($docRoot === '') {
        // CLI-Fallback: gehe zwei Ebenen über /ts hinaus (Projektwurzel)
        $docRoot = dirname(__DIR__, 2);
    }
    return rtrim($docRoot, '/') . '/rechnungen/';
}

function safeCustomerFolder(string $kundennummer): string {
    return getInvoiceBaseDir() . $kundennummer . '/';
}

function ensureInvoiceFolder(string $kundennummer): array {
    $base = getInvoiceBaseDir();
    if (!is_dir($base)) {
        mkdir($base, 0750, true);
    }
    $dir = safeCustomerFolder($kundennummer);
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    if (!file_exists($dir . '.htaccess')) {
        file_put_contents($dir . '.htaccess', "Options -Indexes\n");
    }
    if (!file_exists($dir . 'index.php')) {
        file_put_contents($dir . 'index.php', "<?php http_response_code(403); exit; ?>");
    }
    if (!is_dir($dir . 'trash')) {
        mkdir($dir . 'trash', 0750, true);
    }
    return ['ok' => true, 'dir' => $dir];
}

// Rechnungszugriff: Erstellungsdatum aus PDF lesen
function getPdfCreationTimestamp(string $file): ?int {
    $content = @file_get_contents($file);
    if (!$content) {
        return null;
    }

    if (preg_match('/\/CreationDate\s*\(D:(\d{14})/', $content, $m)) {
        $dt = DateTime::createFromFormat('YmdHis', $m[1]);
        if ($dt !== false) {
            return $dt->getTimestamp();
        }
    }

    if (preg_match('/<xmp:CreateDate>([^<]+)<\/xmp:CreateDate>/i', $content, $m) ||
        preg_match('/<pdf:CreationDate>([^<]+)<\/pdf:CreationDate>/i', $content, $m)) {
        $ts = strtotime($m[1]);
        if ($ts !== false) {
            return $ts;
        }
    }

    return null;
}

function listPdfFiles(string $kundennummer): array {
    $dir = safeCustomerFolder($kundennummer);
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '*.pdf');
    $out = [];
    foreach ($files as $f) {
        $created = getPdfCreationTimestamp($f);
        $out[] = [
            'name' => basename($f),
            'created' => $created ?? filemtime($f),
        ];
    }
    usort($out, function ($a, $b) {
        return $b['created'] <=> $a['created'];
    });
    return $out;
}
