<?php
declare(strict_types=1);

namespace EricGitonga\Services;

final class MarkdownParser
{
    /**
     * Parse frontmatter and markdown body.
     */
    public static function parse(string $source): array
    {
        $meta = [];
        $body = $source;

        if (preg_match('/\A---\r?\n(.*?)\r?\n---\r?\n(.*)\Z/s', $source, $m)) {
            $front = $m[1];
            $body = trim($m[2]);
            foreach (explode("\n", $front) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, ':')) {
                    continue;
                }
                [$k, $v] = explode(':', $line, 2);
                $k = trim($k);
                $v = trim($v, " \t\n\r\0\x0B\"'");
                $meta[$k] = $v;
            }
        }

        $html = self::renderHtml($body);
        return [
            'meta' => $meta,
            'html' => $html,
            'raw_body' => $body,
        ];
    }

    public static function renderHtml(string $md): string
    {
        // Normalize line endings
        $md = str_replace(["\r\n", "\r"], "\n", $md);

        $placeholders = [];
        $stash = static function (string $html) use (&$placeholders): string {
            $key = "\x1eMDTOKEN_" . count($placeholders) . "\x1f";
            $placeholders[$key] = $html;
            return $key;
        };

        // 1. Extract fenced code blocks (supports 3 or 4 backticks) BEFORE all other transforms
        $md = (string)preg_replace_callback(
            '/^(`{3,})([a-zA-Z0-9_+-]*)[ \t]*\n(.*?)\n\1[ \t]*$/ms',
            static function ($m) use ($stash) {
                $lang = htmlspecialchars(strtolower($m[2]), ENT_QUOTES, 'UTF-8');
                $code = htmlspecialchars($m[3], ENT_QUOTES, 'UTF-8');
                $cls = $lang !== '' ? " class=\"language-{$lang}\"" : '';
                return "\n\n" . $stash("<pre><code{$cls}>{$code}</code></pre>") . "\n\n";
            },
            $md
        );

        // 2. Sanitize any raw embedded active scripts or frames (#32, M04)
        $md = (string)preg_replace(
            '/<\s*(?:script|iframe|object|embed|applet)[^>]*>.*?<\s*\/\s*(?:script|iframe|object|embed|applet)\s*>/is',
            '',
            $md
        );
        $md = (string)preg_replace(
            '/<\s*(?:script|iframe|object|embed|applet)[^>]*>/is',
            '',
            $md
        );

        // 3. Extract inline code spans (double-backtick then single-backtick)
        $md = (string)preg_replace_callback(
            '/``\s*(.+?)\s*``/s',
            static function ($m) use ($stash) {
                return $stash('<code>' . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</code>');
            },
            $md
        );
        $md = (string)preg_replace_callback(
            '/`([^`\n]+)`/',
            static function ($m) use ($stash) {
                return $stash('<code>' . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</code>');
            },
            $md
        );

        // Inline formatting helper (used for headings, paragraphs, lists, blockquotes)
        $formatInline = static function (string $text) use ($stash): string {
            // Images ![alt](url) BEFORE links [text](url), with protocol validation
            $text = (string)preg_replace_callback(
                '/!\[((?:\\\\\]|[^\]])*)\]\(([^)\s]+)\)/',
                static function ($m) use ($stash) {
                    $alt = htmlspecialchars(str_replace(['\[', '\]'], ['[', ']'], $m[1]), ENT_QUOTES, 'UTF-8');
                    $rawUrl = trim($m[2]);
                    if (!self::isSafeUrl($rawUrl, true)) {
                        return $alt;
                    }
                    $url = htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8');
                    return $stash("<img src=\"{$url}\" alt=\"{$alt}\" loading=\"lazy\">");
                },
                $text
            );

            // Links [text](url) with protocol validation (#32, M04)
            $text = (string)preg_replace_callback(
                '/\[([^\]]+)\]\(([^)]+)\)/',
                static function ($m) use ($stash) {
                    $label = $m[1];
                    $rawUrl = trim($m[2]);
                    if (!self::isSafeUrl($rawUrl, false)) {
                        return htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
                    }
                    // Allow bold/italic inside link text safely
                    $labelHtml = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
                    $labelHtml = (string)preg_replace('/\*\*([^\*\n]+)\*\*/', '<strong>$1</strong>', $labelHtml);
                    $labelHtml = (string)preg_replace('/(?<!\*)\*([^\*\n]+)\*(?!\*)/', '<em>$1</em>', $labelHtml);
                    $url = htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8');
                    return $stash("<a href=\"{$url}\">{$labelHtml}</a>");
                },
                $text
            );

            // Bold & Italic
            $text = (string)preg_replace('/\*\*([^\*\n]+)\*\*/', '<strong>$1</strong>', $text);
            $text = (string)preg_replace('/(?<!\*)\*([^\*\n]+)\*(?!\*)/', '<em>$1</em>', $text);

            return $text;
        };

        // 4. Process block-level elements line by line
        $lines = explode("\n", $md);
        $count = count($lines);
        $blocks = [];
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];
            $trimmed = trim($line);

            // Skip blank lines
            if ($trimmed === '') {
                $i++;
                continue;
            }

            // Stashed code block placeholder on its own line
            if (preg_match('/^\x1eMDTOKEN_\d+\x1f$/', $trimmed) && isset($placeholders[$trimmed])) {
                $blocks[] = $trimmed;
                $i++;
                continue;
            }

            // Horizontal rule
            if (preg_match('/^(?:---+|\*\*\*+)$/', $trimmed)) {
                $blocks[] = '<hr>';
                $i++;
                continue;
            }

            // Headings
            if (preg_match('/^(#{1,4})\s+(.*)$/', $trimmed, $hm)) {
                $level = strlen($hm[1]);
                $blocks[] = "<h{$level}>" . $formatInline($hm[2]) . "</h{$level}>";
                $i++;
                continue;
            }

            // Standalone image line -> semantic <figure> (with optional centred italic caption)
            if (preg_match('/^!\[((?:\\\\\]|[^\]])*)\]\(([^)\s]+)\)$/', $trimmed, $im)) {
                $alt = htmlspecialchars(str_replace(['\[', '\]'], ['[', ']'], $im[1]), ENT_QUOTES, 'UTF-8');
                $rawUrl = trim($im[2]);
                $captionHtml = '';

                // Look ahead past blank lines for a single-line standalone italic caption
                $nextIdx = $i + 1;
                while ($nextIdx < $count && trim($lines[$nextIdx]) === '') {
                    $nextIdx++;
                }
                if ($nextIdx < $count) {
                    $nextTrim = trim($lines[$nextIdx]);
                    $afterNextIsBlank = ($nextIdx + 1 >= $count) || trim($lines[$nextIdx + 1]) === '';
                    if ($afterNextIsBlank && preg_match('/^\*(?!\*)(.+?)\*+$/', $nextTrim, $cm)) {
                        $captionInner = rtrim($cm[1], '*');
                        $captionHtml = '<figcaption><em>' . $formatInline($captionInner) . '</em></figcaption>';
                        $i = $nextIdx;
                    }
                }

                if (self::isSafeUrl($rawUrl, true)) {
                    $url = htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8');
                    $blocks[] = "<figure class=\"post-figure\"><img src=\"{$url}\" alt=\"{$alt}\" loading=\"lazy\">{$captionHtml}</figure>";
                } elseif ($alt !== '') {
                    $blocks[] = "<p>{$alt}</p>";
                }
                $i++;
                continue;
            }

            // Blockquote (group consecutive > lines)
            if (preg_match('/^>\s?(.*)$/', $trimmed, $bm)) {
                $quoteLines = [$bm[1]];
                $i++;
                while ($i < $count && preg_match('/^>\s?(.*)$/', trim($lines[$i]), $bmNext)) {
                    $quoteLines[] = $bmNext[1];
                    $i++;
                }
                // Split internal blank quote lines into separate <p> elements
                $qParas = [];
                $cur = [];
                foreach ($quoteLines as $ql) {
                    if (trim($ql) === '') {
                        if ($cur) {
                            $qParas[] = '<p>' . $formatInline(implode('<br>', $cur)) . '</p>';
                            $cur = [];
                        }
                    } else {
                        $cur[] = $ql;
                    }
                }
                if ($cur) {
                    $qParas[] = '<p>' . $formatInline(implode('<br>', $cur)) . '</p>';
                }
                $blocks[] = '<blockquote>' . implode('', $qParas) . '</blockquote>';
                continue;
            }

            // Unordered list
            if (preg_match('/^[-*]\s+(.*)$/', $trimmed, $um)) {
                $items = ['<li>' . $formatInline($um[1]) . '</li>'];
                $i++;
                while ($i < $count && preg_match('/^[-*]\s+(.*)$/', trim($lines[$i]), $umNext)) {
                    $items[] = '<li>' . $formatInline($umNext[1]) . '</li>';
                    $i++;
                }
                $blocks[] = '<ul>' . implode('', $items) . '</ul>';
                continue;
            }

            // Ordered list
            if (preg_match('/^\d+\.\s+(.*)$/', $trimmed, $om)) {
                $items = ['<li>' . $formatInline($om[1]) . '</li>'];
                $i++;
                while ($i < $count && preg_match('/^\d+\.\s+(.*)$/', trim($lines[$i]), $omNext)) {
                    $items[] = '<li>' . $formatInline($omNext[1]) . '</li>';
                    $i++;
                }
                $blocks[] = '<ol>' . implode('', $items) . '</ol>';
                continue;
            }

            // Paragraph (collect until blank line or next block construct)
            $paraLines = [$trimmed];
            $i++;
            while ($i < $count) {
                $nextTrim = trim($lines[$i]);
                if (
                    $nextTrim === '' ||
                    (preg_match('/^\x1eMDTOKEN_\d+\x1f$/', $nextTrim) && isset($placeholders[$nextTrim])) ||
                    preg_match('/^(?:---+|\*\*\*+)$/', $nextTrim) ||
                    preg_match('/^#{1,4}\s+/', $nextTrim) ||
                    preg_match('/^>\s?/', $nextTrim) ||
                    preg_match('/^[-*]\s+/', $nextTrim) ||
                    preg_match('/^\d+\.\s+/', $nextTrim) ||
                    preg_match('/^!\[(?:\\\\\]|[^\]])*\]\([^)\s]+\)$/', $nextTrim)
                ) {
                    break;
                }
                $paraLines[] = $nextTrim;
                $i++;
            }
            $blocks[] = '<p>' . $formatInline(implode('<br>', $paraLines)) . '</p>';
        }

        $html = implode("\n\n", $blocks);

        // 5. Restore all stashed code blocks, inline code, images, and links (multi-pass for nested tokens)
        if ($placeholders) {
            for ($pass = 0; $pass < 5 && str_contains($html, "\x1eMDTOKEN_"); $pass++) {
                $html = strtr($html, $placeholders);
            }
        }

        return $html;
    }

    private static function isSafeUrl(string $rawUrl, bool $isImage): bool
    {
        if ($rawUrl === '') {
            return false;
        }
        // Reject dangerous schemes
        if (preg_match('/^(?:javascript|data|vbscript):/i', $rawUrl)) {
            return false;
        }
        // Images only allow site-relative paths or http(s)
        if ($isImage) {
            return str_starts_with($rawUrl, '/') || (bool)preg_match('/^https?:\/\//i', $rawUrl);
        }
        return true;
    }
}
