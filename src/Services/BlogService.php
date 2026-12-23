<?php
declare(strict_types=1);

namespace EricGitonga\Services;

use EricGitonga\Config\AppConfig;

final class BlogService
{
    public static function getAllPosts(): array
    {
        $dir = AppConfig::contentDir('blog');
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir . '/*.md') ?: [];
        $posts = [];
        foreach ($files as $file) {
            $content = (string)file_get_contents($file);
            $parsed = MarkdownParser::parse($content);
            $meta = $parsed['meta'];
            $slug = $meta['slug'] ?? pathinfo($file, PATHINFO_FILENAME);
            $date = $meta['date'] ?? date('Y-m-d', filemtime($file));
            $title = $meta['title'] ?? ucfirst(str_replace('-', ' ', $slug));

            $image = isset($meta['image']) && trim((string)$meta['image']) !== '' ? trim((string)$meta['image']) : null;
            $imageAlt = isset($meta['image_alt']) && trim((string)$meta['image_alt']) !== '' ? trim((string)$meta['image_alt']) : '';
            if (preg_match('/<img\b[^>]*\bsrc="([^"]+)"[^>]*>/i', $parsed['html'], $imgMatch)) {
                if ($image === null) {
                    $image = html_entity_decode($imgMatch[1], ENT_QUOTES, 'UTF-8');
                }
                if ($imageAlt === '' && preg_match('/\balt="([^"]*)"/i', $imgMatch[0], $altMatch)) {
                    $imageAlt = html_entity_decode($altMatch[1], ENT_QUOTES, 'UTF-8');
                }
            }
            if ($imageAlt === '') {
                $imageAlt = $title;
            }

            $posts[] = [
                'slug' => $slug,
                'title' => $title,
                'date' => $date,
                'excerpt' => $meta['excerpt'] ?? '',
                'image' => $image,
                'image_alt' => $imageAlt,
                'body_html' => $parsed['html'],
                'file' => basename($file),
            ];
        }

        usort($posts, fn($a, $b) => strcmp($b['date'], $a['date']));
        return $posts;
    }

    public static function getPost(string $slug): ?array
    {
        $posts = self::getAllPosts();
        foreach ($posts as $post) {
            if ($post['slug'] === $slug) {
                return $post;
            }
        }
        return null;
    }

    /**
     * Return chronological neighbours for a post (prev = older, next = newer).
     * getAllPosts() is sorted newest-first.
     *
     * @return array{prev: ?array, next: ?array}
     */
    public static function getAdjacentPosts(string $slug): array
    {
        $posts = self::getAllPosts();
        $count = count($posts);
        for ($i = 0; $i < $count; $i++) {
            if ($posts[$i]['slug'] === $slug) {
                return [
                    'prev' => ($i + 1 < $count) ? $posts[$i + 1] : null,
                    'next' => ($i - 1 >= 0) ? $posts[$i - 1] : null,
                ];
            }
        }
        return ['prev' => null, 'next' => null];
    }
}
