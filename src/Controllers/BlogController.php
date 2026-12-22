<?php
declare(strict_types=1);

namespace EricGitonga\Controllers;

use EricGitonga\Config\AppConfig;
use EricGitonga\Security\AntiSpamGate;
use EricGitonga\Services\BlogService;
use EricGitonga\Services\BlogSubscriberService;

final class BlogController
{
    public function index(): void
    {
        $posts = BlogService::getAllPosts();
        $title = 'Tech & Art with Eric';
        $description = 'Tech and art — software, photography, drawing, watercolour, and dudus.';
        $currentSection = 'blog';

        ob_start();
        require dirname(__DIR__) . '/Views/blog/index.php';
        $content = ob_get_clean();

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function post(array $params): void
    {
        $slug = $params['slug'] ?? '';
        $post = BlogService::getPost($slug);
        if ($post === null) {
            http_response_code(404);
            require dirname(__DIR__) . '/Views/404.php';
            return;
        }

        $adjacent = BlogService::getAdjacentPosts($slug);
        $prevPost = $adjacent['prev'];
        $nextPost = $adjacent['next'];

        $title = $post['title'] . ' — Tech & Art with Eric';
        $description = $post['excerpt'];
        $currentSection = 'blog';

        ob_start();
        require dirname(__DIR__) . '/Views/blog/post.php';
        $content = ob_get_clean();

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function subscribe(): void
    {
        if (!headers_sent()) header('Content-Type: application/json');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            if (!headers_sent()) http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Method not allowed']);
            return;
        }

        $ip = AntiSpamGate::resolveClientIp();
        $verify = AntiSpamGate::verifySubmission($_POST, $ip);
        if (!$verify['valid']) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => $verify['error']]);
            return;
        }

        $consent = (string)($_POST['dpa_consent'] ?? '');
        if ($consent !== 'yes' && $consent !== '1' && $consent !== 'true' && $consent !== 'on') {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Please accept the privacy notice to subscribe.']);
            return;
        }

        $email = (string)($_POST['email'] ?? '');
        $res = BlogSubscriberService::requestSubscription($email);
        if (!$res['success']) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => $res['error'] ?? 'Subscription failed.']);
            return;
        }

        echo json_encode([
            'success' => true,
            'message' => $res['message'],
        ]);
    }

    public function confirm(): void
    {
        $token = (string)($_GET['token'] ?? '');
        $result = BlogSubscriberService::confirmByToken($token);
        if (!$result['success']) {
            http_response_code(400);
        }

        $statusHeading = $result['success'] ? 'Subscription Confirmed' : 'Confirmation Link Invalid';
        $statusMessage = $result['message'];
        $statusOk = $result['success'];
        $title = $statusHeading . ' — Tech & Art with Eric';
        $description = 'Blog email subscription confirmation.';
        $currentSection = 'blog';

        ob_start();
        require dirname(__DIR__) . '/Views/blog/subscription-status.php';
        $content = ob_get_clean();

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function unsubscribe(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
        $result = BlogSubscriberService::unsubscribeByToken($token);

        if ($method === 'POST') {
            header('Content-Type: application/json');
            http_response_code($result['success'] ? 200 : 400);
            echo json_encode(['success' => $result['success'], 'message' => $result['message']]);
            return;
        }

        if (!$result['success']) {
            http_response_code(400);
        }

        $statusHeading = $result['success'] ? 'Unsubscribed' : 'Unsubscribe Link Invalid';
        $statusMessage = $result['message'];
        $statusOk = $result['success'];
        $title = $statusHeading . ' — Tech & Art with Eric';
        $description = 'Blog email unsubscribe.';
        $currentSection = 'blog';

        ob_start();
        require dirname(__DIR__) . '/Views/blog/subscription-status.php';
        $content = ob_get_clean();

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function adminImport(): void
    {
        if (!headers_sent()) header('Content-Type: application/json');
        if (!$this->requireAdminToken()) {
            return;
        }

        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload) || !isset($payload['subscribers']) || !is_array($payload['subscribers'])) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Expected JSON body with subscribers array.']);
            return;
        }

        $counts = BlogSubscriberService::importFromRows($payload['subscribers']);
        echo json_encode(array_merge(['success' => true], $counts));
    }

    public function adminNotify(): void
    {
        if (!headers_sent()) header('Content-Type: application/json');
        if (!$this->requireAdminToken()) {
            return;
        }

        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid JSON body.']);
            return;
        }

        $slug = trim((string)($payload['slug'] ?? ''));
        $mode = trim((string)($payload['mode'] ?? 'dry-run'));
        $testEmail = isset($payload['test_email']) ? (string)$payload['test_email'] : null;
        $force = !empty($payload['force']);

        $res = BlogSubscriberService::sendPostNotification($slug, $mode, $testEmail, $force);
        if (!$res['success']) {
            if (!headers_sent()) http_response_code(!empty($res['already_dispatched']) ? 409 : 400);
        }
        echo json_encode($res);
    }

    private function requireAdminToken(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            if (!headers_sent()) http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Method not allowed']);
            return false;
        }

        $configured = AppConfig::env('BLOG_ADMIN_TOKEN', '');
        if ($configured === '' || strlen($configured) < 32) {
            if (!headers_sent()) http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'BLOG_ADMIN_TOKEN is not configured on the server.']);
            return false;
        }

        $authHeader = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $m)) {
            if (!headers_sent()) http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Forbidden']);
            return false;
        }

        if (!hash_equals($configured, $m[1])) {
            if (!headers_sent()) http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Forbidden']);
            return false;
        }

        return true;
    }
}
