<?php
/**
 * Hilfsfunktionen für Aufrufe der Mailcow-API.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Führt eine Anfrage gegen die Mailcow-API aus.
 *
 * @param string     $endpoint Pfad relativ zum API-Basis-URL (z. B. "get/mailbox")
 * @param string     $method   HTTP-Methode (GET, POST ...)
 * @param array|null $payload  Optionales JSON-Payload
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowApiRequest(string $endpoint, string $method = 'GET', ?array $payload = null): array
{
    global $mailcowApiUrl, $mailcowApiKey;

    $base = isset($mailcowApiUrl) ? rtrim((string) $mailcowApiUrl, '/') : '';
    if ($base !== '' && !preg_match('~/api/v\d+$~', $base)) {
        $base .= '/api/v1';
    }
    $apiKey = isset($mailcowApiKey) ? (string) $mailcowApiKey : '';

    if ($base === '' || $apiKey === '') {
        return [
            'success' => false,
            'data'    => null,
            'error'   => 'Mailcow API nicht konfiguriert.',
            'status'  => 0,
            'message' => 'Mailcow API nicht konfiguriert.',
        ];
    }

    $url = $base . '/' . ltrim($endpoint, '/');
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => [
            'X-API-Key: ' . $apiKey,
            'Accept: application/json',
            'Content-Type: application/json',
        ],
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
    ]);

    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    $raw    = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    if ($raw === false) {
        $error = curl_error($ch) ?: 'Unbekannter cURL-Fehler';
        curl_close($ch);
        return [
            'success' => false,
            'data'    => null,
            'error'   => $error,
            'status'  => $status,
            'message' => $error,
        ];
    }

    curl_close($ch);

    $decoded = json_decode($raw, true);
    if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
        return [
            'success' => false,
            'data'    => null,
            'error'   => 'Ungültige Antwort der Mailcow-API.',
            'status'  => $status,
            'message' => 'Ungültige Antwort der Mailcow-API.',
        ];
    }

    $success      = $status >= 200 && $status < 300;
    $errorMessage = 'Mailcow-API meldete einen Fehler.';

    if (is_array($decoded)) {
        if (isset($decoded['type']) && $decoded['type'] === 'error') {
            $success = false;
        }
        if (isset($decoded['msg'])) {
            if (is_array($decoded['msg'])) {
                $errorMessage = implode(' ', array_map('strval', $decoded['msg']));
            } elseif (is_string($decoded['msg'])) {
                $errorMessage = $decoded['msg'];
            }
        } elseif (isset($decoded['message']) && is_string($decoded['message'])) {
            $errorMessage = $decoded['message'];
        }
    }

    return [
        'success' => $success,
        'data'    => $decoded,
        'error'   => $success ? null : $errorMessage,
        'status'  => $status,
        'message' => $success ? ($errorMessage !== 'Mailcow-API meldete einen Fehler.' ? $errorMessage : null) : $errorMessage,
    ];
}

/**
 * Liefert eine standardisierte Fehlerantwort für ungültige E-Mail-Adressen.
 *
 * @return array{success:bool,data:null,error:string,status:int,message:string}
 */
function mailcowInvalidEmailResponse(): array
{
    return [
        'success' => false,
        'data'    => null,
        'error'   => 'Ungültige E-Mail-Adresse.',
        'status'  => 0,
        'message' => 'Ungültige E-Mail-Adresse.',
    ];
}

/**
 * Extrahiert eine menschenlesbare Meldung aus einer Mailcow-Antwort.
 */
function mailcowExtractMessage(array $entry): ?string
{
    if (isset($entry['msg'])) {
        if (is_array($entry['msg'])) {
            return trim(implode(' ', array_map('strval', $entry['msg'])));
        }

        if (is_string($entry['msg'])) {
            return $entry['msg'];
        }
    }

    if (isset($entry['message']) && is_string($entry['message'])) {
        return $entry['message'];
    }

    return null;
}

/**
 * Sucht nach einer Fehlernachricht innerhalb des Mailcow-Payloads.
 *
 * @param mixed $data
 */
function mailcowDetectErrorMessage($data): ?string
{
    if (!is_array($data)) {
        return null;
    }

    if (isset($data['type'])) {
        if ($data['type'] === 'error') {
            return mailcowExtractMessage($data) ?? ($data['detail'] ?? 'Mailcow meldete einen Fehler.');
        }

        return null;
    }

    if (isset($data[0]) && is_array($data[0])) {
        foreach ($data as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            if (($entry['type'] ?? null) === 'error') {
                return mailcowExtractMessage($entry) ?? ($entry['detail'] ?? 'Mailcow meldete einen Fehler.');
            }
        }
    }

    return null;
}

/**
 * Sucht eine informative Meldung in einer Mailcow-Antwort.
 *
 * @param mixed $data
 */
function mailcowDetectInfoMessage($data): ?string
{
    if (!is_array($data)) {
        return null;
    }

    if (isset($data['type'])) {
        if (($data['type'] ?? null) === 'error') {
            return null;
        }

        return mailcowExtractMessage($data);
    }

    if (isset($data[0]) && is_array($data[0])) {
        foreach ($data as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            if (($entry['type'] ?? null) === 'error') {
                continue;
            }

            $message = mailcowExtractMessage($entry);
            if ($message !== null && $message !== '') {
                return $message;
            }
        }
    }

    return null;
}

/**
 * Baut eine standardisierte Antwort aus einem Mailcow-API-Resultat.
 *
 * @param array{success:bool,data:mixed,error:?string,status:int,message:?string} $response
 * @return array{success:bool,message:string,data:mixed,error:?string,status:int}
 */
function mailcowBuildActionResult(array $response, string $successFallback, string $context): array
{
    error_log($context . ' response: ' . print_r($response, true));

    $status = $response['status'] ?? 0;
    $data   = $response['data'] ?? null;

    if (!isset($response['success']) || $response['success'] !== true) {
        $message = $response['message'] ?? ($response['error'] ?? 'Mailcow meldete einen Fehler.');

        return [
            'success' => false,
            'message' => is_string($message) ? $message : 'Mailcow meldete einen Fehler.',
            'data'    => $data,
            'error'   => is_string($response['error'] ?? null) ? $response['error'] : (is_string($message) ? $message : 'Mailcow meldete einen Fehler.'),
            'status'  => $status,
        ];
    }

    $errorMessage = mailcowDetectErrorMessage($data);
    if ($errorMessage !== null) {
        return [
            'success' => false,
            'message' => $errorMessage,
            'data'    => $data,
            'error'   => $errorMessage,
            'status'  => $status,
        ];
    }

    $infoMessage = mailcowDetectInfoMessage($data);
    $message     = $infoMessage ?? ($response['message'] ?? $successFallback);

    return [
        'success' => true,
        'message' => is_string($message) && $message !== '' ? $message : $successFallback,
        'data'    => $data,
        'error'   => null,
        'status'  => $status,
    ];
}

/**
 * Prüft eine Mailcow-Antwort auf Fehlermeldungen innerhalb des Payloads.
 *
 * @param array{success:bool,data:mixed,error:?string,status:int,message:?string} $response
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowEnsureActionSuccess(array $response): array
{
    error_log('Mailcow response: ' . print_r($response, true));

    $message = $response['message'] ?? null;

    if (!$response['success']) {
        if ($message === null && isset($response['error'])) {
            $message = is_string($response['error']) ? $response['error'] : null;
        }
        $response['message'] = $message;

        return $response;
    }

    $data     = $response['data'];
    $hasError = false;

    if (is_array($data)) {
        $items = [];

        if (array_key_exists('type', $data)) {
            $items[] = $data;
        } elseif (isset($data[0]) && is_array($data[0])) {
            $items = $data;
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $itemType    = $item['type'] ?? null;
            $itemMessage = mailcowExtractMessage($item);

            if ($itemType === 'error') {
                $hasError = true;
                $message  = $itemMessage ?? $message;
                break;
            }

            if ($message === null && $itemMessage !== null) {
                $message = $itemMessage;
            }
        }
    }

    if ($hasError) {
        $response['success'] = false;
        $response['error']   = $message ?? 'Mailcow meldete einen Fehler.';
    } else {
        $response['success'] = true;
        $response['error']   = null;
    }

    if ($message === null && is_array($data)) {
        if (isset($data['msg']) && is_string($data['msg'])) {
            $message = $data['msg'];
        } elseif (isset($data['message']) && is_string($data['message'])) {
            $message = $data['message'];
        }
    }

    if ($message === null && isset($response['error']) && is_string($response['error']) && !$response['success']) {
        $message = $response['error'];
    }

    $response['message'] = $message;

    return $response;
}

/**
 * Ruft alle Postfächer ab.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowListMailboxes(): array
{
    $response = mailcowApiRequest('get/mailbox/all', 'GET');

    return mailcowEnsureActionSuccess($response);
}

/**
 * Ruft ein einzelnes Postfach ab.
 *
 * @return array{success:bool,data:array|null,error:?string,status:int,message:?string}
 */
function mailcowGetMailbox(string $email): array
{
    if (strpos($email, '@') === false) {
        return mailcowInvalidEmailResponse();
    }

    $response = mailcowApiRequest('get/mailbox/' . rawurlencode($email), 'GET');
    $response = mailcowEnsureActionSuccess($response);
    if (!$response['success']) {
        return $response;
    }

    $data    = $response['data'];
    $mailbox = null;

    if (is_array($data)) {
        if (isset($data[0]) && is_array($data[0])) {
            $mailbox = $data[0];
        } elseif (!empty($data) && array_keys($data) !== range(0, count($data) - 1)) {
            $mailbox = $data;
        }
    }

    if ($mailbox === null) {
        return [
            'success' => false,
            'data'    => null,
            'error'   => 'Postfach nicht gefunden.',
            'status'  => $response['status'],
            'message' => 'Postfach nicht gefunden.',
        ];
    }

    return [
        'success' => true,
        'data'    => $mailbox,
        'error'   => null,
        'status'  => $response['status'],
        'message' => $response['message'] ?? null,
    ];
}

/**
 * Legt ein neues Postfach an.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowAddMailbox(string $email, string $password, int $quotaMb, string $name = ''): array
{
    $email = strtolower(trim($email));
    $atPos = strpos($email, '@');
    if ($atPos === false) {
        return ['success' => false, 'message' => 'Ungültige E-Mail-Adresse (kein @).'];
    }
    $localPart = substr($email, 0, $atPos);
    $domain    = substr($email, $atPos + 1);
    if ($localPart === '' || $domain === '') {
        return ['success' => false, 'message' => 'Ungültige E-Mail-Adresse (local_part/domain leer).'];
    }
    // mind. 1024 MB
    $quotaMb = max(1024, (int)$quotaMb);

    $payload = [[
        'local_part' => $localPart,
        'domain'     => $domain,
        'password'   => $password,
        'name'       => $name,
        'quota'      => $quotaMb,
        'active'     => '1',
    ]];

    error_log('Mailbox create payload: ' . json_encode($payload));
    $response = mailcowApiRequest('add/mailbox', 'POST', $payload);
    error_log('Mailbox create response: ' . print_r($response, true));

    if (!$response['success']) {
        return ['success' => false, 'message' => ($response['error'] ?? 'Mailcow nicht erreichbar.')];
    }
    $data = $response['data'];
    if (is_array($data)) {
        if (!empty($data['type']) && $data['type'] === 'error') {
            return ['success' => false, 'message' => ($data['msg'] ?? $data['detail'] ?? 'Fehler von Mailcow.')];
        }
        if (isset($data[0]) && is_array($data[0]) && ($data[0]['type'] ?? '') === 'error') {
            return ['success' => false, 'message' => ($data[0]['msg'] ?? $data[0]['detail'] ?? 'Fehler von Mailcow.')];
        }
    }
    return ['success' => true, 'message' => 'Postfach erfolgreich erstellt.'];
}

/**
 * Bearbeitet ein bestehendes Postfach.
 *
 * @param array<string,mixed> $changes
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowEditMailbox(string $email, array $changes): array
{
    if (strpos($email, '@') === false) {
        return mailcowInvalidEmailResponse();
    }

    $normalized = [];
    foreach ($changes as $key => $value) {
        switch ($key) {
            case 'quota':
                $normalized['quota'] = (int) max(1024, (int) $value);
                break;
            case 'active':
                $normalized['active'] = $value ? 1 : 0;
                break;
            case 'goto':
                if (is_array($value)) {
                    $normalized['goto'] = array_values(array_filter(array_map('strval', $value)));
                } elseif (is_string($value)) {
                    $normalized['goto'] = $value;
                }
                break;
            default:
                $normalized[$key] = $value;
                break;
        }
    }

    $payload = [[
        'username' => $email,
    ] + $normalized];

    $response = mailcowApiRequest('edit/mailbox', 'POST', $payload);

    return mailcowBuildActionResult($response, 'Postfach aktualisiert.', 'mailcowEditMailbox');
}

/**
 * Löscht ein Postfach.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowDeleteMailbox(string $email): array
{
    if (strpos($email, '@') === false) {
        return mailcowInvalidEmailResponse();
    }

    $response = mailcowApiRequest('delete/mailbox', 'POST', [$email]);

    return mailcowBuildActionResult($response, 'Postfach gelöscht.', 'mailcowDeleteMailbox');
}

/**
 * Listet alle Aliasse auf.
 *
 * @return array{success:bool,data:array<int,array>|null,error:?string,status:int,message:?string}
 */
function mailcowListAliases(): array
{
    $response = mailcowApiRequest('get/alias/all', 'GET');
    $response = mailcowEnsureActionSuccess($response);

    if (!$response['success'] || !is_array($response['data'])) {
        return $response;
    }

    $aliases = [];
    foreach ($response['data'] as $entry) {
        if (is_array($entry)) {
            $aliases[] = $entry;
        }
    }

    return [
        'success' => true,
        'data'    => $aliases,
        'error'   => null,
        'status'  => $response['status'],
        'message' => $response['message'] ?? null,
    ];
}

/**
 * Legt einen Alias an.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowAddAlias(string $alias, string $goto): array
{
    $payload = [
        'address' => $alias,
        'goto'    => $goto,
        'active'  => 1,
    ];

    $response = mailcowApiRequest('add/alias', 'POST', $payload);

    return mailcowBuildActionResult($response, 'Alias erfolgreich hinzugefügt.', 'mailcowAddAlias');
}

/**
 * Löscht einen Alias.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowDeleteAlias(string $alias): array
{
    $response = mailcowApiRequest('delete/alias', 'POST', [$alias]);

    return mailcowBuildActionResult($response, 'Alias gelöscht.', 'mailcowDeleteAlias');
}

/**
 * Ruft die Abwesenheitsnotiz eines Postfachs ab.
 *
 * @return array{success:bool,data:array|null,error:?string,status:int,message:?string}
 */
function mailcowGetVacation(string $email): array
{
    if (strpos($email, '@') === false) {
        return mailcowInvalidEmailResponse();
    }

    $response = mailcowApiRequest('get/filters/' . rawurlencode($email), 'GET');
    $response = mailcowEnsureActionSuccess($response);

    if (!$response['success']) {
        return $response;
    }

    $vacation = null;
    if (is_array($response['data'])) {
        foreach ($response['data'] as $filter) {
            if (is_array($filter) && ($filter['type'] ?? null) === 'vacation') {
                $vacation = $filter;
                break;
            }
        }
    }

    return [
        'success' => true,
        'data'    => $vacation,
        'error'   => null,
        'status'  => $response['status'],
        'message' => $response['message'] ?? null,
    ];
}

/**
 * Setzt die Abwesenheitsnotiz eines Postfachs.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowSetVacation(
    string $email,
    bool $enable,
    string $subject,
    string $text,
    ?string $start = null,
    ?string $end = null
): array {
    if (strpos($email, '@') === false) {
        return mailcowInvalidEmailResponse();
    }

    $payload = [[
        'mailbox' => $email,
        'active'  => $enable ? 1 : 0,
        'subject' => $subject,
        'text'    => $text,
        'start'   => $start,
        'end'     => $end,
    ]];

    $response = mailcowApiRequest('edit/vacation', 'POST', $payload);

    return mailcowEnsureActionSuccess($response);
}

/**
 * Ändert das Passwort eines Postfachs.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowChangeMailboxPassword(string $email, string $password): array
{
    if (strpos($email, '@') === false) {
        return mailcowInvalidEmailResponse();
    }

    $payload = [[
        'username' => $email,
        'password' => $password,
    ]];

    $response = mailcowApiRequest('edit/mailbox', 'POST', $payload);

    return mailcowEnsureActionSuccess($response);
}

/**
 * Ruft Quarantäne-Einträge ab und filtert optional nach Domain.
 *
 * @return array{success:bool,data:array<int,array>|null,error:?string,status:int,message:?string}
 */
function mailcowGetQuarantine(?string $domain = null): array
{
    $response = mailcowApiRequest('get/quarantine', 'GET');
    $response = mailcowEnsureActionSuccess($response);

    if (!$response['success'] || !is_array($response['data'])) {
        return $response;
    }

    $entries = [];
    foreach ($response['data'] as $item) {
        if (!is_array($item)) {
            continue;
        }
        if ($domain !== null && isset($item['rcpt']) && is_string($item['rcpt'])) {
            $email = strtolower($item['rcpt']);
            if (strpos($email, '@' . $domain) === false) {
                continue;
            }
        }
        $entries[] = $item;
    }

    return [
        'success' => true,
        'data'    => $entries,
        'error'   => null,
        'status'  => $response['status'],
        'message' => $response['message'] ?? null,
    ];
}

/**
 * Gibt eine Nachricht aus der Quarantäne frei.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowReleaseQuarantine(string $queueId): array
{
    $response = mailcowApiRequest('edit/quarantine/release', 'POST', ['items' => [$queueId]]);

    return mailcowEnsureActionSuccess($response);
}

/**
 * Löscht eine Nachricht endgültig aus der Quarantäne.
 *
 * @return array{success:bool,data:mixed,error:?string,status:int,message:?string}
 */
function mailcowDeleteQuarantine(string $queueId): array
{
    $response = mailcowApiRequest('delete/quarantine', 'POST', ['items' => [$queueId]]);

    return mailcowEnsureActionSuccess($response);
}

/**
 * Liefert aggregierte Statistiken.
 *
 * @return array{success:bool,data:array{per_day:?int,spam_rate:?float,quota_usage:?float},error:?string,status:int,message:?string}
 */
function mailcowGetStatistics(): array
{
    $stats = [
        'per_day'     => null,
        'spam_rate'   => null,
        'quota_usage' => null,
    ];

    $status = 200;
    $errors = [];

    $perDay = mailcowApiRequest('get/stats/graph/24h', 'GET');
    if ($perDay['success'] && isset($perDay['data']['hour']) && is_array($perDay['data']['hour'])) {
        $stats['per_day'] = array_sum(array_map('intval', $perDay['data']['hour']));
    } else {
        if (!$perDay['success'] && !empty($perDay['error'])) {
            $errors[] = $perDay['error'];
            $status   = $perDay['status'] ?: $status;
        }
    }

    $spam = mailcowApiRequest('get/stats/spam', 'GET');
    if ($spam['success'] && isset($spam['data']['ratio'])) {
        $stats['spam_rate'] = (float) $spam['data']['ratio'];
    } else {
        if (!$spam['success'] && !empty($spam['error'])) {
            $errors[] = $spam['error'];
            $status   = $status === 200 ? $spam['status'] : $status;
        }
    }

    $quota = mailcowApiRequest('get/stats/quota', 'GET');
    if (
        $quota['success']
        && isset($quota['data']['used'], $quota['data']['total'])
        && (float) $quota['data']['total'] > 0
    ) {
        $stats['quota_usage'] = ((float) $quota['data']['used'] / (float) $quota['data']['total']) * 100;
    } else {
        if (!$quota['success'] && !empty($quota['error'])) {
            $errors[] = $quota['error'];
            $status   = $status === 200 ? $quota['status'] : $status;
        }
    }

    $errorMessage = empty($errors) ? null : implode(' ', array_unique($errors));

    return [
        'success' => empty($errors),
        'data'    => $stats,
        'error'   => empty($errors) ? null : $errorMessage,
        'status'  => $status,
        'message' => empty($errors) ? null : $errorMessage,
    ];
}
