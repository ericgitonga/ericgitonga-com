<?php
declare(strict_types=1);

// Set testing environment
putenv('APP_ENV=testing');
putenv('APP_URL=https://preview.ericgitonga.com');
putenv('APP_HMAC_SECRET=test_secret_hmac_key_ericgitonga_2026_test_suite');
putenv('SIMULATE_EMAILS=yes');
putenv('DB_SQLITE_PATH=' . sys_get_temp_dir() . '/test_ericgitonga_' . uniqid() . '.sqlite');

$sessionDir = sys_get_temp_dir() . '/ericgitonga_sessions';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0775, true);
}
session_save_path($sessionDir);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use EricGitonga\Config\AppConfig;
use EricGitonga\Router;
use EricGitonga\Security\AntiSpamGate;
use EricGitonga\Services\DudusCatalogService;
use EricGitonga\Services\ShopService;
use EricGitonga\Services\CartService;
use EricGitonga\Services\MpesaLedger;
use EricGitonga\Services\BlogService;
use EricGitonga\Services\MarkdownParser;

CartService::startSession();

$passed = 0;
$failed = 0;

function it(string $description, callable $fn): void {
    global $passed, $failed;
    try {
        $fn();
        echo "  ✓ {$description}\n";
        $passed++;
    } catch (\Throwable $e) {
        echo "  ✗ {$description}: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
        $failed++;
    }
}

function assertTrue(bool $condition, string $msg = 'Expected condition to be true'): void {
    if (!$condition) throw new \RuntimeException($msg);
}

function assertEquals(mixed $expected, mixed $actual, string $msg = ''): void {
    if ($expected !== $actual) {
        throw new \RuntimeException($msg ?: sprintf("Expected %s, got %s", var_export($expected, true), var_export($actual, true)));
    }
}

echo "Running Unit Tests for ericgitonga-com (PHP 8.3 / Preview Architecture)...\n\n";

// ── 1. AppConfig & Preview Detection ────────────────────────────────────────
it('AppConfig detects preview and testing environment cleanly', function () {
    assertTrue(AppConfig::isTesting(), 'isTesting should be true');
    assertTrue(!AppConfig::isProduction(), 'isProduction should be false in testing');
    assertEquals('https://preview.ericgitonga.com', AppConfig::appUrl(), 'appUrl should match configured preview URL');
});

it('AppConfig::isPreview returns true when host starts with preview.', function () {
    $_SERVER['HTTP_HOST'] = 'preview.ericgitonga.com';
    assertTrue(AppConfig::isPreview(), 'Should detect preview host');
    unset($_SERVER['HTTP_HOST']);
});

// ── 2. MarkdownParser & BlogService ─────────────────────────────────────────
it('MarkdownParser extracts YAML frontmatter and renders markdown', function () {
    $src = "---\ntitle: Test Post\nslug: test-post\ndate: 2026-11-20\nexcerpt: A test excerpt\n---\n# Header 1\n\nThis is **bold** text and [link](https://ericgitonga.com).";
    $parsed = MarkdownParser::parse($src);
    assertEquals('Test Post', $parsed['meta']['title']);
    assertEquals('test-post', $parsed['meta']['slug']);
    assertTrue(str_contains($parsed['html'], '<h1>Header 1</h1>'), 'Renders h1');
    assertTrue(str_contains($parsed['html'], '<strong>bold</strong>'), 'Renders strong');
    assertTrue(str_contains($parsed['html'], '<a href="https://ericgitonga.com">link</a>'), 'Renders link');
});

it('BlogService loads markdown posts from content/blog', function () {
    $posts = BlogService::getAllPosts();
    assertTrue(count($posts) >= 1, 'Should find at least 1 post');
    $first = $posts[0];
    assertTrue(!empty($first['title']), 'Post title should be non-empty');
    assertTrue(!empty($first['slug']), 'Post slug should be non-empty');
    $bySlug = BlogService::getPost($first['slug']);
    assertEquals($first['title'], $bySlug['title'], 'getPost should return matching post');
});

// ── 3. DudusCatalogService ──────────────────────────────────────────────────
it('DudusCatalogService ingests card_index.json and normalizes species data', function () {
    $all = DudusCatalogService::getAll();
    assertTrue(count($all) >= 20, 'Should load at least 20 species cards from card_index.json');
    $sample = $all[0];
    assertTrue(!empty($sample['id']), 'Dudu should have an id');
    assertTrue(!empty($sample['common_name']), 'Dudu should have a common name');
    assertTrue(!empty($sample['order']), 'Dudu should have an order');
    assertTrue(!empty($sample['blurb']), 'Dudu should have blurb content');

    // Test getById
    $found = DudusCatalogService::getById($sample['id']);
    assertEquals($sample['common_name'], $found['common_name']);

    // Test getByOrder
    $inOrder = DudusCatalogService::getByOrder($sample['order']);
    assertTrue(count($inOrder) >= 1, 'Should find species in order');

    // Test search
    $results = DudusCatalogService::search($sample['common_name']);
    assertTrue(count($results) >= 1, 'Search by common name should return results');
});

// ── 4. ShopService & Pricing Matrix ─────────────────────────────────────────
it('ShopService enforces 30% discount on non-Dudu collections', function () {
    $catalogue = ShopService::loadCatalogue();
    assertTrue(count($catalogue) >= 10, 'Catalogue should load photos');

    // Find a Dudu photo and a Daguerreotypes photo
    $duduPhoto = null;
    $dagPhoto = null;
    foreach ($catalogue as $p) {
        if ($p['collection'] === 'dudu' && $duduPhoto === null) $duduPhoto = $p;
        if ($p['collection'] === 'daguerreotypes' && $dagPhoto === null) $dagPhoto = $p;
    }

    assertTrue($duduPhoto !== null, 'Dudu photo should exist in catalogue');
    assertTrue($dagPhoto !== null, 'Daguerreotypes photo should exist in catalogue');

    // Base A4 price is 15,000 KES
    $duduA4Price = ShopService::getPrintPrice($duduPhoto['id'], 'A4');
    assertEquals(15000, $duduA4Price, 'Dudu A4 price should be base price 15,000');

    // Daguerreotypes A4 price is discounted by 30% -> 10,500 KES
    $dagA4Price = ShopService::getPrintPrice($dagPhoto['id'], 'A4');
    assertEquals(10500, $dagA4Price, 'Daguerreotypes A4 price should be 10,500 (30% off 15,000)');

    // Verify sizes table for Daguerreotypes
    $dagSizes = ShopService::getSizesForCollection('daguerreotypes');
    assertEquals(10500, $dagSizes['A4']['price'], 'A4 size price in Daguerreotypes should be 10,500');
    assertEquals(17500, $dagSizes['A3']['price'], 'A3 size price in Daguerreotypes should be 17,500 (30% off 25,000)');
    assertEquals(70000, $dagSizes['A0']['price'], 'A0 size price in Daguerreotypes should be 70,000 (30% off 100,000)');
});

// ── 5. CartService & Price Revalidation ─────────────────────────────────────
it('CartService manages items and revalidates prices against server tables', function () {
    CartService::clear();
    assertEquals(0, CartService::itemCount(), 'Cart should start empty');

    $catalogue = ShopService::loadCatalogue();
    $sample = array_values($catalogue)[0];

    // Add item
    $added = CartService::addItem($sample['id'], 'print', 'A4', 2);
    assertTrue($added, 'Item should be added to cart');
    assertEquals(2, CartService::itemCount(), 'Item count should be 2');

    // Tamper test: attempt to tamper with session price directly
    $_SESSION['cart'][0]['unit_price'] = 10; // Try to set price to 10 KES!
    $revalidated = CartService::getCart();
    assertTrue($revalidated[0]['unit_price'] >= 10500, 'Price must be revalidated back to authentic catalog price');

    // Update quantity
    CartService::updateQty(0, 3);
    assertEquals(3, CartService::itemCount(), 'Quantity should be updated to 3');

    // Remove item
    CartService::removeItem(0);
    assertEquals(0, CartService::itemCount(), 'Cart should be empty after removal');
});

// ── 6. MpesaLedger Anti-Replay Engine ───────────────────────────────────────
it('MpesaLedger validates code format and locks against replay attacks', function () {
    $code = 'QA' . rand(1000000, 9999999) . 'X';
    $res1 = MpesaLedger::checkAndRecord($code, 'customer@example.com', 15000);
    assertTrue($res1['success'], 'First registration of fresh M-Pesa code should succeed');

    // Second registration of exact same code must fail closed
    $res2 = MpesaLedger::checkAndRecord($code, 'other@example.com', 15000);
    assertTrue(!$res2['success'], 'Replay submission of identical M-Pesa code must fail');
    assertTrue(str_contains($res2['error'], 'already been registered'), 'Error must specify replay detection');

    // Invalid format must fail
    $invalid = MpesaLedger::checkAndRecord('123', 'bad@example.com', 1000);
    assertTrue(!$invalid['success'], 'Short/invalid code must be rejected');
});

// ── 7. AntiSpamGate: All 7 Security Layers ──────────────────────────────────
it('AntiSpamGate rejects disguised honeypot submission (Layer 1)', function () {
    $post = [
        'website' => 'http://spambot.example.com', // Filled honeypot!
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'message' => 'Hello there',
    ];
    $res = AntiSpamGate::verifySubmission($post, '10.194.1.100');
    assertTrue(!$res['valid'], 'Honeypot submission must be rejected');
    assertTrue(str_contains($res['error'], 'Automated bot activity'), 'Error should identify honeypot');
});

it('AntiSpamGate rejects submissions completed in under 4 seconds (Layer 2)', function () {
    $token = AntiSpamGate::generateProofToken();
    $post = [
        'website' => '',
        'ts' => time(), // 0 seconds elapsed!
        'salt' => $token['salt'],
        'sig' => $token['signature'],
        '_proof' => 'human_token_12345',
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'message' => 'Hello there message',
    ];
    $res = AntiSpamGate::verifySubmission($post, '10.194.1.101');
    assertTrue(!$res['valid'], 'Submission under 4s must be rejected');
    assertTrue(str_contains($res['error'], 'too rapidly'), 'Error should identify rapid submission');
});

it('AntiSpamGate locks signatures against single-use replay attacks (Layer 2)', function () {
    $token = AntiSpamGate::generateProofToken();
    // Simulate 5 seconds elapsed
    $post = [
        'website' => '',
        'ts' => time() - 5,
        'salt' => $token['salt'],
        'sig' => hash_hmac('sha256', (time() - 5) . ':' . $token['salt'], AppConfig::getHmacSecret()),
        '_proof' => 'human_token_valid',
        'name' => 'Jane Smith',
        'email' => 'jane@example.com',
        'message' => 'Genuine inquiry message here.',
    ];
    $res1 = AntiSpamGate::verifySubmission($post, '10.194.1.102');
    assertTrue($res1['valid'], 'First legitimate submission must succeed: ' . $res1['error']);

    // Second submission with exact same signature must be rejected!
    $res2 = AntiSpamGate::verifySubmission($post, '10.194.1.102');
    assertTrue(!$res2['valid'], 'Replay submission of used signature must fail');
    assertTrue(str_contains($res2['error'], 'already used'), 'Error should indicate replay rejection');
});

it('AntiSpamGate enforces heuristic content filters: links in name, spam TLDs, shouting (Layer 4)', function () {
    $token = AntiSpamGate::generateProofToken();
    $basePost = [
        'website' => '',
        'ts' => time() - 6,
        'salt' => $token['salt'],
        'sig' => hash_hmac('sha256', (time() - 6) . ':' . $token['salt'], AppConfig::getHmacSecret()),
        '_proof' => 'human_token_valid',
        'email' => 'test@example.com',
    ];

    // Link in name
    $p1 = array_merge($basePost, ['name' => 'Check https://spam.com', 'message' => 'Normal message']);
    $r1 = AntiSpamGate::verifySubmission($p1, '10.194.1.103');
    assertTrue(!$r1['valid'], 'Link in name must be rejected');

    // Multiple links in message (> 1)
    $token2 = AntiSpamGate::generateProofToken();
    $p2 = array_merge($basePost, [
        'ts' => time() - 6,
        'salt' => $token2['salt'],
        'sig' => hash_hmac('sha256', (time() - 6) . ':' . $token2['salt'], AppConfig::getHmacSecret()),
        'name' => 'Valid Name',
        'message' => 'See https://link1.com and also https://link2.com'
    ]);
    $r2 = AntiSpamGate::verifySubmission($p2, '10.194.1.104');
    assertTrue(!$r2['valid'], 'Multiple links in message must be rejected');

    // ALL-CAPS shouting (>60%)
    $token3 = AntiSpamGate::generateProofToken();
    $p3 = array_merge($basePost, [
        'ts' => time() - 6,
        'salt' => $token3['salt'],
        'sig' => hash_hmac('sha256', (time() - 6) . ':' . $token3['salt'], AppConfig::getHmacSecret()),
        'name' => 'Valid Name',
        'message' => 'BUY OUR CRYPTO NOW THIS IS AN URGENT SPECIAL DEAL'
    ]);
    $r3 = AntiSpamGate::verifySubmission($p3, '10.194.1.105');
    assertTrue(!$r3['valid'], 'Excessive uppercase shouting must be rejected');
});

it('AntiSpamGate sanitizes email headers against injection (Layer 6)', function () {
    $injected = "John Doe\r\nBcc: victim@example.com\n<script>";
    $clean = AntiSpamGate::sanitizeHeader($injected);
    assertTrue(!str_contains($clean, "\r"), 'Must strip carriage returns');
    assertTrue(!str_contains($clean, "\n"), 'Must strip newlines');
    assertTrue(!str_contains($clean, "<"), 'Must strip brackets');
});

// ── 8. Router Dispatching ───────────────────────────────────────────────────
it('Router dispatches static and dynamic routes', function () {
    $router = new Router();
    $matched = false;
    $extractedSlug = '';

    $router->get('/blog/{slug}', function ($params) use (&$matched, &$extractedSlug) {
        $matched = true;
        $extractedSlug = $params['slug'];
    });

    $router->dispatch('GET', '/blog/my-awesome-post');
    assertTrue($matched, 'Route should match');
    assertEquals('my-awesome-post', $extractedSlug, 'Dynamic param should be extracted correctly');
});

// ── 9. Media Manifest ────────────────────────────────────────────────────────
it('MediaService returns complete manifest for Dudus, Daguerreotypes, Daubs, and Drops', function () {
    $manifest = \EricGitonga\Services\MediaService::getManifest();
    assertTrue(is_array($manifest), 'Manifest should be array');
    assertTrue(isset($manifest['plates']), 'Manifest should have plates');
    assertTrue(isset($manifest['plates']['dudus']), 'Plates should have dudus');
    assertTrue(isset($manifest['plates']['daguerreotypes']), 'Plates should have daguerreotypes');
    assertTrue(isset($manifest['plates']['daubs']), 'Plates should have daubs');
    assertTrue(isset($manifest['plates']['drops']), 'Plates should have drops');
    assertTrue(count($manifest['plates']['drops']) >= 1, 'Drops must have at least 1 album');
    assertTrue(count($manifest['plates']['daubs']) >= 3, 'Daubs must have at least 3 albums');
    assertTrue(count($manifest['plates']['daguerreotypes']) >= 3, 'Daguerreotypes must have at least 3 albums');
    assertTrue(count($manifest['plates']['dudus']) >= 3, 'Dudus must have at least 3 albums');
});

// ── 10. Unified Navbar Structure ─────────────────────────────────────────────
it('Navbar renders exact plates on left and utility links on right across all layouts', function () {
    $currentSection = 'daubs';
    ob_start();
    require dirname(__DIR__) . '/src/Views/layouts/navbar.php';
    $renderedNavbar = ob_get_clean();

    // Plates on left
    assertTrue(str_contains($renderedNavbar, 'DUDUS'), 'Contains DUDUS plate');
    assertTrue(str_contains($renderedNavbar, 'DAGUERREOTYPES'), 'Contains DAGUERREOTYPES plate');
    assertTrue(str_contains($renderedNavbar, 'DAUBS'), 'Contains DAUBS plate');
    assertTrue(str_contains($renderedNavbar, 'DIFFS'), 'Contains DIFFS plate');
    assertTrue(str_contains($renderedNavbar, 'DROPS'), 'Contains DROPS plate');

    // Utility links on right
    assertTrue(str_contains($renderedNavbar, 'Bio'), 'Contains Bio link');
    assertTrue(str_contains($renderedNavbar, 'Blog'), 'Contains Blog link');
    assertTrue(str_contains($renderedNavbar, 'Shop'), 'Contains Shop link');
    assertTrue(str_contains($renderedNavbar, 'Contact'), 'Contains Contact link');

    // No topbar-home
    assertTrue(!str_contains($renderedNavbar, 'topbar-home'), 'Must not contain old topbar-home');

    // Active state highlighting
    assertTrue(str_contains($renderedNavbar, 'aria-current="page">DAUBS</a>'), 'DAUBS should have aria-current');
});

it('Diffs view lists all active portfolio platforms including Societies Elections', function () {
    ob_start();
    require dirname(__DIR__) . '/src/Views/hub/diffs.php';
    $renderedDiffs = ob_get_clean();

    assertTrue(str_contains($renderedDiffs, 'https://ndingifoundation.org'), 'Contains Ndingi Foundation');
    assertTrue(str_contains($renderedDiffs, 'https://www.menletstalk.co.ke'), 'Contains Men Let\'s Talk');
    assertTrue(str_contains($renderedDiffs, 'https://www.busherianbiasharas.com'), 'Contains Busherian Biasharas');
    assertTrue(str_contains($renderedDiffs, 'https://elections.ericgitonga.com'), 'Contains Societies Elections');
    assertTrue(str_contains($renderedDiffs, 'societies<span class="slash">/</span>elections'), 'Contains societies/elections label');
});

// ── 11. Security & Kenya DPA 2019 Remediations (#24-#32) ─────────────────────
it('AntiSpamGate enforces per-IP 15-minute rate quota (<= 2 / 15m)', function () {
    $ip = '10.194.2.55';
    // 1st submission
    $t1 = AntiSpamGate::generateProofToken();
    $p1 = [
        'website' => '',
        'ts' => time() - 5,
        'salt' => $t1['salt'],
        'sig' => hash_hmac('sha256', (time() - 5) . ':' . $t1['salt'], AppConfig::getHmacSecret()),
        '_proof' => 'human_token_1',
        'name' => 'Alice One',
        'email' => 'alice@example.com',
        'message' => 'First message',
    ];
    $r1 = AntiSpamGate::verifySubmission($p1, $ip);
    assertTrue($r1['valid'], '1st submission from IP must succeed');

    // 2nd submission
    $t2 = AntiSpamGate::generateProofToken();
    $p2 = [
        'website' => '',
        'ts' => time() - 5,
        'salt' => $t2['salt'],
        'sig' => hash_hmac('sha256', (time() - 5) . ':' . $t2['salt'], AppConfig::getHmacSecret()),
        '_proof' => 'human_token_2',
        'name' => 'Alice Two',
        'email' => 'alice@example.com',
        'message' => 'Second message',
    ];
    $r2 = AntiSpamGate::verifySubmission($p2, $ip);
    assertTrue($r2['valid'], '2nd submission from IP must succeed');

    // 3rd submission from same IP must be rate-limited
    $t3 = AntiSpamGate::generateProofToken();
    $p3 = [
        'website' => '',
        'ts' => time() - 5,
        'salt' => $t3['salt'],
        'sig' => hash_hmac('sha256', (time() - 5) . ':' . $t3['salt'], AppConfig::getHmacSecret()),
        '_proof' => 'human_token_3',
        'name' => 'Alice Three',
        'email' => 'alice@example.com',
        'message' => 'Third message',
    ];
    $r3 = AntiSpamGate::verifySubmission($p3, $ip);
    assertTrue(!$r3['valid'], '3rd submission from IP in 15m must be rate-limited');
    assertTrue(str_contains($r3['error'], 'Rate limit exceeded'), 'Must report rate limit');
});

it('MarkdownParser strips javascript: protocols and active scripts (M04)', function () {
    $xssLink = '[Click me](javascript:alert(1)) and [Good](https://ericgitonga.com)';
    $parsed = \EricGitonga\Services\MarkdownParser::renderHtml($xssLink);
    assertTrue(!str_contains($parsed, 'href="javascript:'), 'Must not render javascript: href');
    assertTrue(str_contains($parsed, 'Click me'), 'Must render anchor text safely');
    assertTrue(str_contains($parsed, 'href="https://ericgitonga.com"'), 'Must render valid link');

    $scriptMd = "Hello <script>alert('xss')</script> world";
    $parsedScript = \EricGitonga\Services\MarkdownParser::renderHtml($scriptMd);
    assertTrue(!str_contains($parsedScript, '<script>'), 'Must strip script tags');

    $iframeMd = "Before <iframe src=\"https://evil.example\"></iframe> after";
    $parsedIframe = \EricGitonga\Services\MarkdownParser::renderHtml($iframeMd);
    assertTrue(!str_contains($parsedIframe, '<iframe'), 'Must strip iframe tags');

    $badImg = '![Evil](javascript:alert(1))';
    $parsedBadImg = \EricGitonga\Services\MarkdownParser::renderHtml($badImg);
    assertTrue(!str_contains($parsedBadImg, 'javascript:'), 'Must block unsafe image protocols');
});

it('MarkdownParser preserves fenced code blocks and renders images, lists, blockquotes, and hr', function () {
    $md = <<<'MD'
```python
# A Python comment must NOT become an h1
x = 2 * 3 * 4

print(x)
```

![Sample photo](/assets/blog/sample/img-01.jpg)

1. First item
2. Second item

> Line one
> Line two

---
MD;
    $html = MarkdownParser::renderHtml($md);
    assertTrue(str_contains($html, '<pre><code class="language-python">'), 'Renders language class on code block');
    assertTrue(str_contains($html, '# A Python comment must NOT become an h1'), 'Preserves # comment inside code block');
    assertTrue(!str_contains($html, '<h1>'), 'Does not turn code comment into h1');
    assertTrue(str_contains($html, 'x = 2 * 3 * 4'), 'Preserves asterisks inside code block');
    assertTrue(!str_contains($html, '<em>'), 'Does not turn code multiplication into em');
    assertTrue(str_contains($html, '<figure class="post-figure"><img src="/assets/blog/sample/img-01.jpg" alt="Sample photo" loading="lazy"></figure>'), 'Renders figure image');
    assertTrue(str_contains($html, '<ol><li>First item</li><li>Second item</li></ol>'), 'Renders ordered list');
    assertTrue(str_contains($html, '<blockquote><p>Line one<br>Line two</p></blockquote>'), 'Groups consecutive blockquote lines');
    assertTrue(str_contains($html, '<hr>'), 'Renders horizontal rule');

    // Standalone image + italic caption pairs into semantic <figure><figcaption>
    $capMd = "![Spittlebug](/assets/blog/welcome/img-01.jpg)\n\n*Adult spittlebug howdy! Photograph by Eric Gitonga*";
    $capHtml = MarkdownParser::renderHtml($capMd);
    assertTrue(
        str_contains($capHtml, '<figure class="post-figure"><img src="/assets/blog/welcome/img-01.jpg" alt="Spittlebug" loading="lazy"><figcaption><em>Adult spittlebug howdy! Photograph by Eric Gitonga</em></figcaption></figure>'),
        'Pairs standalone italic line into centered figcaption'
    );

    // Bold paragraph after image must NOT become a figcaption
    $boldMd = "![Chart](/assets/blog/sample/chart.png)\n\n**Point of note:** bold text";
    $boldHtml = MarkdownParser::renderHtml($boldMd);
    assertTrue(!str_contains($boldHtml, '<figcaption>'), 'Does not treat bold paragraph as figcaption');
    assertTrue(str_contains($boldHtml, '<strong>Point of note:</strong> bold text'), 'Renders bold paragraph separately');

    // Rendered welcome post includes italic figcaption and centered CSS
    $ctrl = new \EricGitonga\Controllers\BlogController();
    ob_start();
    $ctrl->post(['slug' => 'welcome']);
    $welcomeHtml = ob_get_clean();
    assertTrue(str_contains($welcomeHtml, '<figcaption><em>Adult spittlebug howdy! Photograph by Eric Gitonga</em></figcaption>'), 'Welcome post renders italic figcaption');
    assertTrue(str_contains($welcomeHtml, 'text-align: center;'), 'Blog post CSS centers figcaption');
});

it('BlogService matches canonical source posts with self-hosted images and zero Substack remnants', function () {
    $root = dirname(__DIR__);
    $canonicalDir = $root . '/content/blog';
    $hubPostsDir = $root . '/apps/hub/blog/posts';
    $canonicalFiles = glob($canonicalDir . '/*.md') ?: [];
    sort($canonicalFiles);
    assertTrue(count($canonicalFiles) >= 1, 'Expected at least 1 canonical markdown post');

    // Derive expected slugs and files dynamically from canonical source (no hardcoded counts)
    $expectedSlugs = [];
    $expectedFiles = [];
    foreach ($canonicalFiles as $file) {
        $parsed = MarkdownParser::parse((string)file_get_contents($file));
        $slug = $parsed['meta']['slug'] ?? pathinfo($file, PATHINFO_FILENAME);
        $expectedSlugs[] = $slug;
        $expectedFiles[basename($file)] = $file;
    }
    assertEquals(count($expectedSlugs), count(array_unique($expectedSlugs)), 'Canonical slugs must be unique');

    // Verify hub markdown mirror matches canonical source byte-for-byte with no stale files
    $hubFiles = glob($hubPostsDir . '/*.md') ?: [];
    $hubMap = [];
    foreach ($hubFiles as $hf) {
        $hubMap[basename($hf)] = $hf;
    }
    assertEquals(array_keys($expectedFiles), array_keys($hubMap), 'Hub markdown mirror filenames must match content/blog/');
    foreach ($expectedFiles as $name => $canonPath) {
        assertEquals(
            file_get_contents($canonPath),
            file_get_contents($hubMap[$name]),
            "Hub mirror out of sync for {$name}"
        );
    }

    $posts = BlogService::getAllPosts();
    $actualSlugs = array_column($posts, 'slug');
    $sortedExpected = $expectedSlugs;
    $sortedActual = $actualSlugs;
    sort($sortedExpected);
    sort($sortedActual);
    assertEquals($sortedExpected, $sortedActual, 'BlogService slugs must match canonical source slugs');

    // Verify newest-first ordering
    for ($i = 0; $i < count($posts) - 1; $i++) {
        assertTrue($posts[$i]['date'] >= $posts[$i + 1]['date'], 'Posts must be sorted newest-first');
    }

    assertTrue(!is_dir($root . '/public/blog'), 'public/blog/ directory must NOT exist (Apache .htaccess collision)');

    foreach ($posts as $p) {
        assertTrue(!empty($p['title']), "Post {$p['slug']} must have title");
        assertTrue(!empty($p['date']), "Post {$p['slug']} must have date");
        assertTrue(!empty($p['excerpt']), "Post {$p['slug']} must have excerpt");
        assertTrue(!empty($p['image']) && str_starts_with($p['image'], '/assets/blog/'), "Post {$p['slug']} must expose local featured image");
        assertTrue(!empty($p['body_html']), "Post {$p['slug']} must have body_html");
        assertTrue(is_file($root . '/apps/hub/blog/' . $p['slug'] . '.html'), "Missing generated hub HTML for {$p['slug']}");

        // Zero Substack CDN hotlinks, CTA buttons, or leftover parser tokens
        $html = $p['body_html'];
        assertTrue(!str_contains($html, 'MDTOKEN_'), "Post {$p['slug']} must not contain unrestored MDTOKEN");
        assertTrue(!str_contains($html, 'substackcdn.com'), "Post {$p['slug']} must not hotlink substackcdn.com");
        assertTrue(!str_contains($html, 'bucketeer-'), "Post {$p['slug']} must not hotlink bucketeer S3");
        assertTrue(!str_contains($html, 'substack-post-media'), "Post {$p['slug']} must not hotlink substack-post-media");
        assertTrue(!str_contains($html, 'Subscribe now'), "Post {$p['slug']} must not contain Subscribe now CTA");
        assertTrue(!str_contains($html, 'Leave a comment'), "Post {$p['slug']} must not contain Leave a comment CTA");

        // Every local /assets/blog/... image must exist on BOTH public/ and apps/hub/
        if (preg_match_all('#src="(/assets/blog/[^"]+)"#', $html, $matches)) {
            foreach ($matches[1] as $imgPath) {
                assertTrue(is_file($root . '/public' . $imgPath), "Missing public image: {$imgPath}");
                assertTrue(is_file($root . '/apps/hub' . $imgPath), "Missing hub image: {$imgPath}");
            }
        }
    }
});

it('RSS feeds are byte-identical and contain the exact canonical post URLs', function () {
    $root = dirname(__DIR__);
    $expectedLinks = array_map(
        static fn($p) => 'https://ericgitonga.com/blog/' . $p['slug'],
        BlogService::getAllPosts()
    );
    sort($expectedLinks);

    $pubFeed = $root . '/public/feed.xml';
    $hubFeed = $root . '/apps/hub/feed.xml';
    assertTrue(is_file($pubFeed), "Missing RSS feed: {$pubFeed}");
    assertTrue(is_file($hubFeed), "Missing RSS feed: {$hubFeed}");
    assertEquals(file_get_contents($pubFeed), file_get_contents($hubFeed), 'public/feed.xml and apps/hub/feed.xml must match byte-for-byte');

    foreach ([$pubFeed, $hubFeed] as $feedPath) {
        $xml = simplexml_load_file($feedPath);
        assertTrue($xml !== false, "Invalid XML in {$feedPath}");
        $links = [];
        foreach ($xml->channel->item as $item) {
            $links[] = (string)$item->link;
        }
        sort($links);
        assertEquals($expectedLinks, $links, "RSS links in {$feedPath} must match canonical posts");
    }
});

it('BlogService::getAdjacentPosts and post view render 3-column bottom navigation', function () {
    $posts = BlogService::getAllPosts();
    assertTrue(count($posts) >= 3, 'Need at least 3 posts to verify adjacent navigation');

    $newestSlug = $posts[0]['slug'];
    $secondSlug = $posts[1]['slug'];
    $midSlug = $posts[intdiv(count($posts), 2)]['slug'];
    $oldestSlug = $posts[count($posts) - 1]['slug'];

    // Newest post: no Next, Previous = second newest
    $newest = BlogService::getAdjacentPosts($newestSlug);
    assertEquals(null, $newest['next'], 'Newest post must have no Next');
    assertTrue($newest['prev'] !== null, 'Newest post must have a Previous');
    assertEquals($secondSlug, $newest['prev']['slug']);

    // Middle post: both Previous (older) and Next (newer)
    $mid = BlogService::getAdjacentPosts($midSlug);
    assertTrue($mid['prev'] !== null, 'Middle post must have a Previous');
    assertTrue($mid['next'] !== null, 'Middle post must have a Next');
    assertTrue($mid['prev']['date'] <= $mid['next']['date'], 'Previous must be older than Next');

    // Oldest post: no Previous, Next exists
    $oldest = BlogService::getAdjacentPosts($oldestSlug);
    assertEquals(null, $oldest['prev'], 'Oldest post must have no Previous');
    assertTrue($oldest['next'] !== null, 'Oldest post must have a Next');

    // Rendered middle post view includes all three nav controls
    $ctrl = new \EricGitonga\Controllers\BlogController();
    ob_start();
    $ctrl->post(['slug' => $midSlug]);
    $rendered = ob_get_clean();
    assertTrue(str_contains($rendered, 'post-nav-top'), 'Renders top post navigation');
    assertEquals(2, substr_count($rendered, '← Previous'), 'Renders ← Previous at top and bottom');
    assertEquals(2, substr_count($rendered, '↑ Back to Blog'), 'Renders ↑ Back to Blog at top and bottom');
    assertEquals(2, substr_count($rendered, 'Next →'), 'Renders Next → at top and bottom');
    assertTrue(!str_contains($rendered, 'class="breadcrumb"'), 'Replaces top breadcrumb with 3-column post nav');
});

it('Shared release version is synchronized across root VERSION, CHANGELOG.md, and apps/dudus manifests', function () {
    $root = dirname(__DIR__);
    $rootVersion = trim((string)file_get_contents($root . '/VERSION'));
    assertTrue($rootVersion !== '', 'Root VERSION must be non-empty');

    $changelog = (string)file_get_contents($root . '/CHANGELOG.md');
    assertTrue(
        (bool)preg_match('/^## \[' . preg_quote($rootVersion, '/') . '\]/m', $changelog),
        "CHANGELOG.md must contain heading for v{$rootVersion}"
    );

    $dudusVersion = trim((string)file_get_contents($root . '/apps/dudus/VERSION'));
    assertEquals($rootVersion, $dudusVersion, 'apps/dudus/VERSION must match root VERSION');

    $dudusPkg = json_decode((string)file_get_contents($root . '/apps/dudus/package.json'), true);
    assertEquals($rootVersion, $dudusPkg['version'] ?? null, 'apps/dudus/package.json version must match root VERSION');

    $dudusLock = json_decode((string)file_get_contents($root . '/apps/dudus/package-lock.json'), true);
    assertEquals($rootVersion, $dudusLock['version'] ?? null, 'apps/dudus/package-lock.json root version must match root VERSION');
    assertEquals($rootVersion, $dudusLock['packages']['']['version'] ?? null, 'apps/dudus/package-lock.json packages[""] version must match root VERSION');
});

it('Database schema initializes orders table and stores order atomically', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $orderId = 'ord_test_' . bin2hex(random_bytes(4));
    $stmt = $db->prepare("INSERT INTO orders (order_id, customer_name, customer_email, customer_phone, mpesa_code_preview, amount, status, delivery_address, items_json, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 'pending_verification', ?, ?, ?)");
    $stmt->execute([
        $orderId,
        'Test Customer',
        'test@example.com',
        '0722123456',
        'QA1***5D',
        15000,
        'Nairobi, Kenya',
        json_encode([['title' => 'Sample Print', 'qty' => 1]]),
        time(),
    ]);

    $fetch = $db->prepare("SELECT * FROM orders WHERE order_id = ?");
    $fetch->execute([$orderId]);
    $order = $fetch->fetch();
    assertTrue(!empty($order), 'Order must be persisted in database');
    assertEquals('Test Customer', $order['customer_name']);
    assertEquals('pending_verification', $order['status']);
    assertEquals(15000, (int)$order['amount']);
});

it('AntiSpamGate::resolveClientIp trusts CF-Connecting-IP strictly from published Cloudflare CIDRs (#34)', function () {
    $origRemote = $_SERVER['REMOTE_ADDR'] ?? null;
    $origCf = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null;
    try {
        // Untrusted peer attempting to spoof CF-Connecting-IP -> ignored
        $_SERVER['REMOTE_ADDR'] = '41.90.42.10';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.99';
        assertTrue(!AntiSpamGate::isTrustedCloudflareProxy('41.90.42.10'), 'Ordinary ISP IP is not a Cloudflare proxy');
        assertEquals('41.90.42.10', AntiSpamGate::resolveClientIp());

        // Trusted Cloudflare IPv4 proxy -> resolves visitor IP
        $_SERVER['REMOTE_ADDR'] = '104.21.66.51';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '102.215.32.7';
        assertTrue(AntiSpamGate::isTrustedCloudflareProxy('104.21.66.51'), 'Cloudflare IPv4 CIDR is trusted');
        assertEquals('102.215.32.7', AntiSpamGate::resolveClientIp());

        // Trusted Cloudflare IPv6 proxy -> resolves visitor IPv6
        $_SERVER['REMOTE_ADDR'] = '2606:4700:3030::6815:4233';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '2c0f:fe38:2201::42';
        assertTrue(AntiSpamGate::isTrustedCloudflareProxy('2606:4700:3030::6815:4233'), 'Cloudflare IPv6 CIDR is trusted');
        assertEquals('2c0f:fe38:2201::42', AntiSpamGate::resolveClientIp());

        // Dual-stack IPv4-mapped IPv6 Cloudflare peer -> unwraps cleanly
        $_SERVER['REMOTE_ADDR'] = '::ffff:172.67.156.250';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '::ffff:197.232.10.22';
        assertEquals('197.232.10.22', AntiSpamGate::resolveClientIp());

        // Malformed CF-Connecting-IP from Cloudflare proxy -> falls back to REMOTE_ADDR
        $_SERVER['REMOTE_ADDR'] = '172.67.156.250';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = 'bad-ip-header';
        assertEquals('172.67.156.250', AntiSpamGate::resolveClientIp());

        // Missing REMOTE_ADDR -> defaults to 127.0.0.1
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP']);
        assertEquals('127.0.0.1', AntiSpamGate::resolveClientIp());
    } finally {
        if ($origRemote === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $origRemote;
        }
        if ($origCf === null) {
            unset($_SERVER['HTTP_CF_CONNECTING_IP']);
        } else {
            $_SERVER['HTTP_CF_CONNECTING_IP'] = $origCf;
        }
    }
});

// ── 12. PHP Cutover Readiness & Audit Remediations (#54-#59) ────────────────
it('Production cutover assets: Drops manifest, Dudus photos, and ShopService URL resolution (#55)', function () {
    $root = dirname(__DIR__);
    // Drops URLs exist in public/media/drops/Drops/
    $manifest = json_decode((string)file_get_contents($root . '/content/media/manifest.json'), true);
    $drops = $manifest['plates']['drops'] ?? [];
    assertTrue(count($drops) >= 1, 'Manifest must contain drops plate');
    foreach ($drops as $album) {
        assertTrue(str_starts_with($album['cover'], '/media/drops/'), 'Drops cover must use /media/drops/');
        assertTrue(is_file($root . '/public' . $album['cover']), 'Missing drops cover: ' . $album['cover']);
        foreach ($album['images'] as $img) {
            assertTrue(str_starts_with($img['url'], '/media/drops/'), 'Drops image must use /media/drops/');
            assertTrue(is_file($root . '/public' . $img['url']), 'Missing drops image: ' . $img['url']);
        }
    }

    // All Dudus card photos exist in public/photos/
    foreach (DudusCatalogService::getAll() as $card) {
        $imgUrl = $card['image_url'] ?? '';
        assertTrue($imgUrl !== '' && is_file($root . '/public' . $imgUrl), "Missing dudu card photo for {$card['id']}: {$imgUrl}");
    }

    // ShopService populates src/thumb/thumb_sm and honors SHOP_MEDIA_BASE_URL
    $catalogue = ShopService::loadCatalogue();
    assertTrue(count($catalogue) > 0, 'Shop catalogue must load');
    $first = array_values($catalogue)[0];
    assertTrue($first['src'] !== '', 'Shop photo src must be non-empty');
    assertTrue($first['thumb'] !== '', 'Shop photo thumb must be non-empty');

    putenv('SHOP_MEDIA_BASE_URL=https://media.ericgitonga.com/shop-catalogue');
    try {
        assertEquals(
            'https://media.ericgitonga.com/shop-catalogue/thumbs/or-001.jpg',
            ShopService::resolveAssetUrl('/static/images/catalogue/thumbs/or-001.jpg'),
            'Should rewrite missing local shop path to SHOP_MEDIA_BASE_URL'
        );
    } finally {
        putenv('SHOP_MEDIA_BASE_URL');
    }
});

it('H01 & M01: failed order insert rolls back mpesa_codes and schema tracks order_id + notification_status (#56)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $code = 'RB' . rand(1000000, 9999999) . 'Z';
    $orderId = 'ord_rb_' . bin2hex(random_bytes(4));

    $db->beginTransaction();
    $rec = MpesaLedger::checkAndRecord($code, 'rollback@example.com', 15000, $orderId, $db);
    assertTrue($rec['success'], 'Ledger insert inside transaction should succeed');
    // Simulate order persistence failure -> roll back enclosing transaction
    $db->rollBack();

    $hash = hash_hmac('sha256', strtoupper($code), AppConfig::getHmacSecret());
    $chk = $db->prepare("SELECT COUNT(*) FROM mpesa_codes WHERE code_hash = ?");
    $chk->execute([$hash]);
    assertEquals(0, (int)$chk->fetchColumn(), 'Rolled-back payment reference must not remain locked');

    // Retry with same code succeeds and links order_id + notification_status
    $db->beginTransaction();
    $rec2 = MpesaLedger::checkAndRecord($code, 'rollback@example.com', 15000, $orderId, $db);
    assertTrue($rec2['success'], 'Retry after rollback must succeed');
    $ins = $db->prepare("INSERT INTO orders (order_id, customer_name, customer_email, customer_phone, mpesa_code_preview, amount, status, notification_status, delivery_address, items_json, created_at)
        VALUES (?, 'Retry User', 'retry@example.com', '0722000001', ?, 15000, 'pending_verification', 'pending', 'Nairobi', '[]', ?)");
    $ins->execute([$orderId, $rec2['code_preview'], time()]);
    $db->commit();

    $chk2 = $db->prepare("SELECT order_id FROM mpesa_codes WHERE code_hash = ?");
    $chk2->execute([$hash]);
    assertEquals($orderId, (string)$chk2->fetchColumn(), 'mpesa_codes.order_id must link to order');

    $ordChk = $db->prepare("SELECT notification_status FROM orders WHERE order_id = ?");
    $ordChk->execute([$orderId]);
    assertEquals('pending', (string)$ordChk->fetchColumn(), 'orders.notification_status must be persisted');
});

it('H02: privacy notices accurately disclose email/service providers and omit categorical claims (#57)', function () {
    $root = dirname(__DIR__);
    foreach ([
        $root . '/src/Views/layouts/modal-contact.php',
        $root . '/src/Views/shop/checkout.php',
        $root . '/apps/hub/index.html',
    ] as $path) {
        $txt = (string)file_get_contents($path);
        assertTrue(!str_contains($txt, 'never shared with third parties'), "{$path} must not claim never shared with third parties");
        assertTrue(!str_contains($txt, 'never sold, shared with third parties'), "{$path} must not claim never sold/shared with third parties");
        assertTrue(str_contains($txt, 'Resend'), "{$path} should disclose email processor category (Resend)");
        assertTrue(str_contains($txt, 'gitonga@gmail.com'), "{$path} should list data-rights contact");
    }
});

it('H03 & H04: AntiSpamGate enforces rolling 24h IP quota and prunes expired operational records (#58, #59)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $now = time();
    $currentHour = (int)floor($now / 3600);
    $ip = '10.194.9.88';
    $ipHash = hash_hmac('sha256', $ip, AppConfig::getHmacSecret());

    // Seed 5 submissions from 5 hours ago (same rolling 24h window, different hourly bucket)
    $seed = $db->prepare("INSERT INTO spam_rate_limits (ip_hash, window_hour, count) VALUES (?, ?, ?)");
    $seed->execute([$ipHash, $currentHour - 5, 5]);

    $tok = AntiSpamGate::generateProofToken();
    $post = [
        'website' => '',
        'ts' => $now - 6,
        'salt' => $tok['salt'],
        'sig' => hash_hmac('sha256', ($now - 6) . ':' . $tok['salt'], AppConfig::getHmacSecret()),
        '_proof' => 'human_24h_check',
        'name' => 'Quota Tester',
        'email' => 'quota@example.com',
        'message' => 'Testing rolling 24 hour limit.',
    ];
    $res = AntiSpamGate::verifySubmission($post, $ip);
    assertTrue(!$res['valid'], '6th submission within rolling 24h must be blocked');
    assertTrue(str_contains($res['error'], '24-hour'), 'Error should report 24-hour quota');

    // Seed expired signature, expired _15m bucket, expired hourly bucket, and one active row
    $oldSig = 'expired_sig_' . bin2hex(random_bytes(4));
    $db->prepare("INSERT INTO used_signatures (sig, created_at) VALUES (?, ?)")->execute([$oldSig, $now - 90000]);
    $old15m = substr($ipHash, 0, 48) . '_15m';
    $old15Bucket = (int)floor(($now - 90000) / 900);
    $seed->execute([$old15m, $old15Bucket, 2]);
    $oldHrHash = 'expired_hr_' . bin2hex(random_bytes(4));
    $seed->execute([$oldHrHash, $currentHour - 60, 3]);

    $pruned = \EricGitonga\Config\Database::pruneExpiredOperationalRecords($db, $now);
    assertTrue($pruned['used_signatures'] >= 1, 'Should prune expired used_signatures');
    assertTrue($pruned['rate_15m'] >= 1, 'Should prune expired _15m rate buckets');
    assertTrue($pruned['rate_hourly'] >= 1, 'Should prune expired hourly rate buckets');

    // Active 5-hour-old bucket must still exist
    $stillThere = $db->prepare("SELECT count FROM spam_rate_limits WHERE ip_hash = ? AND window_hour = ?");
    $stillThere->execute([$ipHash, $currentHour - 5]);
    assertEquals(5, (int)$stillThere->fetchColumn(), 'Active 24h bucket must be preserved');
});

it('M04: Mailer simulation logs omit message bodies and email local-parts (#59)', function () {
    $logFile = AppConfig::storageDir('logs/simulated_mail.log');
    if (is_file($logFile)) {
        @unlink($logFile);
    }
    $secretBody = 'PRIVATE_STREET_ADDRESS_42_NAIROBI_' . uniqid();
    $ok = \EricGitonga\Services\Mailer::send('secretuser@example.com', 'Test Order #ord_1234', $secretBody, 'buyer@example.com');
    assertTrue($ok, 'Simulated send must succeed');
    assertTrue(is_file($logFile), 'Simulation log file must be created');
    $log = (string)file_get_contents($logFile);
    assertTrue(str_contains($log, 'EVENT: sim_'), 'Log must contain synthetic event ID');
    assertTrue(str_contains($log, 'TO_DOMAIN: example.com'), 'Log must contain recipient domain only');
    assertTrue(!str_contains($log, 'secretuser@example.com'), 'Log must NOT contain full email address');
    assertTrue(!str_contains($log, $secretBody), 'Log must NOT retain correspondence body');
});

// ── 13. Self-Hosted Blog Email Subscriptions (#63-#66) ──────────────────────
it('BlogSubscriberService double opt-in, expiry, anti-enumeration, and idempotent unsubscribe (#64)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $email = 'reader_' . bin2hex(random_bytes(3)) . '@example.com';

    // Invalid email rejected
    $bad = \EricGitonga\Services\BlogSubscriberService::requestSubscription('not-an-email', '2026-12-22', $db);
    assertTrue(!$bad['success'], 'Invalid email must be rejected');

    // Valid request creates pending row with hashed confirm token
    $req = \EricGitonga\Services\BlogSubscriberService::requestSubscription($email, '2026-12-22', $db);
    assertTrue($req['success'], 'Subscription request must succeed');
    assertTrue(!empty($req['confirm_token']), 'Testing mode returns confirm token');
    $token = (string)$req['confirm_token'];

    // Invalid token format rejected
    $inv = \EricGitonga\Services\BlogSubscriberService::confirmByToken('bad-token', $db);
    assertTrue(!$inv['success'], 'Invalid token must fail');

    // Valid token activates subscriber
    $conf = \EricGitonga\Services\BlogSubscriberService::confirmByToken($token, $db);
    assertTrue($conf['success'], 'Valid confirm token must activate subscriber');
    assertEquals('confirmed', $conf['status']);

    // Reusing consumed token fails
    $reuse = \EricGitonga\Services\BlogSubscriberService::confirmByToken($token, $db);
    assertTrue(!$reuse['success'], 'Consumed token must not confirm twice');

    // Re-subscribing active address returns identical anti-enumeration message without downgrading
    $dup = \EricGitonga\Services\BlogSubscriberService::requestSubscription($email, '2026-12-22', $db);
    assertTrue($dup['success'] && $dup['already_active'], 'Already active returns anti-enumeration success');

    // Fetch unsub token & unsubscribe idempotently
    $hash = \EricGitonga\Services\BlogSubscriberService::emailHash($email);
    $stmt = $db->prepare("SELECT status, unsub_token FROM blog_subscribers WHERE email_hash = ?");
    $stmt->execute([$hash]);
    $row = $stmt->fetch();
    assertEquals('active', $row['status'], 'Subscriber must stay active');

    $unsub1 = \EricGitonga\Services\BlogSubscriberService::unsubscribeByToken((string)$row['unsub_token'], $db);
    assertTrue($unsub1['success'] && $unsub1['status'] === 'unsubscribed', 'Unsubscribe succeeds');
    $unsub2 = \EricGitonga\Services\BlogSubscriberService::unsubscribeByToken((string)$row['unsub_token'], $db);
    assertTrue($unsub2['success'] && $unsub2['status'] === 'unsubscribed', 'Unsubscribe is idempotent');

    // Expired confirm token rejected & abandoned pending pruned
    $expEmail = 'expired_' . bin2hex(random_bytes(3)) . '@example.com';
    $expReq = \EricGitonga\Services\BlogSubscriberService::requestSubscription($expEmail, '2026-12-22', $db);
    $expHash = \EricGitonga\Services\BlogSubscriberService::emailHash($expEmail);
    $db->prepare("UPDATE blog_subscribers SET confirm_expires_at = ? WHERE email_hash = ?")
        ->execute([time() - 700000, $expHash]);
    $expConf = \EricGitonga\Services\BlogSubscriberService::confirmByToken((string)$expReq['confirm_token'], $db);
    assertTrue(!$expConf['success'] && $expConf['status'] === 'expired', 'Expired token must be rejected');

    $pruned = \EricGitonga\Config\Database::pruneExpiredOperationalRecords($db, time());
    assertTrue($pruned['abandoned_subscribers'] >= 1, 'Should prune abandoned pending subscriber');
});

it('BlogSubscriberService CSV import skips disabled/invalid/unsubscribed and never reactivates (#64, #66)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $unsubEmail = 'stayunsub_' . bin2hex(random_bytes(3)) . '@example.com';
    $freshEmail = 'freshimport_' . bin2hex(random_bytes(3)) . '@example.com';
    $disabledEmail = 'disabled_' . bin2hex(random_bytes(3)) . '@example.com';

    // Create an unsubscribed reader
    $r = \EricGitonga\Services\BlogSubscriberService::requestSubscription($unsubEmail, '2026-12-22', $db);
    \EricGitonga\Services\BlogSubscriberService::confirmByToken((string)$r['confirm_token'], $db);
    $h = \EricGitonga\Services\BlogSubscriberService::emailHash($unsubEmail);
    $utStmt = $db->prepare("SELECT unsub_token FROM blog_subscribers WHERE email_hash = ?");
    $utStmt->execute([$h]);
    \EricGitonga\Services\BlogSubscriberService::unsubscribeByToken((string)$utStmt->fetchColumn(), $db);

    $res = \EricGitonga\Services\BlogSubscriberService::importFromRows([
        ['email' => 'bad@@email', 'email_disabled' => 'false'],
        ['email' => $disabledEmail, 'email_disabled' => 'true'],
        ['email' => $unsubEmail, 'email_disabled' => 'false'],
        ['email' => $freshEmail, 'email_disabled' => 'false'],
        ['email' => $freshEmail, 'email_disabled' => 'false'],
    ], $db);

    assertEquals(1, $res['imported'], 'Should import exactly 1 fresh email');
    assertEquals(1, $res['skipped_invalid'], 'Should skip 1 invalid email');
    assertEquals(1, $res['skipped_disabled'], 'Should skip 1 disabled email');
    assertEquals(1, $res['skipped_unsubscribed'], 'Should never reactivate unsubscribed email');
    assertEquals(1, $res['skipped_existing'], 'Should skip duplicate active email');
});

it('BlogSubscriberService sendPostNotification supports dry-run, test, send, and double-send guard (#64, #66)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $posts = BlogService::getAllPosts();
    $slug = $posts[0]['slug'];

    $dry = \EricGitonga\Services\BlogSubscriberService::sendPostNotification($slug, 'dry-run', null, false, $db);
    assertTrue($dry['success'] && $dry['mode'] === 'dry-run', 'dry-run succeeds');
    assertTrue($dry['recipient_count'] >= 1, 'Should see active subscriber(s)');

    $test = \EricGitonga\Services\BlogSubscriberService::sendPostNotification($slug, 'test', 'preview@example.com', false, $db);
    assertTrue($test['success'] && $test['sent_count'] === 1, 'test mode sends single email');

    $send = \EricGitonga\Services\BlogSubscriberService::sendPostNotification($slug, 'send', null, false, $db);
    assertTrue($send['success'] && $send['sent_count'] >= 1, 'live send dispatches to active subscribers');

    $repeat = \EricGitonga\Services\BlogSubscriberService::sendPostNotification($slug, 'send', null, false, $db);
    assertTrue(!$repeat['success'] && !empty($repeat['already_dispatched']), 'Blocks accidental double-send');

    $forced = \EricGitonga\Services\BlogSubscriberService::sendPostNotification($slug, 'send', null, true, $db);
    assertTrue($forced['success'], 'Allows explicit --force resend');
});

it('BlogController renders double opt-in subscribe form on index and posts and fails closed on admin endpoints (#65, #66)', function () {
    $ctrl = new \EricGitonga\Controllers\BlogController();

    ob_start();
    $ctrl->index();
    $indexHtml = ob_get_clean();
    assertTrue(str_contains($indexHtml, '<h1>Tech &amp; Art with Eric</h1>'), 'Blog index renders Tech & Art with Eric heading');
    assertTrue(str_contains($indexHtml, '<title>Tech &amp; Art with Eric</title>'), 'Blog index uses Tech & Art with Eric page title');
    assertTrue(str_contains($indexHtml, 'class="post-featured"'), 'Blog index renders featured hero post');
    assertTrue(str_contains($indexHtml, '/assets/blog/welcome/img-01.jpg'), 'Blog index displays newest post featured image');
    assertTrue(str_contains($indexHtml, 'class="post-grid"'), 'Blog index renders 2-column grid for subsequent posts');
    assertTrue(str_contains($indexHtml, 'class="post-thumb"'), 'Blog index renders thumbnails next to subsequent post titles');
    assertTrue(str_contains($indexHtml, 'action="/api/blog/subscribe"'), 'Blog index contains subscribe form');
    assertTrue(preg_match('/<section class="blog-subscribe".*?<\/section>/s', $indexHtml, $subMatch) === 1, 'Blog index renders subscribe section');
    $subscribeBoxHtml = $subMatch[0];
    assertTrue(str_contains($subscribeBoxHtml, 'one-click unsubscribe anytime.'), 'Subscribe box ends at unsubscribe anytime');
    assertTrue(!str_contains($subscribeBoxHtml, 'or follow via'), 'Subscribe box does not offer RSS option');
    assertTrue(str_contains($subscribeBoxHtml, 'hosting and email service providers,'), 'Subscribe form discloses email service providers without naming Resend');
    assertTrue(!str_contains($subscribeBoxHtml, '(such as Resend)'), 'Subscribe form does not name Resend');

    $posts = BlogService::getAllPosts();
    ob_start();
    $ctrl->post(['slug' => $posts[0]['slug']]);
    $postHtml = ob_get_clean();
    assertTrue(str_contains($postHtml, '— Tech &amp; Art with Eric</title>'), 'Blog post title includes Tech & Art with Eric');
    assertTrue(str_contains($postHtml, 'action="/api/blog/subscribe"'), 'Blog post contains subscribe form');

    // Admin endpoint fails closed (503) when BLOG_ADMIN_TOKEN is unset
    $origMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $origAuth = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
    putenv('BLOG_ADMIN_TOKEN=');
    $_ENV['BLOG_ADMIN_TOKEN'] = '';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    unset($_SERVER['HTTP_AUTHORIZATION']);
    try {
        ob_start();
        $ctrl->adminNotify();
        $out = json_decode(ob_get_clean(), true);
        assertTrue(is_array($out) && !$out['success'], 'adminNotify fails closed without token');
        assertTrue(str_contains((string)($out['error'] ?? ''), 'BLOG_ADMIN_TOKEN'), 'Reports missing BLOG_ADMIN_TOKEN');

        putenv('BLOG_ADMIN_TOKEN=' . str_repeat('a', 40));
        $_ENV['BLOG_ADMIN_TOKEN'] = str_repeat('a', 40);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer wrong_token';
        ob_start();
        $ctrl->adminNotify();
        $out2 = json_decode(ob_get_clean(), true);
        assertTrue(is_array($out2) && !$out2['success'] && ($out2['error'] ?? '') === 'Forbidden', 'Rejects invalid Bearer token');
    } finally {
        putenv('BLOG_ADMIN_TOKEN');
        unset($_ENV['BLOG_ADMIN_TOKEN']);
        if ($origMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $origMethod;
        if ($origAuth === null) unset($_SERVER['HTTP_AUTHORIZATION']); else $_SERVER['HTTP_AUTHORIZATION'] = $origAuth;
    }
});

it('BlogCommentService enforces pending-first moderation, trusted auto-approval, revocation, and 1 plain-text URL cap (#79)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $db->exec('DELETE FROM blog_comments');
    $db->exec('DELETE FROM blog_commenters');

    // 1. Rejects 2 URLs, allows 1 plain-text URL
    $twoUrls = \EricGitonga\Services\BlogCommentService::submitComment(
        'welcome',
        'Amina Wanjiku',
        'amina@example.com',
        'Check https://example.com and https://other.example.org',
        null,
        $db
    );
    assertTrue(!$twoUrls['success'], 'Rejects comment with 2 URLs');

    $twoWww = \EricGitonga\Services\BlogCommentService::submitComment(
        'welcome',
        'Amina Wanjiku',
        'amina@example.com',
        'Check https://example.com and www.other.example.org',
        null,
        $db
    );
    assertTrue(!$twoWww['success'], 'Rejects comment combining http and www URLs');

    // 2. First comment with 1 URL starts pending
    $first = \EricGitonga\Services\BlogCommentService::submitComment(
        'welcome',
        'Amina Wanjiku',
        'amina@example.com',
        'Lovely spittlebug! My notes: https://example.com/bugs <script>alert(1)</script>',
        null,
        $db
    );
    assertTrue($first['success'] && $first['status'] === 'pending' && !$first['auto_approved'], 'First comment waits for approval');
    assertEquals(0, \EricGitonga\Services\BlogCommentService::countApprovedForSlug('welcome', $db), 'Pending comment is not public');

    // 3. Approve once does NOT trust email
    $once = \EricGitonga\Services\BlogCommentService::approveComment((int)$first['comment_id'], false, $db);
    assertTrue($once['success'] && !$once['email_trusted'], 'approve_once leaves email untrusted');

    $second = \EricGitonga\Services\BlogCommentService::submitComment(
        'welcome',
        'Amina Wanjiku',
        'amina@example.com',
        'Second comment before email trust.',
        null,
        $db
    );
    assertTrue($second['success'] && $second['status'] === 'pending', 'Still pending after approve_once');

    // 4. Approve & trust email -> subsequent comments auto-publish
    $trust = \EricGitonga\Services\BlogCommentService::approveComment((int)$second['comment_id'], true, $db);
    assertTrue($trust['success'] && $trust['email_trusted'], 'Approves and trusts email');

    $third = \EricGitonga\Services\BlogCommentService::submitComment(
        'welcome',
        'Amina Wanjiku',
        'amina@example.com',
        'Third comment auto-publishes immediately!',
        null,
        $db
    );
    assertTrue($third['success'] && $third['status'] === 'approved' && $third['auto_approved'], 'Trusted email auto-publishes');

    // 5. Revoke auto-approval -> next comment goes back to pending
    $rev = \EricGitonga\Services\BlogCommentService::rejectAndRevoke((int)$third['comment_id'], $db);
    assertTrue($rev['success'] && !empty($rev['email_revoked']), 'Rejects and revokes email trust');

    $fourth = \EricGitonga\Services\BlogCommentService::submitComment(
        'welcome',
        'Amina Wanjiku',
        'amina@example.com',
        'Fourth comment requires moderation again after revoke.',
        null,
        $db
    );
    assertTrue($fourth['success'] && $fourth['status'] === 'pending' && !$fourth['auto_approved'], 'Revoked email must wait for moderation');

    // Never overwrite revoked commenter status back to pending on submission
    $trustRow = \EricGitonga\Services\BlogCommentService::listCommenters('revoked', 10, $db);
    assertEquals(1, count($trustRow), 'Revoked commenter record remains revoked');

    // 6. Manual email restore works
    $restore = \EricGitonga\Services\BlogCommentService::setCommenterStatusByEmail('amina@example.com', 'approved', $db);
    assertTrue($restore['success'] && $restore['email_status'] === 'approved', 'Manual restore approves email again');
});

it('BlogCommentService builds multi-level reply trees, rejects invalid parents, and prunes expired records (#79)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $db->exec('DELETE FROM blog_comments');
    $db->exec('DELETE FROM blog_commenters');

    // Cross-slug or unapproved parent rejected
    $root = \EricGitonga\Services\BlogCommentService::submitComment('welcome', 'Reader One', 'r1@example.com', 'Root comment', null, $db);
    $badPending = \EricGitonga\Services\BlogCommentService::submitComment('welcome', 'Reader Two', 'r2@example.com', 'Reply to pending', (int)$root['comment_id'], $db);
    assertTrue(!$badPending['success'], 'Rejects reply to unapproved comment');

    \EricGitonga\Services\BlogCommentService::approveComment((int)$root['comment_id'], true, $db);
    $badSlug = \EricGitonga\Services\BlogCommentService::submitComment('are-you-in', 'Reader Two', 'r2@example.com', 'Wrong slug reply', (int)$root['comment_id'], $db);
    assertTrue(!$badSlug['success'], 'Rejects reply to comment on a different post');

    // Build 3-level nested reply thread including Author reply
    $lvl1 = \EricGitonga\Services\BlogCommentService::postAuthorReply('welcome', (int)$root['comment_id'], 'Thanks for reading!', $db);
    assertTrue($lvl1['success'] && !empty($lvl1['is_author']), 'Author reply succeeds');

    $lvl2 = \EricGitonga\Services\BlogCommentService::submitComment('welcome', 'Reader One', 'r1@example.com', 'Great to be here <a href="https://evil.test">x</a>', (int)$lvl1['comment_id'], $db);
    assertTrue($lvl2['success'] && $lvl2['auto_approved'], 'Trusted reader replies at depth 2');

    $lvl3 = \EricGitonga\Services\BlogCommentService::postAuthorReply('welcome', (int)$lvl2['comment_id'], 'Glad you enjoyed it!', $db);
    assertTrue($lvl3['success'], 'Author replies at depth 3');

    $tree = \EricGitonga\Services\BlogCommentService::getApprovedTreeForSlug('welcome', $db);
    assertEquals(1, count($tree), 'One root node');
    assertEquals('Thanks for reading!', $tree[0]['children'][0]['body_text'], 'Depth 1 child attached');
    assertTrue($tree[0]['children'][0]['is_author'], 'Depth 1 marks Author');
    assertEquals((int)$lvl2['comment_id'], $tree[0]['children'][0]['children'][0]['id'], 'Depth 2 child attached');
    assertEquals((int)$lvl3['comment_id'], $tree[0]['children'][0]['children'][0]['children'][0]['id'], 'Depth 3 child attached');
    assertTrue(!array_key_exists('author_email', $tree[0]), 'Public tree never exposes author_email');

    // Orphan promotion when parent is rejected
    \EricGitonga\Services\BlogCommentService::rejectComment((int)$root['comment_id'], $db);
    $orphanTree = \EricGitonga\Services\BlogCommentService::getApprovedTreeForSlug('welcome', $db);
    assertEquals((int)$lvl1['comment_id'], $orphanTree[0]['id'], 'Orphaned approved reply promoted to root');

    // 30-day pruning removes old pending/rejected comments, keeps approved and revoked commenters
    \EricGitonga\Services\BlogCommentService::setCommenterStatusByEmail('spam@example.com', 'revoked', $db);
    $oldTs = time() - 3000000;
    $db->prepare("INSERT INTO blog_comments (slug, parent_id, author_name, email_hash, author_email, is_author, body_text, status, created_at) VALUES ('welcome', NULL, 'Old', 'h', 'o@example.com', 0, 'Old rejected', 'rejected', ?)")->execute([$oldTs]);
    $db->prepare("INSERT INTO blog_comments (slug, parent_id, author_name, email_hash, author_email, is_author, body_text, status, created_at) VALUES ('welcome', NULL, 'Keep', 'h2', 'k@example.com', 0, 'Old approved', 'approved', ?)")->execute([$oldTs]);

    $pruned = \EricGitonga\Config\Database::pruneExpiredOperationalRecords($db, time());
    assertEquals(1, $pruned['expired_comments'], 'Prunes expired pending/rejected comments older than 30 days');
    assertEquals(4, \EricGitonga\Services\BlogCommentService::countApprovedForSlug('welcome', $db), 'Approved comments preserved after pruning');
    assertEquals(1, count(\EricGitonga\Services\BlogCommentService::listCommenters('revoked', 10, $db)), 'Revoked commenters preserved after pruning');
});

it('BlogController renders threaded comments UI, prefetch-safe moderation, and fail-closed admin endpoints (#80, #81)', function () {
    $db = \EricGitonga\Config\Database::getPdo();
    $db->exec('DELETE FROM blog_comments');
    $db->exec('DELETE FROM blog_commenters');

    $c = \EricGitonga\Services\BlogCommentService::submitComment(
        'welcome',
        'Njeri Kamau',
        'njeri@example.com',
        "Hello <b>world</b> https://example.com/photo",
        null,
        $db
    );
    $cid = (int)$c['comment_id'];
    $tok = \EricGitonga\Services\BlogCommentService::generateModerationToken($cid, 'approve');
    $parsed = \EricGitonga\Services\BlogCommentService::verifyModerationToken($tok);
    assertTrue($parsed !== null && $parsed['comment_id'] === $cid && $parsed['action'] === 'approve', 'Validates signed moderation token');
    assertEquals(null, \EricGitonga\Services\BlogCommentService::verifyModerationToken($tok . 'x'), 'Rejects tampered moderation token');

    $ctrl = new \EricGitonga\Controllers\BlogController();
    $origMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $origGet = $_GET;
    $origPost = $_POST;
    $origAuth = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
    try {
        // GET never mutates state
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['token' => $tok];
        $_POST = [];
        ob_start();
        $ctrl->commentModeration();
        $getHtml = ob_get_clean();
        assertTrue(str_contains($getHtml, 'method="POST"'), 'Moderation GET renders POST confirmation form');
        assertEquals('pending', \EricGitonga\Services\BlogCommentService::getCommentById($cid, $db)['status'], 'Moderation GET does NOT approve comment');

        // POST executes approval
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = [];
        $_POST = ['token' => $tok];
        ob_start();
        $ctrl->commentModeration();
        $postModHtml = ob_get_clean();
        assertTrue(str_contains($postModHtml, 'Moderation Complete'), 'Moderation POST completes approval');
        assertEquals('approved', \EricGitonga\Services\BlogCommentService::getCommentById($cid, $db)['status'], 'Moderation POST approves comment');

        // Rendered welcome post escapes HTML, leaves URL unlinked, shows private email link, omits Resend
        $_SERVER['REQUEST_METHOD'] = 'GET';
        ob_start();
        $ctrl->post(['slug' => 'welcome']);
        $postHtml = ob_get_clean();
        assertTrue(str_contains($postHtml, 'id="blog-comments"'), 'Post renders comments section');
        assertTrue(str_contains($postHtml, 'action="/api/blog/comments"'), 'Post renders comment form');
        assertTrue(str_contains($postHtml, 'Or reply privately by email'), 'Post renders private email link');
        assertTrue(str_contains($postHtml, '&lt;b&gt;world&lt;/b&gt; https://example.com/photo'), 'Escapes HTML and renders URL as plain text');
        assertTrue(!str_contains($postHtml, '<a href="https://example.com/photo"'), 'Does NOT auto-link URL in comment');
        assertTrue(preg_match('/<section class="blog-comments".*?<\/section>/s', $postHtml, $cm) === 1, 'Comments section matched');
        assertTrue(!str_contains($cm[0], '(such as Resend)'), 'Comments consent omits Resend name');

        // Admin comment endpoints fail closed
        putenv('BLOG_ADMIN_TOKEN=');
        $_ENV['BLOG_ADMIN_TOKEN'] = '';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($_SERVER['HTTP_AUTHORIZATION']);
        ob_start();
        $ctrl->adminCommentsList();
        $failOut = json_decode(ob_get_clean(), true);
        assertTrue(is_array($failOut) && !$failOut['success'], 'adminCommentsList fails closed without token');
    } finally {
        putenv('BLOG_ADMIN_TOKEN');
        unset($_ENV['BLOG_ADMIN_TOKEN']);
        $_GET = $origGet;
        $_POST = $origPost;
        if ($origMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $origMethod;
        if ($origAuth === null) unset($_SERVER['HTTP_AUTHORIZATION']); else $_SERVER['HTTP_AUTHORIZATION'] = $origAuth;
    }
});

it('Gallery modal uses full-viewport uncropped CSS, excludes brand dialog limit, and loads across all 4 plates', function () {
    $root = dirname(__DIR__);
    $galleryCss = (string)file_get_contents($root . '/public/assets/css/gallery.css');
    foreach ([
        'dialog#gallery-modal',
        '100dvw',
        '100dvh',
        'max-width: none',
        'max-height: none',
        '.gallery-stage',
        '.gallery-image',
        'object-fit: contain',
        '.album-thumb img',
        '@media (max-width: 640px)',
    ] as $needle) {
        assertTrue(str_contains($galleryCss, $needle), "gallery.css missing: {$needle}");
    }

    $brandCss = (string)file_get_contents($root . '/public/assets/css/brand.css');
    assertTrue(str_contains($brandCss, 'dialog[id$="modal"]:not(#gallery-modal)'), 'brand.css must exclude #gallery-modal from generic modal sizing');

    $galleryJs = (string)file_get_contents($root . '/public/assets/gallery.js');
    assertTrue(str_contains($galleryJs, 'gallery-stage'), 'gallery.js must render .gallery-stage wrapper');
    assertTrue(str_contains($galleryJs, 'touchstart') && str_contains($galleryJs, 'touchend'), 'gallery.js must support touch swipe navigation');

    $hubCtrl = new \EricGitonga\Controllers\HubController();
    $dudusCtrl = new \EricGitonga\Controllers\DudusController();
    foreach ([
        'daguerreotypes' => fn() => $hubCtrl->daguerreotypes(),
        'daubs' => fn() => $hubCtrl->daubs(),
        'drops' => fn() => $hubCtrl->drops(),
        'dutraits' => fn() => $dudusCtrl->dutraits(),
    ] as $label => $render) {
        ob_start();
        $render();
        $html = ob_get_clean();
        assertTrue(str_contains($html, '/assets/css/gallery.css?v=0.12.1'), "{$label} must load gallery.css?v=0.12.1");
        assertTrue(str_contains($html, '/assets/gallery.js?v=0.12.1'), "{$label} must load gallery.js?v=0.12.1");
    }
});

echo "\n────────────────────────────────────────────────────────────\n";
echo "Tests Passed: {$passed} | Tests Failed: {$failed}\n";
echo "────────────────────────────────────────────────────────────\n";

if ($failed > 0) {
    exit(1);
}
