<?php
declare(strict_types=1);

namespace EricGitonga\Controllers;

use EricGitonga\Config\AppConfig;
use EricGitonga\Security\AntiSpamGate;
use EricGitonga\Services\BlogService;
use EricGitonga\Services\BlogSubscriberService;
use EricGitonga\Services\BlogCommentService;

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

        $commentTree = BlogCommentService::getApprovedTreeForSlug($slug);
        $commentCount = BlogCommentService::countApprovedForSlug($slug);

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

    public function submitComment(): void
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
            echo json_encode(['success' => false, 'error' => 'Please accept the privacy notice to post a comment.']);
            return;
        }

        $slug = (string)($_POST['slug'] ?? '');
        $name = (string)($_POST['name'] ?? '');
        $email = (string)($_POST['email'] ?? '');
        $body = (string)($_POST['message'] ?? '');
        $parentRaw = trim((string)($_POST['parent_id'] ?? ''));
        $parentId = ($parentRaw !== '' && ctype_digit($parentRaw)) ? (int)$parentRaw : null;

        $res = BlogCommentService::submitComment($slug, $name, $email, $body, $parentId);
        if (!$res['success']) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => $res['error'] ?? 'Comment could not be posted.']);
            return;
        }

        echo json_encode([
            'success' => true,
            'comment_id' => $res['comment_id'],
            'status' => $res['status'],
            'auto_approved' => $res['auto_approved'],
            'message' => $res['message'],
        ]);
    }

    public function commentModeration(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
        $verified = BlogCommentService::verifyModerationToken($token);

        $modShowConfirm = false;
        $modToken = $token;
        $modActionLabel = 'Confirm';
        $modComment = null;

        if ($verified === null) {
            if (!headers_sent()) http_response_code(400);
            $modOk = false;
            $modHeading = 'Moderation Link Invalid';
            $modMessage = 'This moderation link is invalid or has expired.';
        } else {
            $commentId = $verified['comment_id'];
            $action = $verified['action'];
            $modComment = BlogCommentService::getCommentById($commentId);

            if ($modComment === null) {
                if (!headers_sent()) http_response_code(404);
                $modOk = false;
                $modHeading = 'Comment Not Found';
                $modMessage = 'This comment no longer exists (it may have been pruned).';
            } elseif ($method === 'POST') {
                $res = match ($action) {
                    'approve' => BlogCommentService::approveComment($commentId, true),
                    'approve_once' => BlogCommentService::approveComment($commentId, false),
                    'reject' => BlogCommentService::rejectComment($commentId),
                    'revoke' => BlogCommentService::rejectAndRevoke($commentId),
                    default => ['success' => false, 'error' => 'Unknown action.'],
                };
                $modOk = !empty($res['success']);
                if (!$modOk && !headers_sent()) http_response_code(400);
                $modHeading = $modOk ? 'Moderation Complete' : 'Moderation Failed';
                $modMessage = (string)($res['message'] ?? $res['error'] ?? '');
                $modComment = BlogCommentService::getCommentById($commentId);
            } else {
                // GET never mutates state — protects against email scanner link prefetching
                $labels = [
                    'approve' => ['Approve & Trust Email', 'Approve this comment and allow future comments from this email to publish automatically.'],
                    'approve_once' => ['Approve This Comment Only', 'Approve only this comment without granting automatic approval to this email.'],
                    'reject' => ['Reject / Hide Comment', 'Hide this comment from public view.'],
                    'revoke' => ['Hide & Revoke Auto-Approve', 'Hide this comment and revoke automatic publishing for this email address.'],
                ];
                $modOk = true;
                $modShowConfirm = true;
                $modActionLabel = $labels[$action][0];
                $modHeading = 'Confirm: ' . $modActionLabel;
                $modMessage = $labels[$action][1];
            }
        }

        $title = $modHeading . ' — Tech & Art with Eric';
        $description = 'Blog comment moderation.';
        $currentSection = 'blog';

        ob_start();
        require dirname(__DIR__) . '/Views/blog/comment-moderation.php';
        $content = ob_get_clean();

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function adminCommentsList(): void
    {
        if (!headers_sent()) header('Content-Type: application/json');
        if (!$this->requireAdminToken()) {
            return;
        }

        $payload = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $type = trim((string)($payload['type'] ?? 'comments'));
        $status = trim((string)($payload['status'] ?? 'pending'));
        $slug = trim((string)($payload['slug'] ?? ''));
        $limit = (int)($payload['limit'] ?? 50);

        if ($type === 'commenters') {
            $rows = BlogCommentService::listCommenters($status === 'all' ? null : $status, $limit);
            echo json_encode(['success' => true, 'type' => 'commenters', 'count' => count($rows), 'commenters' => $rows]);
            return;
        }

        $rows = BlogCommentService::listComments($status, $slug !== '' ? $slug : null, $limit);
        echo json_encode(['success' => true, 'type' => 'comments', 'count' => count($rows), 'comments' => $rows]);
    }

    public function adminCommentsModerate(): void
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

        $action = trim((string)($payload['action'] ?? ''));
        $commentId = (int)($payload['comment_id'] ?? 0);
        $email = (string)($payload['email'] ?? '');

        $res = match ($action) {
            'approve' => BlogCommentService::approveComment($commentId, true),
            'approve_once' => BlogCommentService::approveComment($commentId, false),
            'reject' => BlogCommentService::rejectComment($commentId),
            'revoke' => BlogCommentService::rejectAndRevoke($commentId),
            'revoke_email' => BlogCommentService::setCommenterStatusByEmail($email, 'revoked'),
            'trust_email' => BlogCommentService::setCommenterStatusByEmail($email, 'approved'),
            default => ['success' => false, 'error' => 'Unknown moderation action.'],
        };

        if (empty($res['success']) && !headers_sent()) {
            http_response_code(400);
        }
        echo json_encode($res);
    }

    public function adminCommentsReply(): void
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
        $parentId = isset($payload['parent_id']) && $payload['parent_id'] !== null && $payload['parent_id'] !== ''
            ? (int)$payload['parent_id']
            : null;
        $body = (string)($payload['body'] ?? '');

        $res = BlogCommentService::postAuthorReply($slug, $parentId, $body);
        if (empty($res['success']) && !headers_sent()) {
            http_response_code(400);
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
