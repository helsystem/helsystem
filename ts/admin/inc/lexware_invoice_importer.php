<?php

require_once __DIR__ . '/../../inc/lexware.php';
require_once __DIR__ . '/../../inc/invoices_fs.php';

class LexwareInvoiceImporter
{
    private PDO $pdo;
    private string $baseUrl = 'https://api.lexoffice.io/v1';
    private string $apiKey;
    private array $log = [];
    private array $errors = [];
    private int $downloaded = 0;
    private int $skipped = 0;
    private int $checked = 0;
    private int $draftWithoutPdf = 0;
    private int $withoutPdf = 0;
    /** @var array<string, bool> */
    private array $draftInvoiceIds = [];
    /** @var array<string, string|null> */
    private array $contactNumberCache = [];

    public function __construct(PDO $pdo)
    {
        if (!defined('LEXWARE_API_KEY')) {
            throw new RuntimeException('LEXWARE_API_KEY ist nicht definiert.');
        }
        $this->pdo = $pdo;
        $this->apiKey = LEXWARE_API_KEY;
        if (defined('LEXWARE_API_BASE') && is_string(LEXWARE_API_BASE) && trim(LEXWARE_API_BASE) !== '') {
            $this->baseUrl = rtrim((string) LEXWARE_API_BASE, '/');
        }
        ensureLexwareCustomerColumn($this->pdo);
        ensureLexwareSyncStateTable($this->pdo);
    }

    public function run(?DateTimeImmutable $since = null): array
    {
        $startedAt = new DateTimeImmutable('now');
        if ($since === null) {
            $last = getLexwareSyncState($this->pdo, 'last_invoice_import');
            $since = $last ? new DateTimeImmutable($last) : new DateTimeImmutable('-90 days');
        }

        $customerMap = getLexwareCustomerMap($this->pdo);
        if (!$customerMap) {
            throw new RuntimeException('Es ist keine Kundennummer hinterlegt. Bitte mindestens einem Kunden eine Kundennummer zuweisen.');
        }

        $invoiceIds = $this->collectInvoiceIds($since);
        foreach ($invoiceIds as $invoiceId) {
            $this->processInvoice($invoiceId, $customerMap);
        }

        $finishedAt = new DateTimeImmutable('now');
        setLexwareSyncState($this->pdo, 'last_invoice_import', $finishedAt->format(DateTimeInterface::ATOM));

        return [
            'status' => empty($this->errors) ? 'ok' : 'partial',
            'checked' => $this->checked,
            'downloaded' => $this->downloaded,
            'skipped' => $this->skipped,
            'draftWithoutPdf' => $this->draftWithoutPdf,
            'withoutPdf' => $this->withoutPdf,
            'errors' => $this->errors,
            'log' => $this->log,
            'startedAt' => $startedAt->format(DateTimeInterface::ATOM),
            'finishedAt' => $finishedAt->format(DateTimeInterface::ATOM),
            'since' => $since->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * Einige Lexoffice-Accounts liefern 404 auf /invoices (Liste).
     * In dem Fall auf /voucherlist?voucherType=invoice zurückfallen.
     *
     * @return array<int, string>
     */
    private function collectInvoiceIds(DateTimeImmutable $since): array
    {
        $ids = [];
        $page = 0;
        $size = 50;
        $hasMore = true;

        while ($hasMore) {
            $query = [
                'page' => $page,
                'size' => $size,
                'sort' => 'updatedDate,asc',
                'updatedDate' => $since->format('c'),
            ];

            $response = $this->requestJson('/invoices', $query);
            if ($response === null && $this->lastErrorWasNotFound('/invoices')) {
                $fallbackIds = $this->collectInvoiceIdsViaVoucherList($size);
                if ($fallbackIds) {
                    if ($this->lastErrorWasNotFound('/invoices')) {
                        array_pop($this->errors);
                    }
                    $this->log[] = 'Invoice-Liste über /voucherlist geladen (Fallback).';
                }
                return $fallbackIds;
            }

            if ($response === null) {
                break;
            }

            $content = $response['content'] ?? [];
            foreach ($content as $item) {
                $invoiceId = $this->extractInvoiceIdFromSummary($item);
                if ($invoiceId !== null) {
                    $ids[$invoiceId] = $invoiceId;
                }
            }

            if (array_key_exists('last', $response)) {
                $hasMore = !((bool) $response['last']);
            } elseif (isset($response['totalPages'])) {
                $hasMore = ($page + 1) < (int) $response['totalPages'];
            } elseif (isset($response['total']) && isset($response['size'])) {
                $hasMore = (($page + 1) * (int) $response['size']) < (int) $response['total'];
            } else {
                $hasMore = count($content) === $size;
            }

            $page++;
        }

        return array_values($ids);
    }

    /**
     * @return array<int,string>
     */
    private function collectInvoiceIdsViaVoucherList(int $size = 50): array
    {
        $ids = [];
        $statuses = ['open', 'paid', 'draft'];
        $types = ['invoice', 'salesinvoice'];

        foreach ($types as $type) {
            foreach ($statuses as $status) {
                $page = 0;
                $hasMore = true;

                while ($hasMore) {
                    $response = $this->loadVoucherListPage($page, $size, $type, $status);
                    if ($response === null) {
                        break;
                    }

                    $content = $response['content'] ?? [];
                    foreach ($content as $item) {
                        $invoiceId = $this->extractInvoiceIdFromSummary($item);
                        if ($invoiceId !== null) {
                            $ids[$invoiceId] = $invoiceId;
                            if ($status === 'draft') {
                                $this->draftInvoiceIds[$invoiceId] = true;
                            }
                        }
                    }

                    if (array_key_exists('last', $response)) {
                        $hasMore = !((bool) $response['last']);
                    } elseif (isset($response['totalPages'])) {
                        $hasMore = ($page + 1) < (int) $response['totalPages'];
                    } elseif (isset($response['total']) && isset($response['size'])) {
                        $hasMore = (($page + 1) * (int) $response['size']) < (int) $response['total'];
                    } else {
                        $hasMore = count($content) === $size;
                    }

                    $page++;
                }
            }
        }

        return array_values($ids);
    }

    private function loadVoucherListPage(int $page, int $size, string $voucherType, string $voucherStatus): ?array
    {
        $path = '/voucherlist';
        $query = [
            'page' => $page,
            'size' => $size,
            'voucherType' => $voucherType,
            'voucherStatus' => $voucherStatus,
        ];

        $response = $this->requestJson($path, $query);
        if ($response !== null) {
            $this->log[] = sprintf('Fallback erfolgreich: %s?%s', $path, http_build_query($query));
            return $response;
        }

        return null;
    }

    private function extractInvoiceIdFromSummary($item): ?string
    {
        if (!is_array($item)) {
            return null;
        }

        $candidates = [
            $item['id'] ?? null,
            $item['voucherId'] ?? null,
            $item['voucher']['id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    private function lastErrorWasNotFound(string $path): bool
    {
        $last = end($this->errors);
        if (!is_string($last)) {
            return false;
        }

        return str_contains($last, sprintf('Lexware API Fehler (%s): 404', $path));
    }

    private function processInvoice(string $invoiceId, array $customerMap): void
    {
        $detail = $this->loadInvoiceDetail($invoiceId);
        if ($detail === null) {
            $this->errors[] = "Rechnung $invoiceId konnte nicht geladen werden.";
            return;
        }

        $this->checked++;

        $customerNumber = $this->resolveCustomerNumber($detail, $customerMap);
        if (!$customerNumber) {
            $customerHint = $this->extractCustomerHint($detail);
            $suffix = $customerHint !== '' ? ' (' . $customerHint . ')' : '';
            $this->errors[] = "Rechnung $invoiceId ohne Kundennummer übersprungen$suffix.";
            return;
        }

        $customerNumber = (string)$customerNumber;
        $customer = $customerMap[$customerNumber] ?? null;
        if (!$customer) {
            $this->errors[] = sprintf('Lexware-Kundennummer %s ist im Portal nicht hinterlegt. Rechnung %s übersprungen.', $customerNumber, $detail['voucherNumber'] ?? $invoiceId);
            return;
        }

        $documentId = $this->extractDocumentId($detail);
        if (!$documentId) {
            $label = (string) ($detail['voucherNumber'] ?? $invoiceId);
            if (isset($this->draftInvoiceIds[$invoiceId])) {
                $this->draftWithoutPdf++;
                $this->log[] = sprintf('Rechnungsentwurf: %s (keine PDF-Datei).', $label);
            } else {
                $this->withoutPdf++;
                $this->log[] = sprintf('Keine PDF-Datei für %s (übersprungen).', $label);
            }
            return;
        }

        $voucherNumber = $detail['voucherNumber'] ?? $invoiceId;
        $voucherDate = $this->extractVoucherDate($detail);
        $dateSuffix = $voucherDate ? $voucherDate->format('Ymd') : date('Ymd');
        $customerName = $this->extractCustomerName($detail, $customer);
        $fileName = $this->buildFileName($voucherNumber, $customerName, $dateSuffix, $customerNumber);

        $folderInfo = ensureInvoiceFolder($customer['login']);
        $target = $folderInfo['dir'] . $fileName;
        if (is_file($target)) {
            $this->skipped++;
            $this->log[] = sprintf('%s bereits vorhanden (%s)', $fileName, $customerNumber);
            return;
        }

        $binary = $this->requestBinary('/files/' . urlencode($documentId));
        if ($binary === null) {
            $this->errors[] = sprintf('PDF für Rechnung %s konnte nicht geladen werden.', $voucherNumber);
            return;
        }

        if (@file_put_contents($target, $binary) === false) {
            $this->errors[] = sprintf('PDF %s konnte nicht gespeichert werden.', $fileName);
            return;
        }
        @chmod($target, 0640);

        $this->downloaded++;
        $this->log[] = sprintf('%s gespeichert in %s', $fileName, $customer['login']);
        usleep(400000); // leichtes Throttling wg. Rate-Limit
    }

    private function loadInvoiceDetail(string $invoiceId): ?array
    {
        $endpoints = [
            '/invoices/' . urlencode($invoiceId),
            '/voucherlist/' . urlencode($invoiceId),
            '/vouchers/' . urlencode($invoiceId),
        ];

        foreach ($endpoints as $endpoint) {
            $detail = $this->requestJson($endpoint);
            if (is_array($detail)) {
                return $detail;
            }
        }

        return null;
    }

    private function extractCustomerNumber(array $invoice): ?string
    {
        if (!empty($invoice['customerNumber'])) {
            return (string)$invoice['customerNumber'];
        }
        if (!empty($invoice['customer']['number'])) {
            return (string)$invoice['customer']['number'];
        }
        if (!empty($invoice['contact']['roles']['customer']['number'])) {
            return (string)$invoice['contact']['roles']['customer']['number'];
        }
        if (!empty($invoice['contact']['customerNumber'])) {
            return (string)$invoice['contact']['customerNumber'];
        }
        return null;
    }

    private function resolveCustomerNumber(array $invoice, array $customerMap): ?string
    {
        $direct = $this->extractCustomerNumber($invoice);
        if ($direct !== null && trim($direct) !== '') {
            return trim($direct);
        }

        $contactId = $this->extractContactId($invoice);
        if ($contactId !== null) {
            $byContact = $this->lookupCustomerNumberByContactId($contactId);
            if ($byContact !== null && $byContact !== '') {
                return $byContact;
            }
        }

        $byName = $this->lookupCustomerNumberByName($invoice, $customerMap);
        if ($byName !== null && $byName !== '') {
            return $byName;
        }

        return null;
    }

    private function extractContactId(array $invoice): ?string
    {
        $candidates = [
            $invoice['contactId'] ?? null,
            $invoice['address']['contactId'] ?? null,
            $invoice['contact']['id'] ?? null,
            $invoice['recipient']['contactId'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    private function lookupCustomerNumberByContactId(string $contactId): ?string
    {
        if (array_key_exists($contactId, $this->contactNumberCache)) {
            return $this->contactNumberCache[$contactId];
        }

        $contact = $this->requestJson('/contacts/' . urlencode($contactId));
        if (!is_array($contact)) {
            $this->contactNumberCache[$contactId] = null;
            return null;
        }

        $numberCandidates = [
            $contact['roles']['customer']['number'] ?? null,
            $contact['customerNumber'] ?? null,
            $contact['company']['customerNumber'] ?? null,
            $contact['organization']['customerNumber'] ?? null,
        ];

        foreach ($numberCandidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $number = trim($candidate);
                $this->contactNumberCache[$contactId] = $number;
                return $number;
            }
        }

        $this->contactNumberCache[$contactId] = null;
        return null;
    }

    private function lookupCustomerNumberByName(array $invoice, array $customerMap): ?string
    {
        $nameCandidates = [
            $invoice['address']['name'] ?? null,
            $invoice['contact']['company']['name'] ?? null,
            $invoice['contact']['organization']['name'] ?? null,
            $invoice['contact']['name'] ?? null,
        ];

        $directMap = [];
        $normalizedMap = [];

        foreach ($customerMap as $customer) {
            if (!is_array($customer)) {
                continue;
            }

            $firm = trim((string) ($customer['firmenname'] ?? ''));
            $login = trim((string) ($customer['login'] ?? ''));
            if ($firm === '' || $login === '') {
                continue;
            }

            $firmKey = function_exists('mb_strtolower') ? mb_strtolower($firm, 'UTF-8') : strtolower($firm);
            $directMap[$firmKey] = $login;

            $normalized = $this->normalizeCompanyName($firm);
            if ($normalized !== '') {
                $normalizedMap[] = [
                    'login' => $login,
                    'name' => $firm,
                    'normalized' => $normalized,
                ];
            }
        }

        foreach ($nameCandidates as $candidate) {
            if (!is_string($candidate) || trim($candidate) === '') {
                continue;
            }

            $lookupRaw = trim($candidate);
            $lookup = function_exists('mb_strtolower') ? mb_strtolower($lookupRaw, 'UTF-8') : strtolower($lookupRaw);
            if (isset($directMap[$lookup])) {
                return $directMap[$lookup];
            }

            $candidateNorm = $this->normalizeCompanyName($lookupRaw);
            if ($candidateNorm === '') {
                continue;
            }

            $best = null;
            $bestScore = 0.0;
            foreach ($normalizedMap as $entry) {
                $score = $this->nameSimilarityScore($candidateNorm, (string) $entry['normalized']);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $entry;
                }
            }

            if (is_array($best) && $bestScore >= 0.66) {
                $this->log[] = sprintf(
                    'Kundennummer über Namensähnlichkeit gemappt: "%s" -> "%s" (%s, score %.2f)',
                    $lookupRaw,
                    (string) ($best['name'] ?? ''),
                    (string) ($best['login'] ?? ''),
                    $bestScore
                );
                return (string) $best['login'];
            }
        }

        return null;
    }

    private function normalizeCompanyName(string $value): string
    {
        $v = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        $v = str_replace(['&', '/', '-', '_', '.', ','], ' ', $v);
        $v = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $v);
        $v = preg_replace('/\b(praxis|bag|gbr|mbh|ag|ug|kg|mvz|dental|dr|und|the|top|consulting|management|managment)\b/u', ' ', $v);
        $v = preg_replace('/\s+/u', ' ', (string) $v);
        return trim((string) $v);
    }

    private function nameSimilarityScore(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }

        $tokensA = array_values(array_filter(explode(' ', $a)));
        $tokensB = array_values(array_filter(explode(' ', $b)));
        if (!$tokensA || !$tokensB) {
            return 0.0;
        }

        $setA = array_fill_keys($tokensA, true);
        $setB = array_fill_keys($tokensB, true);
        $intersection = array_intersect_key($setA, $setB);

        $common = count($intersection);
        $maxCount = max(count($setA), count($setB));
        return $maxCount > 0 ? ($common / $maxCount) : 0.0;
    }

    private function extractCustomerHint(array $invoice): string
    {
        $parts = [];
        $name = $invoice['address']['name'] ?? $invoice['contact']['company']['name'] ?? $invoice['contact']['organization']['name'] ?? '';
        $name = is_string($name) ? trim($name) : '';
        if ($name !== '') {
            $parts[] = 'Name: ' . $name;
        }

        $contactId = $this->extractContactId($invoice);
        if ($contactId !== null && $contactId !== '') {
            $parts[] = 'contactId: ' . $contactId;
        }

        return implode(' | ', $parts);
    }

    private function extractCustomerName(array $invoice, array $fallback): string
    {
        $name = $invoice['address']['name'] ?? null;
        if (!$name && isset($invoice['contact']['company']['name'])) {
            $name = $invoice['contact']['company']['name'];
        }
        if (!$name && isset($invoice['contact']['person'])) {
            $parts = array_filter([
                $invoice['contact']['person']['firstName'] ?? null,
                $invoice['contact']['person']['lastName'] ?? null,
            ]);
            if ($parts) {
                $name = implode(' ', $parts);
            }
        }
        if (!$name) {
            $name = $fallback['firmenname'] ?? 'Unbekannt';
        }
        return $name;
    }

    private function extractVoucherDate(array $invoice): ?DateTimeImmutable
    {
        $field = $invoice['voucherDate'] ?? $invoice['createdDate'] ?? null;
        if (!$field) {
            return null;
        }
        try {
            return new DateTimeImmutable($field);
        } catch (Exception $e) {
            return null;
        }
    }

    private function extractDocumentId(array $invoice): ?string
    {
        if (!empty($invoice['files']['documentFileId'])) {
            return (string)$invoice['files']['documentFileId'];
        }
        if (!empty($invoice['files'][0]['documentFileId'])) {
            return (string)$invoice['files'][0]['documentFileId'];
        }
        return null;
    }

    private function buildFileName(string $voucherNumber, string $customerName, string $dateSuffix, string $customerNumber): string
    {
        $parts = [
            $voucherNumber,
            $customerName,
            $customerNumber,
            $dateSuffix,
        ];
        $clean = array_map(static function ($part) {
            $part = preg_replace('/\s+/', ' ', (string)$part);
            $part = trim($part);
            $part = preg_replace('/[^a-z0-9äöüÄÖÜß\-\.\s]/iu', '', $part);
            return $part;
        }, $parts);
        $file = implode(' ', array_filter($clean));
        $file = preg_replace('/\s+/', ' ', $file);
        return trim($file) . '.pdf';
    }

    private function requestJson(string $path, array $query = []): ?array
    {
        $response = $this->request($path, $query, false);
        if ($response === null) {
            return null;
        }
        $data = json_decode($response, true);
        if (!is_array($data)) {
            $this->errors[] = 'Ungültige Antwort der Lexware API: ' . substr($response, 0, 200);
            return null;
        }
        return $data;
    }

    private function requestBinary(string $path): ?string
    {
        return $this->request($path, [], true);
    }

    private function request(string $path, array $query, bool $binary): ?string
    {
        $url = rtrim($this->baseUrl, '/') . $path;
        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        $attempts = 0;
        do {
            $attempts++;
            $result = $this->executeHttpRequest($url, $binary);
            if ($result['code'] === 429 && $attempts <= 3) {
                usleep(800000);
                continue;
            }
            if ($result['code'] >= 200 && $result['code'] < 300) {
                return $result['body'];
            }
            $bodyPreview = trim(substr((string) ($result['body'] ?? ''), 0, 300));
            $this->errors[] = sprintf(
                'Lexware API Fehler (%s): %s | URL: %s%s',
                $path,
                $result['code'],
                $url,
                $bodyPreview !== '' ? ' | Body: ' . preg_replace('/\s+/', ' ', $bodyPreview) : ''
            );
            return null;
        } while ($attempts <= 3);

        return null;
    }

    private function executeHttpRequest(string $url, bool $binary): array
    {
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: ' . ($binary ? 'application/pdf' : 'application/json'),
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_HEADER, true);
            $response = curl_exec($ch);
            if ($response === false) {
                $error = curl_error($ch);
                curl_close($ch);
                return ['code' => 0, 'body' => '', 'error' => $error];
            }
            $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $body = substr($response, $headerSize);
            curl_close($ch);
            return ['code' => $status, 'body' => $body];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/ (\d{3}) /', $http_response_header[0], $match)) {
            $code = (int)$match[1];
        }
        return ['code' => $code, 'body' => $body === false ? '' : $body];
    }
}
