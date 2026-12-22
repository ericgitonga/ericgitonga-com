<?php
declare(strict_types=1);

namespace EricGitonga\Security;

use EricGitonga\Config\AppConfig;
use EricGitonga\Config\Database;

final class AntiSpamGate
{
    public const MIN_SUBMISSION_SECONDS = 4;
    public const MAX_SUBMISSION_SECONDS = 7200; // 2 hours

    public static function generateProofToken(): array
    {
        $now = time();
        $salt = bin2hex(random_bytes(8));
        $secret = AppConfig::getHmacSecret();
        $raw = "{$now}:{$salt}";
        $sig = hash_hmac('sha256', $raw, $secret);
        return [
            'timestamp' => $now,
            'salt' => $salt,
            'signature' => $sig,
        ];
    }

    public static function verifySubmission(array $post, string $clientIp): array
    {
        // Layer 1: Disguised Text Honeypot (website)
        $hp = trim((string)($post['website'] ?? ''));
        if ($hp !== '') {
            return ['valid' => false, 'error' => 'Automated bot activity detected (hp)'];
        }

        // Layer 2: Signed Timestamp Time-Trap & Single-Use Replay Lock
        $ts = (int)($post['ts'] ?? 0);
        $salt = (string)($post['salt'] ?? '');
        $sig = (string)($post['sig'] ?? '');
        $now = time();

        if ($ts <= 0 || $salt === '' || $sig === '') {
            return ['valid' => false, 'error' => 'Missing security verification tokens'];
        }

        $expectedSig = hash_hmac('sha256', "{$ts}:{$salt}", AppConfig::getHmacSecret());
        if (!hash_equals($expectedSig, $sig)) {
            return ['valid' => false, 'error' => 'Invalid security signature'];
        }

        $elapsed = $now - $ts;
        if ($elapsed < self::MIN_SUBMISSION_SECONDS) {
            return ['valid' => false, 'error' => 'Form submitted too rapidly'];
        }
        if ($elapsed > self::MAX_SUBMISSION_SECONDS) {
            return ['valid' => false, 'error' => 'Form submission token expired'];
        }

        $db = Database::getPdo();
        // Check single-use replay
        $stmt = $db->prepare("SELECT 1 FROM used_signatures WHERE sig = ?");
        $stmt->execute([$sig]);
        if ($stmt->fetchColumn()) {
            return ['valid' => false, 'error' => 'Security token already used (replay rejected)'];
        }

        // Lock signature immediately
        $ins = $db->prepare("INSERT INTO used_signatures (sig, created_at) VALUES (?, ?)");
        $ins->execute([$sig, $now]);

        // Cleanup expired anti-spam signatures and rate-limit buckets (#59, H04)
        if (random_int(1, 50) === 1) {
            Database::pruneExpiredOperationalRecords($db, $now);
        }

        // Layer 3: Client-side interaction token (populated via JS)
        $proofToken = (string)($post['_proof'] ?? '');
        if ($proofToken === '' || !str_starts_with($proofToken, 'human_')) {
            return ['valid' => false, 'error' => 'Missing client interaction confirmation'];
        }

        // Layer 4: Heuristic Content & URL Filter
        $name = (string)($post['name'] ?? '');
        $email = (string)($post['email'] ?? '');
        $message = (string)($post['message'] ?? '');

        if (preg_match('~https?://|www\.~i', $name)) {
            return ['valid' => false, 'error' => 'Links are not permitted in the Name field'];
        }

        // Cap URLs in message <= 1
        $urlCount = preg_match_all('~https?://[^\s]+~i', $message, $m);
        if ($urlCount > 1) {
            return ['valid' => false, 'error' => 'Messages are limited to at most one link'];
        }

        // Block spam shorteners/tlds
        $blockedTlds = ['\.ru', '\.xyz', '\.top', '\.click', 'bit\.ly', 't\.me', 'telegra\.ph'];
        foreach ($blockedTlds as $tld) {
            if (preg_match('~' . $tld . '~i', $message)) {
                return ['valid' => false, 'error' => 'Message contains disallowed links or domains'];
            }
        }

        // Shouting detection: > 60% uppercase across >= 15 letters
        $letters = preg_replace('/[^a-zA-Z]/', '', $message);
        if (strlen($letters) >= 15) {
            $upper = preg_replace('/[^A-Z]/', '', $letters);
            if ((strlen($upper) / strlen($letters)) > 0.60) {
                return ['valid' => false, 'error' => 'Message rejected due to excessive capitalization'];
            }
        }

        // CamelCase bot names (e.g. EdwardWaw)
        if (preg_match('/^[A-Z][a-z]+[A-Z][a-z]+$/', trim($name))) {
            return ['valid' => false, 'error' => 'Invalid name format'];
        }

        // Layer 5: Atomic circuit-breaker Rate Limiting (per-IP <= 2/15min, <= 5/24h, global <= 15/1h) (#58, H03)
        $ipHash = hash_hmac('sha256', $clientIp, AppConfig::getHmacSecret());
        $currentHour = (int)floor($now / 3600);
        $window24hStart = $currentHour - 23; // inclusive rolling 24-hour window (24 hourly buckets)
        $window15m = (int)floor($now / 900);
        $key15m = substr($ipHash, 0, 48) . '_15m';

        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            // 1. Check per-IP 15-minute rate limit (<= 2 per 15 mins)
            $stmt15 = $db->prepare("SELECT count FROM spam_rate_limits WHERE ip_hash = ? AND window_hour = ?");
            $stmt15->execute([$key15m, $window15m]);
            if ((int)($stmt15->fetchColumn() ?: 0) >= 2) {
                if ($startedTx && $db->inTransaction()) {
                    $db->rollBack();
                }
                return ['valid' => false, 'error' => 'Rate limit exceeded (too many attempts in 15 minutes). Please try again later.'];
            }

            // 2. Check per-IP rolling 24-hour rate limit (<= 5 per 24 hours)
            $limitStmt = $db->prepare("SELECT COALESCE(SUM(count), 0) FROM spam_rate_limits WHERE ip_hash = ? AND window_hour >= ?");
            $limitStmt->execute([$ipHash, $window24hStart]);
            $ipDailyCount = (int)($limitStmt->fetchColumn() ?: 0);
            if ($ipDailyCount >= 5) {
                if ($startedTx && $db->inTransaction()) {
                    $db->rollBack();
                }
                return ['valid' => false, 'error' => 'Rate limit exceeded (24-hour quota reached). Please try again later.'];
            }

            // 3. Global circuit-breaker check (<= 15 per hour across all visitors)
            $globStmt = $db->prepare("SELECT COALESCE(SUM(count), 0) FROM spam_rate_limits WHERE window_hour = ? AND ip_hash NOT LIKE '%_15m'");
            $globStmt->execute([$currentHour]);
            $globalCount = (int)($globStmt->fetchColumn() ?: 0);
            if ($globalCount >= 15) {
                if ($startedTx && $db->inTransaction()) {
                    $db->rollBack();
                }
                return ['valid' => false, 'error' => 'Service is busy. Please try again in an hour.'];
            }

            // Atomically increment counters
            $driver = $db->getAttribute(\PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $inc = $db->prepare("INSERT INTO spam_rate_limits (ip_hash, window_hour, count) VALUES (?, ?, 1)
                    ON DUPLICATE KEY UPDATE count = count + 1");
            } else {
                $inc = $db->prepare("INSERT INTO spam_rate_limits (ip_hash, window_hour, count) VALUES (?, ?, 1)
                    ON CONFLICT(ip_hash, window_hour) DO UPDATE SET count = count + 1");
            }
            $inc->execute([$ipHash, $currentHour]);
            $inc->execute([$key15m, $window15m]);

            if ($startedTx && $db->inTransaction()) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return ['valid' => true, 'error' => ''];
    }

    public static function sanitizeHeader(string $val): string
    {
        // Layer 6: Strip CRLF, brackets, and quotes from email headers
        return preg_replace('/[\r\n<>",;]/', '', trim($val));
    }

    /**
     * Normalize an IP address and unwrap IPv4-mapped IPv6 addresses (e.g. ::ffff:104.21.66.51 -> 104.21.66.51).
     */
    public static function normalizeIp(string $ip): string
    {
        $ip = trim($ip);
        if ($ip === '') {
            return '';
        }
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return '';
        }
        if (strlen($bin) === 16 && substr($bin, 0, 12) === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff") {
            $v4 = @inet_ntop(substr($bin, 12));
            return $v4 !== false ? $v4 : '';
        }
        $norm = @inet_ntop($bin);
        return $norm !== false ? $norm : '';
    }

    /**
     * Check whether an IP falls within an IPv4 or IPv6 CIDR range.
     */
    public static function ipInCidr(string $ip, string $cidr): bool
    {
        $normIp = self::normalizeIp($ip);
        if ($normIp === '' || !str_contains($cidr, '/')) {
            return false;
        }
        [$subnet, $prefixStr] = explode('/', trim($cidr), 2);
        if ($prefixStr === '' || !ctype_digit($prefixStr)) {
            return false;
        }
        $normSubnet = self::normalizeIp($subnet);
        if ($normSubnet === '') {
            return false;
        }
        $ipBin = @inet_pton($normIp);
        $subnetBin = @inet_pton($normSubnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        $maxBits = strlen($ipBin) * 8;
        $prefix = (int)$prefixStr;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }
        $fullBytes = intdiv($prefix, 8);
        $remBits = $prefix % 8;
        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }
        if ($remBits > 0) {
            $mask = (0xFF << (8 - $remBits)) & 0xFF;
            if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check whether the direct peer IP belongs to Cloudflare's published proxy CIDRs
     * (https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6, #34).
     */
    public static function isTrustedCloudflareProxy(string $ip): bool
    {
        static $cfCidrs = [
            // Cloudflare IPv4
            '173.245.48.0/20',
            '103.21.244.0/22',
            '103.22.200.0/22',
            '103.31.4.0/22',
            '141.101.64.0/18',
            '108.162.192.0/18',
            '190.93.240.0/20',
            '188.114.96.0/20',
            '197.234.240.0/22',
            '198.41.128.0/17',
            '162.158.0.0/15',
            '104.16.0.0/13',
            '104.24.0.0/14',
            '172.64.0.0/13',
            '131.0.72.0/22',
            // Cloudflare IPv6
            '2400:cb00::/32',
            '2606:4700::/32',
            '2803:f800::/32',
            '2405:b500::/32',
            '2405:8100::/32',
            '2a06:98c0::/29',
            '2c0f:f248::/32',
        ];
        foreach ($cfCidrs as $cidr) {
            if (self::ipInCidr($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Resolve authoritative client IP. Trusts HTTP_CF_CONNECTING_IP strictly when
     * REMOTE_ADDR belongs to Cloudflare's published proxy CIDRs (#34).
     */
    public static function resolveClientIp(): string
    {
        $remoteRaw = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        $remote = self::normalizeIp($remoteRaw);
        if ($remote === '' || filter_var($remote, FILTER_VALIDATE_IP) === false) {
            return '127.0.0.1';
        }
        if (self::isTrustedCloudflareProxy($remote)) {
            $cfIp = self::normalizeIp((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
                return $cfIp;
            }
        }
        return $remote;
    }
}
