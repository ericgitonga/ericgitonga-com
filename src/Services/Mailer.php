<?php
declare(strict_types=1);

namespace EricGitonga\Services;

use EricGitonga\Config\AppConfig;

final class Mailer
{
    /**
     * Send an email via simulation log, Resend REST API, or PHP mail().
     * Supports optional HTML body and extra headers (e.g. List-Unsubscribe) (#64).
     *
     * @param array<string, string> $extraHeaders
     */
    public static function send(
        string $to,
        string $subject,
        string $body,
        string $replyTo = '',
        string $htmlBody = '',
        array $extraHeaders = []
    ): bool {
        $simulate = strtolower(AppConfig::env('SIMULATE_EMAILS', ''));
        if ($simulate === 'yes' || $simulate === 'true' || AppConfig::isPreview() || AppConfig::isTesting()) {
            $logFile = AppConfig::storageDir('logs/simulated_mail.log');
            $dir = dirname($logFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            // Rotate/truncate log if larger than 500KB to prevent indefinite accumulation (#30, H06)
            if (file_exists($logFile) && filesize($logFile) > 512000) {
                @rename($logFile, $logFile . '.old');
            }

            // Log minimized delivery metadata only — never retain message bodies or email local-parts (#59, M04)
            $eventId = 'sim_' . bin2hex(random_bytes(6));
            $toDomain = str_contains($to, '@') ? substr(strrchr($to, '@'), 1) : 'unknown';
            $safeSubject = preg_replace('/(\+?254|0\d{2})\d{4}(\d{3})/', '$1****$2', $subject);
            $safeSubject = preg_replace('/([A-Z0-9]{3})[A-Z0-9]{4,8}([A-Z0-9]{2})/', '$1****$2', (string)$safeSubject);
            $safeSubject = substr(preg_replace('/[\r\n]+/', ' ', (string)$safeSubject), 0, 80);

            $entry = sprintf(
                "[%s] EVENT: %s | TO_DOMAIN: %s | HAS_REPLY_TO: %s | HAS_HTML: %s | SUBJECT: %s | BODY_BYTES: %d\n",
                date('Y-m-d H:i:s'),
                $eventId,
                $toDomain,
                $replyTo !== '' ? 'yes' : 'no',
                $htmlBody !== '' ? 'yes' : 'no',
                $safeSubject,
                strlen($body)
            );
            file_put_contents($logFile, $entry, FILE_APPEND);
            return true;
        }

        // Live Resend REST API or standard PHP mail
        $resendKey = AppConfig::env('RESEND_API_KEY');
        if ($resendKey !== '') {
            return self::sendViaResend($resendKey, $to, $subject, $body, $replyTo, $htmlBody, $extraHeaders);
        }

        $safeFrom = str_replace(["\r", "\n"], '', AppConfig::env('FROM_EMAIL', 'Eric Gitonga <no-reply@ericgitonga.com>'));
        $headers = [
            'From: ' . $safeFrom,
            'Content-Type: text/plain; charset=UTF-8',
        ];
        if ($replyTo !== '') {
            $headers[] = 'Reply-To: ' . str_replace(["\r", "\n"], '', $replyTo);
        }
        foreach ($extraHeaders as $hk => $hv) {
            $cleanK = preg_replace('/[^A-Za-z0-9-]/', '', (string)$hk);
            $cleanV = str_replace(["\r", "\n"], '', (string)$hv);
            if ($cleanK !== '' && $cleanV !== '') {
                $headers[] = "{$cleanK}: {$cleanV}";
            }
        }

        return @mail($to, $subject, $body, implode("\r\n", $headers));
    }

    /**
     * @param array<string, string> $extraHeaders
     */
    private static function sendViaResend(
        string $apiKey,
        string $to,
        string $subject,
        string $body,
        string $replyTo,
        string $htmlBody = '',
        array $extraHeaders = []
    ): bool {
        $fromEmail = AppConfig::env('FROM_EMAIL', 'Eric Gitonga <hello@ericgitonga.com>');
        $payload = [
            'from' => $fromEmail,
            'to' => [$to],
            'subject' => $subject,
            'text' => $body,
        ];
        if ($replyTo !== '') {
            $payload['reply_to'] = $replyTo;
        }
        if ($htmlBody !== '') {
            $payload['html'] = $htmlBody;
        }
        if (!empty($extraHeaders)) {
            $cleanHeaders = [];
            foreach ($extraHeaders as $hk => $hv) {
                $cleanK = preg_replace('/[^A-Za-z0-9-]/', '', (string)$hk);
                $cleanV = str_replace(["\r", "\n"], '', (string)$hv);
                if ($cleanK !== '' && $cleanV !== '') {
                    $cleanHeaders[$cleanK] = $cleanV;
                }
            }
            if (!empty($cleanHeaders)) {
                $payload['headers'] = $cleanHeaders;
            }
        }

        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($code >= 200 && $code < 300);
    }
}
