<?php
declare(strict_types=1);

namespace EricGitonga\Services;

use EricGitonga\Config\AppConfig;
use EricGitonga\Config\Database;
use EricGitonga\Security\AntiSpamGate;

final class BlogCommentService
{
    public const CONSENT_NOTICE_VERSION = '2026-12-23';
    public const MODERATION_TOKEN_TTL = 1209600; // 14 days
    public const MAX_BODY_LENGTH = 3000;
    public const MAX_NAME_LENGTH = 80;
    public const AUTHOR_EMAIL = 'gitonga@gmail.com';
    public const AUTHOR_NAME = 'Eric Gitonga';

    /** @var array<int, string> */
    private const VALID_ACTIONS = ['approve', 'approve_once', 'reject', 'revoke'];

    public static function emailHash(string $email): string
    {
        return BlogSubscriberService::emailHash($email);
    }

    public static function countUrls(string $text): int
    {
        $httpCount = preg_match_all('~https?://[^\s]+~i', $text, $m1);
        $wwwCount = preg_match_all('~(?<!@)\bwww\.[^\s]+~i', $text, $m2);
        return (int)$httpCount + (int)$wwwCount;
    }

    private static function cleanBodyText(string $raw): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $raw);
        // Strip non-printable ASCII control chars except newline and tab
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $normalized);
        return trim((string)$cleaned);
    }

    private static function cleanDisplayName(string $raw): string
    {
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $raw);
        $cleaned = preg_replace('/\s+/', ' ', (string)$cleaned);
        return trim((string)$cleaned);
    }

    /**
     * Submit a public blog comment.
     * - Allows at most 1 plain-text (unlinked, HTML-escaped) URL.
     * - Supports multi-level replies (parent must be an approved comment on the same post).
     * - Auto-publishes when the commenter's email has been previously trusted (`status = 'approved'`).
     */
    public static function submitComment(
        string $slug,
        string $rawName,
        string $rawEmail,
        string $rawBody,
        ?int $parentId = null,
        ?\PDO $pdo = null
    ): array {
        $slug = trim($slug);
        $post = BlogService::getPost($slug);
        if ($post === null) {
            return ['success' => false, 'error' => 'Blog post not found.'];
        }

        $name = self::cleanDisplayName($rawName);
        if (mb_strlen($name) < 2 || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            return ['success' => false, 'error' => 'Please enter your name (2 to 80 characters).'];
        }
        if (preg_match('~https?://|www\.~i', $name)) {
            return ['success' => false, 'error' => 'Links are not permitted in the Name field.'];
        }

        $email = BlogSubscriberService::normalizeEmail($rawEmail);
        if ($email === null) {
            return ['success' => false, 'error' => 'Please enter a valid email address.'];
        }

        $body = self::cleanBodyText($rawBody);
        if (mb_strlen($body) < 3 || mb_strlen($body) > self::MAX_BODY_LENGTH) {
            return ['success' => false, 'error' => 'Comments must be between 3 and 3,000 characters.'];
        }

        if (self::countUrls($body) > 1) {
            return ['success' => false, 'error' => 'Comments are limited to at most one plain-text URL.'];
        }

        $db = $pdo ?? Database::getPdo();
        $validParentId = null;
        if ($parentId !== null && $parentId > 0) {
            $pStmt = $db->prepare("SELECT id FROM blog_comments WHERE id = ? AND slug = ? AND status = 'approved'");
            $pStmt->execute([$parentId, $slug]);
            if (!$pStmt->fetchColumn()) {
                return ['success' => false, 'error' => 'The comment you are replying to could not be found.'];
            }
            $validParentId = $parentId;
        }

        $hash = self::emailHash($email);
        $now = time();

        $cStmt = $db->prepare("SELECT status FROM blog_commenters WHERE email_hash = ?");
        $cStmt->execute([$hash]);
        $commenterStatus = $cStmt->fetchColumn();
        $isTrusted = ($commenterStatus === 'approved');

        $status = $isTrusted ? 'approved' : 'pending';
        $moderatedAt = $isTrusted ? $now : null;

        // Track new commenter email as 'pending' — never overwrite 'approved' or 'revoked'
        if ($commenterStatus === false) {
            $insC = $db->prepare(
                "INSERT INTO blog_commenters (email_hash, email, display_name, status, approved_at, revoked_at, updated_at)
                 VALUES (?, ?, ?, 'pending', NULL, NULL, ?)"
            );
            $insC->execute([$hash, $email, $name, $now]);
        }

        $ins = $db->prepare(
            "INSERT INTO blog_comments
                (slug, parent_id, author_name, email_hash, author_email, is_author, body_text, status, consent_notice_version, created_at, moderated_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)"
        );
        $ins->execute([
            $slug,
            $validParentId,
            $name,
            $hash,
            $email,
            $body,
            $status,
            self::CONSENT_NOTICE_VERSION,
            $now,
            $moderatedAt,
        ]);
        $commentId = (int)$db->lastInsertId();

        $mailSent = self::sendModerationEmail($post, $commentId, $name, $email, $body, $isTrusted, $validParentId);

        $message = $isTrusted
            ? 'Your comment has been posted.'
            : 'Thank you! Your comment is awaiting moderation and will appear once approved. Future comments from your email will post automatically after approval.';

        return [
            'success' => true,
            'comment_id' => $commentId,
            'status' => $status,
            'auto_approved' => $isTrusted,
            'mail_sent' => $mailSent,
            'message' => $message,
        ];
    }

    /**
     * Load approved comments for a post slug and organize them into a multi-level nested tree.
     * Never returns author_email or email_hash.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getApprovedTreeForSlug(string $slug, ?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $stmt = $db->prepare(
            "SELECT id, parent_id, author_name, is_author, body_text, created_at
             FROM blog_comments
             WHERE slug = ? AND status = 'approved'
             ORDER BY created_at ASC, id ASC"
        );
        $stmt->execute([$slug]);
        $rows = $stmt->fetchAll() ?: [];

        $nodes = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $nodes[$id] = [
                'id' => $id,
                'parent_id' => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
                'author_name' => (string)$row['author_name'],
                'parent_author_name' => null,
                'is_author' => (int)($row['is_author'] ?? 0) === 1,
                'body_text' => (string)$row['body_text'],
                'created_at' => (int)$row['created_at'],
                'children' => [],
            ];
        }

        // Guard against any hypothetical cycle while wiring multi-level replies
        $wouldCycle = static function (int $nodeId, int $parentId) use (&$nodes): bool {
            $cur = $parentId;
            $seen = [$nodeId => true];
            while ($cur !== null && isset($nodes[$cur])) {
                if (isset($seen[$cur])) {
                    return true;
                }
                $seen[$cur] = true;
                $cur = $nodes[$cur]['parent_id'];
            }
            return false;
        };

        $roots = [];
        foreach ($nodes as $id => &$node) {
            $pid = $node['parent_id'];
            if ($pid !== null && isset($nodes[$pid]) && !$wouldCycle($id, $pid)) {
                $node['parent_author_name'] = $nodes[$pid]['author_name'];
                $nodes[$pid]['children'][] = &$node;
            } else {
                // Promote orphaned replies (e.g. parent rejected/pruned) gracefully to root
                $roots[] = &$node;
            }
        }
        unset($node);

        return $roots;
    }

    public static function countApprovedForSlug(string $slug, ?\PDO $pdo = null): int
    {
        $db = $pdo ?? Database::getPdo();
        $stmt = $db->prepare("SELECT COUNT(*) FROM blog_comments WHERE slug = ? AND status = 'approved'");
        $stmt->execute([$slug]);
        return (int)$stmt->fetchColumn();
    }

    public static function generateModerationToken(int $commentId, string $action, ?int $expiresAt = null): string
    {
        if (!in_array($action, self::VALID_ACTIONS, true)) {
            throw new \InvalidArgumentException("Invalid moderation action: {$action}");
        }
        $exp = $expiresAt ?? (time() + self::MODERATION_TOKEN_TTL);
        $payload = "{$commentId}.{$action}.{$exp}";
        $sig = hash_hmac('sha256', "blog_comment_mod|{$payload}", AppConfig::getHmacSecret());
        return rtrim(strtr(base64_encode("{$payload}.{$sig}"), '+/', '-_'), '=');
    }

    /**
     * @return array{comment_id: int, action: string, expires_at: int}|null
     */
    public static function verifyModerationToken(string $token): ?array
    {
        $trimmed = trim($token);
        if ($trimmed === '' || strlen($trimmed) > 512) {
            return null;
        }
        $padded = strtr($trimmed, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod > 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }
        $decoded = base64_decode($padded, true);
        if ($decoded === false) {
            return null;
        }
        $parts = explode('.', $decoded);
        if (count($parts) !== 4) {
            return null;
        }
        [$idStr, $action, $expStr, $sig] = $parts;
        if (!ctype_digit($idStr) || !ctype_digit($expStr) || !in_array($action, self::VALID_ACTIONS, true)) {
            return null;
        }
        $commentId = (int)$idStr;
        $expiresAt = (int)$expStr;
        if ($commentId <= 0 || $expiresAt < time()) {
            return null;
        }
        $expected = hash_hmac('sha256', "blog_comment_mod|{$idStr}.{$action}.{$expStr}", AppConfig::getHmacSecret());
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        return [
            'comment_id' => $commentId,
            'action' => $action,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Fetch a comment row for moderation/admin inspection.
     *
     * @return array<string, mixed>|null
     */
    public static function getCommentById(int $commentId, ?\PDO $pdo = null): ?array
    {
        $db = $pdo ?? Database::getPdo();
        $stmt = $db->prepare(
            "SELECT id, slug, parent_id, author_name, email_hash, author_email, is_author, body_text, status, created_at, moderated_at
             FROM blog_comments WHERE id = ?"
        );
        $stmt->execute([$commentId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function approveComment(int $commentId, bool $trustEmail = true, ?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $row = self::getCommentById($commentId, $db);
        if ($row === null) {
            return ['success' => false, 'error' => 'Comment not found.'];
        }
        $now = time();
        $upd = $db->prepare("UPDATE blog_comments SET status = 'approved', moderated_at = ? WHERE id = ?");
        $upd->execute([$now, $commentId]);

        $trusted = false;
        if ($trustEmail && (int)($row['is_author'] ?? 0) === 0 && !empty($row['email_hash'])) {
            self::upsertCommenterStatus(
                $db,
                (string)$row['email_hash'],
                (string)$row['author_email'],
                (string)$row['author_name'],
                'approved',
                $now
            );
            $trusted = true;
        }

        return [
            'success' => true,
            'comment_id' => $commentId,
            'slug' => (string)$row['slug'],
            'status' => 'approved',
            'email_trusted' => $trusted,
            'message' => $trusted
                ? 'Comment approved and email trusted for future automatic publishing.'
                : 'Comment approved (email trust status unchanged).',
        ];
    }

    public static function rejectComment(int $commentId, ?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $row = self::getCommentById($commentId, $db);
        if ($row === null) {
            return ['success' => false, 'error' => 'Comment not found.'];
        }
        $upd = $db->prepare("UPDATE blog_comments SET status = 'rejected', moderated_at = ? WHERE id = ?");
        $upd->execute([time(), $commentId]);

        return [
            'success' => true,
            'comment_id' => $commentId,
            'slug' => (string)$row['slug'],
            'status' => 'rejected',
            'message' => 'Comment rejected and hidden from public view.',
        ];
    }

    public static function rejectAndRevoke(int $commentId, ?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $row = self::getCommentById($commentId, $db);
        if ($row === null) {
            return ['success' => false, 'error' => 'Comment not found.'];
        }
        $now = time();
        $upd = $db->prepare("UPDATE blog_comments SET status = 'rejected', moderated_at = ? WHERE id = ?");
        $upd->execute([$now, $commentId]);

        if ((int)($row['is_author'] ?? 0) === 0 && !empty($row['email_hash'])) {
            self::upsertCommenterStatus(
                $db,
                (string)$row['email_hash'],
                (string)$row['author_email'],
                (string)$row['author_name'],
                'revoked',
                $now
            );
        }

        return [
            'success' => true,
            'comment_id' => $commentId,
            'slug' => (string)$row['slug'],
            'status' => 'rejected',
            'email_revoked' => true,
            'message' => 'Comment hidden and auto-approval revoked for this email address.',
        ];
    }

    public static function setCommenterStatusByEmail(string $rawEmail, string $status, ?\PDO $pdo = null): array
    {
        if (!in_array($status, ['approved', 'revoked'], true)) {
            return ['success' => false, 'error' => "Invalid commenter status: {$status}"];
        }
        $email = BlogSubscriberService::normalizeEmail($rawEmail);
        if ($email === null) {
            return ['success' => false, 'error' => 'Please provide a valid email address.'];
        }
        $db = $pdo ?? Database::getPdo();
        $hash = self::emailHash($email);
        $now = time();

        $existing = $db->prepare("SELECT display_name FROM blog_commenters WHERE email_hash = ?");
        $existing->execute([$hash]);
        $displayName = (string)($existing->fetchColumn() ?: 'Reader');

        self::upsertCommenterStatus($db, $hash, $email, $displayName, $status, $now);

        return [
            'success' => true,
            'email_status' => $status,
            'message' => $status === 'revoked'
                ? 'Auto-approval revoked. Future comments from this email will require manual approval.'
                : 'Email approved for automatic commenting.',
        ];
    }

    public static function postAuthorReply(string $slug, ?int $parentId, string $rawBody, ?\PDO $pdo = null): array
    {
        $slug = trim($slug);
        if (BlogService::getPost($slug) === null) {
            return ['success' => false, 'error' => "Post not found: {$slug}"];
        }
        $body = self::cleanBodyText($rawBody);
        if (mb_strlen($body) < 1 || mb_strlen($body) > self::MAX_BODY_LENGTH) {
            return ['success' => false, 'error' => 'Reply body must be between 1 and 3,000 characters.'];
        }

        $db = $pdo ?? Database::getPdo();
        $validParentId = null;
        if ($parentId !== null && $parentId > 0) {
            $pStmt = $db->prepare("SELECT id FROM blog_comments WHERE id = ? AND slug = ? AND status = 'approved'");
            $pStmt->execute([$parentId, $slug]);
            if (!$pStmt->fetchColumn()) {
                return ['success' => false, 'error' => 'Parent comment not found or not approved on this post.'];
            }
            $validParentId = $parentId;
        }

        $now = time();
        $ins = $db->prepare(
            "INSERT INTO blog_comments
                (slug, parent_id, author_name, email_hash, author_email, is_author, body_text, status, consent_notice_version, created_at, moderated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, 'approved', ?, ?, ?)"
        );
        $ins->execute([
            $slug,
            $validParentId,
            self::AUTHOR_NAME,
            self::emailHash(self::AUTHOR_EMAIL),
            self::AUTHOR_EMAIL,
            $body,
            self::CONSENT_NOTICE_VERSION,
            $now,
            $now,
        ]);

        return [
            'success' => true,
            'comment_id' => (int)$db->lastInsertId(),
            'slug' => $slug,
            'parent_id' => $validParentId,
            'status' => 'approved',
            'is_author' => true,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listComments(?string $status = 'pending', ?string $slug = null, int $limit = 50, ?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $limit = max(1, min(200, $limit));
        $where = [];
        $params = [];

        if ($status !== null && $status !== '' && $status !== 'all') {
            $where[] = 'c.status = ?';
            $params[] = $status;
        }
        if ($slug !== null && $slug !== '') {
            $where[] = 'c.slug = ?';
            $params[] = $slug;
        }

        $sql = "SELECT c.id, c.slug, c.parent_id, c.author_name, c.author_email, c.is_author,
                       c.body_text, c.status, c.created_at, c.moderated_at,
                       COALESCE(r.status, 'none') AS email_trust_status
                FROM blog_comments c
                LEFT JOIN blog_commenters r ON r.email_hash = c.email_hash";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY c.created_at DESC, c.id DESC LIMIT {$limit}";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listCommenters(?string $status = null, int $limit = 100, ?\PDO $pdo = null): array
    {
        $db = $pdo ?? Database::getPdo();
        $limit = max(1, min(300, $limit));
        if ($status !== null && $status !== '' && $status !== 'all') {
            $stmt = $db->prepare(
                "SELECT email, display_name, status, approved_at, revoked_at, updated_at
                 FROM blog_commenters WHERE status = ? ORDER BY updated_at DESC LIMIT {$limit}"
            );
            $stmt->execute([$status]);
        } else {
            $stmt = $db->query(
                "SELECT email, display_name, status, approved_at, revoked_at, updated_at
                 FROM blog_commenters ORDER BY updated_at DESC LIMIT {$limit}"
            );
        }
        return $stmt ? ($stmt->fetchAll() ?: []) : [];
    }

    private static function upsertCommenterStatus(
        \PDO $db,
        string $hash,
        string $email,
        string $displayName,
        string $status,
        int $now
    ): void {
        $approvedAt = $status === 'approved' ? $now : null;
        $revokedAt = $status === 'revoked' ? $now : null;

        $check = $db->prepare("SELECT 1 FROM blog_commenters WHERE email_hash = ?");
        $check->execute([$hash]);
        if ($check->fetchColumn()) {
            if ($status === 'approved') {
                $upd = $db->prepare(
                    "UPDATE blog_commenters
                     SET email = ?, status = 'approved', approved_at = ?, revoked_at = NULL, updated_at = ?
                     WHERE email_hash = ?"
                );
                $upd->execute([$email, $now, $now, $hash]);
            } else {
                $upd = $db->prepare(
                    "UPDATE blog_commenters
                     SET email = ?, status = 'revoked', revoked_at = ?, updated_at = ?
                     WHERE email_hash = ?"
                );
                $upd->execute([$email, $now, $now, $hash]);
            }
        } else {
            $ins = $db->prepare(
                "INSERT INTO blog_commenters (email_hash, email, display_name, status, approved_at, revoked_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([$hash, $email, $displayName, $status, $approvedAt, $revokedAt, $now]);
        }
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function sendModerationEmail(
        array $post,
        int $commentId,
        string $name,
        string $email,
        string $body,
        bool $isAutoApproved,
        ?int $parentId
    ): bool {
        $safeNameHeader = AntiSpamGate::sanitizeHeader($name);
        $postTitle = (string)$post['title'];
        $postUrl = AppConfig::baseUrl('/blog/' . $post['slug'] . '#comment-' . $commentId);

        $subjectPrefix = $isAutoApproved ? '[Blog Comment Posted]' : '[Blog Comment Pending]';
        $subject = "{$subjectPrefix} {$postTitle} — {$safeNameHeader}";

        $replyNote = $parentId !== null ? " (reply to comment #{$parentId})" : '';

        if ($isAutoApproved) {
            $rejectUrl = AppConfig::baseUrl('/blog/comment-action?token=' . urlencode(self::generateModerationToken($commentId, 'reject')));
            $revokeUrl = AppConfig::baseUrl('/blog/comment-action?token=' . urlencode(self::generateModerationToken($commentId, 'revoke')));

            $text = "Auto-approved comment posted on \"{$postTitle}\"{$replyNote}\n\n"
                . "From: {$name} <{$email}> (trusted email)\n"
                . "Comment #{$commentId}:\n{$body}\n\n"
                . "View post: {$postUrl}\n\n"
                . "Hide this comment: {$rejectUrl}\n"
                . "Hide & revoke auto-approval: {$revokeUrl}\n";

            $buttons = self::actionButton($rejectUrl, 'Hide Comment', '#7a7160')
                . ' ' . self::actionButton($revokeUrl, 'Hide & Revoke Auto-Approve', '#a8432f');
            $heading = 'New comment posted (trusted email)';
        } else {
            $approveUrl = AppConfig::baseUrl('/blog/comment-action?token=' . urlencode(self::generateModerationToken($commentId, 'approve')));
            $approveOnceUrl = AppConfig::baseUrl('/blog/comment-action?token=' . urlencode(self::generateModerationToken($commentId, 'approve_once')));
            $rejectUrl = AppConfig::baseUrl('/blog/comment-action?token=' . urlencode(self::generateModerationToken($commentId, 'reject')));

            $text = "New comment awaiting moderation on \"{$postTitle}\"{$replyNote}\n\n"
                . "From: {$name} <{$email}>\n"
                . "Comment #{$commentId}:\n{$body}\n\n"
                . "Approve & trust email for future comments: {$approveUrl}\n"
                . "Approve this comment only: {$approveOnceUrl}\n"
                . "Reject comment: {$rejectUrl}\n";

            $buttons = self::actionButton($approveUrl, 'Approve & Trust Email', '#3f6b53')
                . ' ' . self::actionButton($approveOnceUrl, 'Approve Once', '#556b5d')
                . ' ' . self::actionButton($rejectUrl, 'Reject', '#a8432f');
            $heading = 'New comment awaiting approval';
        }

        $safePostTitle = htmlspecialchars($postTitle, ENT_QUOTES, 'UTF-8');
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $safeBody = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        $safePostUrl = htmlspecialchars($postUrl, ENT_QUOTES, 'UTF-8');

        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</title></head>'
            . '<body style="margin:0;padding:24px;background:#f3efe3;color:#241f16;font-family:Georgia,serif;">'
            . '<div style="max-width:580px;margin:0 auto;background:#f3efe3;border:1px solid #d9cfb8;padding:28px;">'
            . '<p style="margin:0 0 12px;font-family:monospace;font-size:11px;letter-spacing:0.16em;text-transform:uppercase;color:#7a7160;">TECH &amp; ART WITH ERIC / COMMENTS</p>'
            . '<h1 style="margin:0 0 16px;font-family:Georgia,serif;font-style:italic;font-weight:normal;font-size:24px;color:#241f16;">' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</h1>'
            . '<p style="margin:0 0 6px;font-size:14px;color:#7a7160;">Post: <a href="' . $safePostUrl . '" style="color:#3f6b53;">' . $safePostTitle . '</a>' . htmlspecialchars($replyNote, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="margin:0 0 18px;font-size:14px;color:#7a7160;">From: <strong>' . $safeName . '</strong> (' . $safeEmail . ') &middot; #' . $commentId . '</p>'
            . '<div style="background:#ece4cf;border-left:3px solid #8ba38f;padding:14px 16px;margin:0 0 22px;font-size:16px;line-height:1.55;">' . $safeBody . '</div>'
            . '<p style="margin:0 0 16px;">' . $buttons . '</p>'
            . '<p style="margin:0;font-family:monospace;font-size:11px;color:#7a7160;">Links open a confirmation page so email security scanners cannot trigger actions automatically. Expires in 14 days.</p>'
            . '</div></body></html>';

        $replyTo = filter_var($email, FILTER_VALIDATE_EMAIL) ? AntiSpamGate::sanitizeHeader($email) : self::AUTHOR_EMAIL;
        return Mailer::send(self::AUTHOR_EMAIL, $subject, $text, $replyTo, $html);
    }

    private static function actionButton(string $url, string $label, string $bg): string
    {
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        return '<a href="' . $safeUrl . '" style="display:inline-block;margin:4px 6px 4px 0;background:' . $bg
            . ';color:#f3efe3;text-decoration:none;padding:10px 15px;font-family:monospace;font-size:11px;letter-spacing:0.06em;text-transform:uppercase;">'
            . $safeLabel . '</a>';
    }
}
