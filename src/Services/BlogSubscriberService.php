<?php
declare(strict_types=1);

namespace EricGitonga\Services;

use EricGitonga\Config\AppConfig;
use EricGitonga\Config\Database;

final class BlogSubscriberService
{
    public const CONSENT_NOTICE_VERSION = '2026-12-22';
    public const CONFIRM_TTL_SECONDS = 172800; // 48 hours

    public static function normalizeEmail(string $raw): ?string
    {
        $email = strtolower(trim($raw));
        if ($email === '' || strlen($email) > 191) {
            return null;
        }
        $valid = filter_var($email, FILTER_VALIDATE_EMAIL);
        return $valid !== false ? $valid : null;
    }

    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', $email, AppConfig::getHmacSecret());
    }

    /**
     * Request a double opt-in subscription. Returns anti-enumeration response even if already active.
     */
    public static function requestSubscription(
        string $rawEmail,
        string $noticeVersion = self::CONSENT_NOTICE_VERSION,
        ?\PDO $pdo = null
    ): array {
        $email = self::normalizeEmail($rawEmail);
        if ($email === null) {
            return ['success' => false, 'error' => 'Please enter a valid email address.'];
        }

        $db = $pdo ?? Database::getPdo();
        $hash = self::emailHash($email);
        $now = time();

        $existingStmt = $db->prepare("SELECT status, unsub_token FROM blog_subscribers WHERE email_hash = ?");
        $existingStmt->execute([$hash]);
        $existing = $existingStmt->fetch();

        $genericMsg = 'Check your inbox for a confirmation link to finish subscribing.';
        if (is_array($existing) && ($existing['status'] ?? '') === 'active') {
            return [
                'success' => true,
                'already_active' => true,
                'mail_sent' => false,
                'message' => $genericMsg,
            ];
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = $now + self::CONFIRM_TTL_SECONDS;
        $unsubToken = (is_array($existing) && !empty($existing['unsub_token']))
            ? (string)$existing['unsub_token']
            : bin2hex(random_bytes(32));

        if (is_array($existing)) {
            $upd = $db->prepare(
                "UPDATE blog_subscribers
                 SET email = ?, status = 'pending', source = 'web', confirm_token_hash = ?,
                     confirm_expires_at = ?, unsub_token = ?, consent_notice_version = ?,
                     subscribed_at = ?, unsubscribed_at = NULL
                 WHERE email_hash = ?"
            );
            $upd->execute([$email, $tokenHash, $expiresAt, $unsubToken, $noticeVersion, $now, $hash]);
        } else {
            $ins = $db->prepare(
                "INSERT INTO blog_subscribers
                    (email_hash, email, status, source, confirm_token_hash, confirm_expires_at,
                     unsub_token, consent_notice_version, subscribed_at, confirmed_at, unsubscribed_at)
                 VALUES (?, ?, 'pending', 'web', ?, ?, ?, ?, ?, NULL, NULL)"
            );
            $ins->execute([$hash, $email, $tokenHash, $expiresAt, $unsubToken, $noticeVersion, $now]);
        }

        $confirmUrl = AppConfig::baseUrl('/blog/confirm?token=' . urlencode($rawToken));
        $subject = 'Confirm your subscription to Tech & Art with Eric';
        $text = "Hi,\n\n"
            . "Please confirm you want to receive email notifications when a new post is published on ericgitonga.com/blog:\n\n"
            . "{$confirmUrl}\n\n"
            . "This link expires in 48 hours. If you didn't request this, you can safely ignore this email.\n\n"
            . "— Eric Gitonga\n";

        $safeUrl = htmlspecialchars($confirmUrl, ENT_QUOTES, 'UTF-8');
        $html = self::wrapEmailHtml(
            'Confirm your subscription',
            '<p style="margin:0 0 16px;">Click below to confirm you would like email updates whenever a new post goes live on <strong>ericgitonga.com/blog</strong>.</p>'
            . '<p style="margin:24px 0;"><a href="' . $safeUrl . '" style="display:inline-block;background:#3f6b53;color:#f3efe3;text-decoration:none;padding:12px 22px;font-family:monospace;font-size:13px;letter-spacing:0.06em;text-transform:uppercase;">Confirm Subscription</a></p>'
            . '<p style="margin:0;color:#7a7160;font-size:13px;">This link expires in 48 hours. If you did not request this, you can safely ignore this email.</p>',
            ''
        );

        $sent = Mailer::send($email, $subject, $text, 'gitonga@gmail.com', $html);

        return [
            'success' => true,
            'already_active' => false,
            'mail_sent' => $sent,
            'message' => $genericMsg,
            // Returned only in testing/CLI contexts if callers inspect it; never exposed by controller JSON
            'confirm_token' => AppConfig::isTesting() ? $rawToken : null,
        ];
    }

    /**
     * Confirm a pending subscription using the emailed 64-char hex token.
     */
    public static function confirmByToken(string $rawToken, ?\PDO $pdo = null): array
    {
        $token = trim($rawToken);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'This confirmation link is invalid.'];
        }

        $db = $pdo ?? Database::getPdo();
        $tokenHash = hash('sha256', $token);
        $stmt = $db->prepare("SELECT email_hash, status, confirm_expires_at FROM blog_subscribers WHERE confirm_token_hash = ?");
        $stmt->execute([$tokenHash]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'This confirmation link is invalid or has already been used.'];
        }

        $now = time();
        $expiresAt = (int)($row['confirm_expires_at'] ?? 0);
        if ($expiresAt <= 0 || $expiresAt < $now) {
            return ['success' => false, 'status' => 'expired', 'message' => 'This confirmation link has expired. Please subscribe again on the blog.'];
        }

        $upd = $db->prepare(
            "UPDATE blog_subscribers
             SET status = 'active', confirmed_at = ?, confirm_token_hash = NULL,
                 confirm_expires_at = NULL, unsubscribed_at = NULL
             WHERE email_hash = ?"
        );
        $upd->execute([$now, (string)$row['email_hash']]);

        return [
            'success' => true,
            'status' => 'confirmed',
            'message' => 'You are subscribed! You will receive an email whenever a new post is published on ericgitonga.com/blog.',
        ];
    }

    /**
     * Idempotently unsubscribe using the subscriber's persistent 64-char hex unsubscribe token.
     */
    public static function unsubscribeByToken(string $unsubToken, ?\PDO $pdo = null): array
    {
        $token = trim($unsubToken);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'This unsubscribe link is invalid.'];
        }

        $db = $pdo ?? Database::getPdo();
        $stmt = $db->prepare("SELECT email_hash, status FROM blog_subscribers WHERE unsub_token = ?");
        $stmt->execute([$token]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'This unsubscribe link was not recognized.'];
        }

        if (($row['status'] ?? '') !== 'unsubscribed') {
            $upd = $db->prepare(
                "UPDATE blog_subscribers
                 SET status = 'unsubscribed', unsubscribed_at = ?, confirm_token_hash = NULL, confirm_expires_at = NULL
                 WHERE email_hash = ?"
            );
            $upd->execute([time(), (string)$row['email_hash']]);
        }

        return [
            'success' => true,
            'status' => 'unsubscribed',
            'message' => 'You have been unsubscribed from blog email updates. You can still follow via RSS anytime.',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveSubscribers(?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $stmt = $db->query("SELECT email, unsub_token, source, confirmed_at FROM blog_subscribers WHERE status = 'active' ORDER BY confirmed_at ASC");
        return $stmt ? ($stmt->fetchAll() ?: []) : [];
    }

    /**
     * @return array<string, int>
     */
    public static function getStats(?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $stats = ['active' => 0, 'pending' => 0, 'unsubscribed' => 0];
        $stmt = $db->query("SELECT status, COUNT(*) AS cnt FROM blog_subscribers GROUP BY status");
        if ($stmt) {
            foreach ($stmt->fetchAll() as $row) {
                $st = (string)($row['status'] ?? '');
                $stats[$st] = (int)($row['cnt'] ?? 0);
            }
        }
        return $stats;
    }

    /**
     * Import subscriber rows (e.g. from Substack email_list CSV).
     * Never reactivates unsubscribed addresses and skips email_disabled rows.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, int>
     */
    public static function importFromRows(array $rows, ?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $now = time();
        $counts = [
            'imported' => 0,
            'skipped_invalid' => 0,
            'skipped_disabled' => 0,
            'skipped_existing' => 0,
            'skipped_unsubscribed' => 0,
            'active_total' => 0,
        ];

        $check = $db->prepare("SELECT status FROM blog_subscribers WHERE email_hash = ?");
        $insert = $db->prepare(
            "INSERT INTO blog_subscribers
                (email_hash, email, status, source, confirm_token_hash, confirm_expires_at,
                 unsub_token, consent_notice_version, subscribed_at, confirmed_at, unsubscribed_at)
             VALUES (?, ?, 'active', 'substack_import', NULL, NULL, ?, 'substack-migration-2026-12-22', ?, ?, NULL)"
        );
        $promote = $db->prepare(
            "UPDATE blog_subscribers
             SET email = ?, status = 'active', source = 'substack_import',
                 confirm_token_hash = NULL, confirm_expires_at = NULL,
                 consent_notice_version = 'substack-migration-2026-12-22', confirmed_at = ?
             WHERE email_hash = ?"
        );

        foreach ($rows as $row) {
            $email = self::normalizeEmail((string)($row['email'] ?? ''));
            if ($email === null) {
                $counts['skipped_invalid']++;
                continue;
            }

            $disabledRaw = strtolower(trim((string)($row['email_disabled'] ?? '')));
            if (in_array($disabledRaw, ['true', '1', 'yes'], true)) {
                $counts['skipped_disabled']++;
                continue;
            }

            $hash = self::emailHash($email);
            $check->execute([$hash]);
            $existingStatus = $check->fetchColumn();

            if ($existingStatus === 'unsubscribed') {
                $counts['skipped_unsubscribed']++;
                continue;
            }
            if ($existingStatus === 'active') {
                $counts['skipped_existing']++;
                continue;
            }

            if ($existingStatus === 'pending') {
                $promote->execute([$email, $now, $hash]);
            } else {
                $createdRaw = trim((string)($row['created_at'] ?? ''));
                $subAt = ($createdRaw !== '' && strtotime($createdRaw) !== false) ? (int)strtotime($createdRaw) : $now;
                $insert->execute([$hash, $email, bin2hex(random_bytes(32)), $subAt, $now]);
            }
            $counts['imported']++;
        }

        $stats = self::getStats($db);
        $counts['active_total'] = $stats['active'];
        return $counts;
    }

    /**
     * Send or preview a new-post notification email.
     * Modes: `dry-run` (default), `test` (sends single preview email), `send` (dispatches to all active subscribers).
     */
    public static function sendPostNotification(
        string $slug,
        string $mode = 'dry-run',
        ?string $testEmail = null,
        bool $force = false,
        ?\PDO $pdo = null
    ): array {
        $post = BlogService::getPost($slug);
        if ($post === null) {
            return ['success' => false, 'error' => "Post not found: {$slug}"];
        }

        if (!in_array($mode, ['dry-run', 'test', 'send'], true)) {
            return ['success' => false, 'error' => "Invalid mode: {$mode}"];
        }

        $db = $pdo ?? Database::getPdo();
        $active = self::getActiveSubscribers($db);
        $dispStmt = $db->prepare("SELECT dispatched_at, sent_count, failed_count FROM blog_dispatch_log WHERE slug = ?");
        $dispStmt->execute([$slug]);
        $prevDispatch = $dispStmt->fetch();
        $alreadyDispatched = is_array($prevDispatch);

        $subject = $post['title'];
        $postUrl = AppConfig::baseUrl('/blog/' . $post['slug']);

        if ($mode === 'dry-run') {
            return [
                'success' => true,
                'mode' => 'dry-run',
                'slug' => $post['slug'],
                'title' => $post['title'],
                'subject' => $subject,
                'post_url' => $postUrl,
                'recipient_count' => count($active),
                'already_dispatched' => $alreadyDispatched,
            ];
        }

        if ($mode === 'test') {
            $cleanTest = self::normalizeEmail((string)$testEmail);
            if ($cleanTest === null) {
                return ['success' => false, 'error' => 'A valid test email address is required for --test mode.'];
            }
            $previewUnsub = AppConfig::baseUrl('/blog/unsubscribe?token=' . str_repeat('0', 64));
            [$text, $html, $headers] = self::buildPostEmail($post, $postUrl, $previewUnsub);
            $ok = Mailer::send($cleanTest, '[TEST] ' . $subject, $text, 'gitonga@gmail.com', $html, $headers);
            return [
                'success' => $ok,
                'mode' => 'test',
                'slug' => $post['slug'],
                'sent_count' => $ok ? 1 : 0,
                'failed_count' => $ok ? 0 : 1,
                'error' => $ok ? '' : 'Mail delivery failed.',
            ];
        }

        // Live `send` mode: guard against accidental double-sends
        if ($alreadyDispatched && !$force) {
            return [
                'success' => false,
                'already_dispatched' => true,
                'error' => "Post '{$slug}' was already sent. Pass --force to send again.",
            ];
        }

        $sent = 0;
        $failed = 0;
        foreach ($active as $sub) {
            $unsubUrl = AppConfig::baseUrl('/blog/unsubscribe?token=' . urlencode((string)$sub['unsub_token']));
            [$text, $html, $headers] = self::buildPostEmail($post, $postUrl, $unsubUrl);
            if (Mailer::send((string)$sub['email'], $subject, $text, 'gitonga@gmail.com', $html, $headers)) {
                $sent++;
            } else {
                $failed++;
            }
        }

        $now = time();
        $recipientCount = count($active);
        $driver = $db->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $logStmt = $db->prepare(
                "INSERT INTO blog_dispatch_log (slug, recipient_count, sent_count, failed_count, dispatched_at)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE recipient_count = VALUES(recipient_count),
                 sent_count = VALUES(sent_count), failed_count = VALUES(failed_count), dispatched_at = VALUES(dispatched_at)"
            );
        } else {
            $logStmt = $db->prepare(
                "INSERT INTO blog_dispatch_log (slug, recipient_count, sent_count, failed_count, dispatched_at)
                 VALUES (?, ?, ?, ?, ?)
                 ON CONFLICT(slug) DO UPDATE SET recipient_count = excluded.recipient_count,
                 sent_count = excluded.sent_count, failed_count = excluded.failed_count, dispatched_at = excluded.dispatched_at"
            );
        }
        $logStmt->execute([$slug, $recipientCount, $sent, $failed, $now]);

        return [
            'success' => ($failed === 0),
            'mode' => 'send',
            'slug' => $post['slug'],
            'recipient_count' => $recipientCount,
            'sent_count' => $sent,
            'failed_count' => $failed,
            'dispatched_at' => $now,
        ];
    }

    /**
     * @param array<string, mixed> $post
     * @return array{0: string, 1: string, 2: array<string, string>}
     */
    private static function buildPostEmail(array $post, string $postUrl, string $unsubUrl): array
    {
        $title = (string)$post['title'];
        $excerpt = (string)($post['excerpt'] ?? '');
        $dateFmt = date('d M Y', strtotime((string)$post['date']));

        $text = "{$title}\n{$dateFmt}\n\n"
            . ($excerpt !== '' ? "{$excerpt}\n\n" : '')
            . "Read the full post: {$postUrl}\n\n"
            . "— Eric Gitonga\n\n"
            . "Unsubscribe: {$unsubUrl}\n";

        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeExcerpt = htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8');
        $safePostUrl = htmlspecialchars($postUrl, ENT_QUOTES, 'UTF-8');
        $inner = '<p style="margin:0 0 8px;font-family:monospace;font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:#7a7160;">' . $dateFmt . '</p>'
            . ($safeExcerpt !== '' ? '<p style="margin:0 0 22px;font-size:17px;line-height:1.55;color:#241f16;">' . $safeExcerpt . '</p>' : '')
            . '<p style="margin:0 0 8px;"><a href="' . $safePostUrl . '" style="display:inline-block;background:#3f6b53;color:#f3efe3;text-decoration:none;padding:12px 22px;font-family:monospace;font-size:13px;letter-spacing:0.06em;text-transform:uppercase;">Read the Post →</a></p>';

        $html = self::wrapEmailHtml($safeTitle, $inner, $unsubUrl);
        $headers = [
            'List-Unsubscribe' => "<{$unsubUrl}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ];
        return [$text, $html, $headers];
    }

    private static function wrapEmailHtml(string $heading, string $innerHtml, string $unsubUrl): string
    {
        $footer = $unsubUrl !== ''
            ? 'You received this because you subscribed to ericgitonga.com/blog. <a href="' . htmlspecialchars($unsubUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#3f6b53;">Unsubscribe</a>'
            : 'Sent from ericgitonga.com/blog';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . $heading . '</title></head>'
            . '<body style="margin:0;padding:24px;background:#f3efe3;color:#241f16;font-family:Georgia,serif;">'
            . '<div style="max-width:560px;margin:0 auto;background:#f3efe3;border:1px solid #d9cfb8;padding:32px;">'
            . '<p style="margin:0 0 18px;font-family:monospace;font-size:11px;letter-spacing:0.18em;text-transform:uppercase;color:#7a7160;">TECH &amp; ART WITH ERIC</p>'
            . '<h1 style="margin:0 0 18px;font-family:Georgia,serif;font-style:italic;font-weight:normal;font-size:28px;line-height:1.2;color:#241f16;">' . $heading . '</h1>'
            . $innerHtml
            . '<hr style="border:0;border-top:1px solid #d9cfb8;margin:32px 0 16px;">'
            . '<p style="margin:0;font-family:monospace;font-size:11px;line-height:1.5;color:#7a7160;">' . $footer . '</p>'
            . '</div></body></html>';
    }
}
