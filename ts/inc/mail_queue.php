<?php

declare(strict_types=1);

if (!function_exists('ensureMailQueueTable')) {
    function ensureMailQueueTable(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS mail_queue (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            recipient_email VARCHAR(255) NOT NULL,
            recipient_name VARCHAR(255) NOT NULL DEFAULT '',
            subject VARCHAR(255) NOT NULL,
            body_html MEDIUMTEXT NOT NULL,
            body_text MEDIUMTEXT NULL,
            status ENUM('pending','processing','sent','failed') NOT NULL DEFAULT 'pending',
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            sent_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_mail_queue_status_attempts (status, attempts, id),
            KEY idx_mail_queue_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $pdo->exec($sql);
    }
}

if (!function_exists('enqueueMail')) {
    function enqueueMail(PDO $pdo, string $recipientEmail, string $recipientName, string $subject, string $bodyHtml, string $bodyText = ''): bool
    {
        $recipientEmail = trim($recipientEmail);
        if ($recipientEmail === '' || trim($subject) === '' || trim($bodyHtml) === '' || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $stmt = $pdo->prepare("INSERT INTO mail_queue (recipient_email, recipient_name, subject, body_html, body_text, status, attempts, created_at, updated_at)
            VALUES (:recipient_email, :recipient_name, :subject, :body_html, :body_text, 'pending', 0, NOW(), NOW())");

        return $stmt->execute([
            'recipient_email' => $recipientEmail,
            'recipient_name' => trim($recipientName),
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'body_text' => $bodyText,
        ]);
    }
}

if (!function_exists('fetchAndMarkMailQueueBatch')) {
    function fetchAndMarkMailQueueBatch(PDO $pdo, int $limit = 20, int $maxAttempts = 5): array
    {
        $limit = max(1, min($limit, 100));
        $maxAttempts = max(1, min($maxAttempts, 20));

        $pdo->beginTransaction();
        try {
            $resetStale = $pdo->prepare("UPDATE mail_queue
                SET status = 'failed', attempts = attempts + 1, last_error = 'processing timeout', updated_at = NOW()
                WHERE status = 'processing' AND updated_at < (NOW() - INTERVAL 15 MINUTE) AND attempts < :max_attempts");
            $resetStale->execute(['max_attempts' => $maxAttempts]);

            $select = $pdo->prepare("SELECT id, recipient_email, recipient_name, subject, body_html, body_text, attempts
                FROM mail_queue
                WHERE (status = 'pending' OR status = 'failed')
                  AND attempts < :max_attempts
                ORDER BY id ASC
                LIMIT {$limit}");
            $select->execute(['max_attempts' => $maxAttempts]);
            $rows = $select->fetchAll(PDO::FETCH_ASSOC);

            if ($rows) {
                $ids = array_map(static fn(array $row): int => (int) $row['id'], $rows);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $update = $pdo->prepare("UPDATE mail_queue SET status = 'processing', updated_at = NOW() WHERE id IN ({$placeholders})");
                $update->execute($ids);
            }

            $pdo->commit();
            return $rows;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}

if (!function_exists('markMailQueueSent')) {
    function markMailQueueSent(PDO $pdo, int $id): void
    {
        $stmt = $pdo->prepare("UPDATE mail_queue SET status = 'sent', sent_at = NOW(), updated_at = NOW(), last_error = NULL WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }
}

if (!function_exists('markMailQueueFailed')) {
    function markMailQueueFailed(PDO $pdo, int $id, string $errorMessage): void
    {
        $stmt = $pdo->prepare("UPDATE mail_queue
            SET status = 'failed', attempts = attempts + 1, last_error = :last_error, updated_at = NOW()
            WHERE id = :id");
        $stmt->execute([
            'id' => $id,
            'last_error' => mb_substr(trim($errorMessage), 0, 2000),
        ]);
    }
}
