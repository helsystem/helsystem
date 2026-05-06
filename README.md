# helsystem Ticket E-Mail-Ingest

- Set IMAP connection details via environment variables (`IMAP_HOST`, `IMAP_PORT`, `IMAP_ENCRYPTION`, `IMAP_USERNAME`, `IMAP_PASSWORD`, `IMAP_FOLDER`).
- Trigger manual retrieval at `/ts/admin/email_ingest.php` to pull unseen replies from `ticket@helsystem.com`.
- For automatic polling, run `php ts/cron/email_ingest.php` (checks every `IMAP_POLL_INTERVAL` seconds).
