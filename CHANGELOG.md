# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org) (pre-1.0: MINOR = new features/user-facing
behaviour, PATCH = fixes/docs/housekeeping). One shared version across every app in `apps/` — any
change to any component bumps this same number, by design (see README's "Versioning" section).

## [0.12.1] - 2027-01-01

### Fixed
- **Full-Screen Gallery Modal on Desktop & Mobile**:
  - Added shared `public/assets/css/gallery.css` restoring full-viewport (`100dvw` × `100dvh`) gallery modal layout, `object-fit: contain` image stage wrapper (`.gallery-stage`), high-contrast safe-area-aware controls, thumbnail strip styling, background scroll lock, and shared album grid styles across Daguerreotypes, Drops, Daubs, and Dutraits.
  - Excluded `#gallery-modal` from the generic `dialog[id$="modal"]` rule in `public/assets/css/brand.css` so it is no longer shrunk to `34rem` with zoomed/overflowing images.
  - Updated `public/assets/gallery.js` with `.gallery-stage`, horizontal touch swipe navigation, safe `requestFullscreen()` promise handling, and single-item prev/next hiding.
  - Wired cache-busted `/assets/css/gallery.css?v=0.12.1` and `/assets/gallery.js?v=0.12.1` into `HubController` (`daguerreotypes`, `daubs`, `drops`), `DudusController` (`dutraits`), and their views, removing duplicate inline album grid CSS.
  - Added unit test verifying gallery stylesheet rules, `brand.css` selector exclusion, `gallery.js` stage/swipe hooks, and controller asset wiring.

## [0.12.0] - 2026-12-23

### Added
- **Self-Hosted Threaded Blog Comments & Trusted-Email Moderation (#78, #79, #80, #81)**:
  - Added `blog_commenters` and `blog_comments` tables (MySQL & SQLite) with indexes in `src/Config/Database.php` and 30-day pruning for pending/rejected comments while preserving approved comments and revoked email records (#79).
  - Added `src/Services/BlogCommentService.php` enforcing up to 1 plain-text (unlinked, HTML-escaped) URL per comment, multi-level reply trees (with cycle guard and orphan promotion), pending-first moderation with trusted-email auto-approval, manual revocation, Author replies, and signed 14-day moderation tokens (#79).
  - Added `src/Views/blog/_comments.php` (multi-level replies, `AUTHOR` badge, `Reply` button, `Or reply privately by email` link, 7-layer `AntiSpamGate` integration, Kenya DPA 2019 notice), prefetch-safe `src/Views/blog/comment-moderation.php` (`GET` confirmation form + `POST` execution), and routes in `public/index.php` and `src/Controllers/BlogController.php` (#80).
  - Added fail-closed Bearer-token-protected admin endpoints (`POST /api/blog/admin/comments/list`, `/moderate`, `/reply`) and `scripts/manage_comments.py` CLI (#81).
  - Added comprehensive unit tests covering moderation, trusted auto-approval, revocation, multi-level threading, plain-text URL cap, pruning, prefetch-safe moderation, and fail-closed admin auth.

## [0.11.1] - 2026-12-23

### Changed
- **Blog Post Top Navigation (#76)**:
  - Replaced the breadcrumb bar at the top of each post with the same 3-column navigation (`← Previous` | `↑ Back to Blog` | `Next →`) shown at the bottom, in both `src/Views/blog/post.php` and `apps/hub/scripts/build_blog.py`.
  - Updated unit test assertions in `tests/run_unit_tests.php` to verify top and bottom navigation.

## [0.11.0] - 2026-12-23

### Added
- **Blog Index Featured Hero & 2-Column Thumbnail Grid (#74)**:
  - Extracted lead `image` and `image_alt` for every post in `src/Services/BlogService.php` and `apps/hub/scripts/build_blog.py`.
  - Redesigned `src/Views/blog/index.php` and `apps/hub/blog.html` to feature the most recent post top-centre with a prominent 3:2 image, followed by subsequent posts in a centred 2-column grid with thumbnails beside each title (collapsing to 1 column on narrow screens).
  - Added unit test assertions verifying featured image extraction and blog index hero/grid markup in `tests/run_unit_tests.php`.

## [0.10.3] - 2026-12-23

### Changed
- **Welcome Post (`content/blog/welcome.md`) (#72)**:
  - Rewrote the welcome post around Eric's Nairobi bio, expanding on his art and photography, and framing the blog as where all of that work meets in writing.
  - Rebuilt and synced `apps/hub/blog/posts/welcome.md`, `apps/hub/blog/welcome.html`, `apps/hub/blog.html`, `apps/hub/feed.xml`, and `public/feed.xml`.
  - Added the spittlebug hero image (`public/assets/blog/welcome/img-01.jpg`) and paired all blog image captions into centred, italicised `<figcaption>` elements across both PHP rendering (`src/Services/MarkdownParser.php`, `src/Views/blog/post.php`) and static hub output (`apps/hub/scripts/build_blog.py`).

## [0.10.2] - 2026-12-23

### Changed
- **Blog Title (`Tech & Art with Eric`) (#70)**:
  - Updated the blog title across `src/Views/blog/index.php`, `src/Controllers/BlogController.php`, `src/Views/layouts/base.php`, `src/Views/blog/subscription-status.php`, `src/Services/BlogSubscriberService.php`, `apps/hub/scripts/build_blog.py`, regenerated `apps/hub/blog*` pages, and both RSS feeds (`public/feed.xml`, `apps/hub/feed.xml`).
  - Added blog title assertions in `tests/run_unit_tests.php`.

## [0.10.1] - 2026-12-23

### Changed
- **Blog Subscribe Box Copy (`src/Views/blog/_subscribe.php`) (#68)**:
  - Removed the trailing "— or follow via RSS." offer from the subscribe box intro copy so it ends at "one-click unsubscribe anytime."
  - Removed "(such as Resend)" from the subscribe box privacy consent notice.
  - Updated the subscribe box rendering assertions in `tests/run_unit_tests.php`.

## [0.10.0] - 2026-12-22

### Added
- **Self-Hosted Blog Email Subscriptions & Post Notifications (#63, #64, #65, #66)**:
  - Added `blog_subscribers` and `blog_dispatch_log` tables (MySQL & SQLite) in `src/Config/Database.php` plus TTL pruning of abandoned pending signups (#64).
  - Extended `Mailer::send()` backward-compatibly with optional HTML body and RFC 8058 `List-Unsubscribe` / `List-Unsubscribe-Post` headers (#64).
  - Added `src/Services/BlogSubscriberService.php` implementing double opt-in (48h hashed token, anti-enumeration on active emails), idempotent unsubscribe, Substack CSV import (skipping `email_disabled`/invalid/unsubscribed rows), and `dry-run` / `test` / `send` post notifications with double-send protection (#64).
  - Added `src/Views/blog/_subscribe.php` (unique DOM IDs, 7-layer anti-spam tokens, Kenya DPA 2019 notice disclosing Resend delivery) on `/blog` and every post, `src/Views/blog/subscription-status.php`, and routes `POST /api/blog/subscribe`, `GET /blog/confirm`, `GET/POST /blog/unsubscribe` (#65).
  - Added fail-closed Bearer-token-protected `POST /api/blog/admin/import` and `POST /api/blog/admin/notify` endpoints (`BLOG_ADMIN_TOKEN >= 32 chars`) plus `scripts/notify_subscribers.py` CLI (`--import-csv`, `--dry-run`, `--test`, `--send`, `--force`) and updated `apps/hub/blog/MIGRATION.md` (#66).
  - Added unit tests covering the full double opt-in lifecycle, CSV import rules, dispatch safeguards, view rendering, and fail-closed admin auth.

## [0.9.1] - 2026-12-22

### Fixed
- **Shop Catalogue FTPS Uploader (`scripts/upload_shop_catalogue.py`) (#61)**:
  - Fixed `DEFAULT_REMOTE_ROOT` from `/ericgitonga.com/media/shop-catalogue` to `/ericgitonga.com/media/html/shop-catalogue` to match `media.ericgitonga.com`'s actual document root.
  - Aligned credential lookup with `scripts/upload_plate_photo.py` (`~/.config/ericgitonga/ftp.env`, `ANGRYHOSTING_FTP_PASSWORD`, `.env.local`, `~/.env.local`, `~/.env`) and added interactive prompting with secure `0600` persistence when credentials are missing.

## [0.9.0] - 2026-12-22

### Added
- **PHP Production Cutover Readiness (#54, #55)**:
  - Fixed `content/media/manifest.json` `drops` URLs from `/assets/drops/...` to `/media/drops/Drops/...`.
  - Bundled all 25 Dudus species card photos into `public/photos/` so every card renders without 404s.
  - Updated `ShopService::loadCatalogue()` with `resolveAssetUrl()` mapping `$img['full']` → `src`, supporting `SHOP_MEDIA_BASE_URL`, and falling back cleanly to `https://shop.ericgitonga.com` until the 106 MB catalogue is uploaded.
  - Replaced placeholder M-Pesa details in `src/Views/shop/checkout.php` with `MPESA_NUMBER` / `MPESA_NAME` configuration (`+254725561459` / `Eric Mbaya`).
  - Added resumable strict-FTPS uploader `scripts/upload_shop_catalogue.py` and step-by-step cutover runbook `docs/PHP_CUTOVER_RUNBOOK.md`.

### Security & Reliability
- **Transactional Checkout & Notification Tracking (`H01`, `M01`, #56)**:
  - Added `mpesa_codes.order_id` and `orders.notification_status` with idempotent migrations in `src/Config/Database.php`.
  - Wrapped `MpesaLedger::checkAndRecord()` and order insertion in one database transaction inside `ShopController::checkoutSubmit()`, preventing orphan locked M-Pesa codes on failure, and persisted `notification_status` (`sent` / `pending_retry`).
- **Kenya DPA 2019 Privacy Notice Alignment (`H02`, #57)**:
  - Updated `src/Views/layouts/modal-contact.php`, `src/Views/shop/checkout.php`, and `apps/hub/index.html` to accurately disclose hosting, email delivery (Resend), and courier processing rather than categorical "never shared with third parties" claims, and added the data-rights contact (`gitonga@gmail.com`).
- **Rolling 24h Atomic Anti-Spam Quota (`H03`, #58)**:
  - Updated `AntiSpamGate::verifySubmission()` to enforce `<= 5 / 24h` across all 24 hourly buckets inside a database transaction.
- **Retention Pruning & Simulation Log Minimization (`H04`, `M04`, #59)**:
  - Added `Database::pruneExpiredOperationalRecords()` expiring `used_signatures` (>24h), `_15m` rate buckets (>24h), and hourly rate buckets (>48h).
  - Minimized `Mailer::send()` simulation logs to non-PII metadata (timestamp, event ID, recipient domain, sanitized truncated subject, body byte length) without storing correspondence bodies or full emails.

## [0.8.0] - 2026-12-22

### Added
- **Self-Hosted Substack Blog Migration (#36)**:
  - Migrated all 14 published posts (2018–2025) from `ericgitonga.substack.com` verbatim into both `content/blog/` and `apps/hub/blog/posts/`, stripping Substack UI chrome, cleaning legacy Medium hash suffixes from slugs, extracting embedded GitHub Gists into native fenced code blocks, and converting YouTube/Vimeo embeds into clean links.
  - Added reusable RSS importer `scripts/import_substack.py` that downloads and web-optimizes all embedded post images locally under `/assets/blog/<slug>/` (identical copies in `public/assets/blog/` and `apps/hub/assets/blog/`, avoiding any `public/blog/` Apache rewrite collision).
  - Generated RSS 2.0 feed at `/feed.xml` (`apps/hub/feed.xml` and `public/feed.xml`) with `<link rel="alternate" type="application/rss+xml">` discovery and a subtle RSS link on `/blog`.
  - Updated `welcome.md` and `apps/hub/blog/MIGRATION.md` to reflect the completed migration and future publishing workflow.
- **PHP Markdown Engine & View Enhancements (`src/Services/MarkdownParser.php`, `src/Views/blog/{index,post}.php`) (#36)**:
  - Extracted fenced code blocks and inline code into protected placeholders before applying Markdown transforms so `#` comments, `*` operators, and blank lines inside code blocks remain intact.
  - Added protocol-validated Markdown image rendering (`<figure class="post-figure">`), ordered lists, horizontal rules, and multi-line grouped blockquotes while preserving all M04 active-element and unsafe-protocol sanitizations.
  - Styled headings, lists, links, blockquotes, rules, code blocks, and responsive images to match the site's design tokens.
- **Static Hub Builder Sync (`apps/hub/scripts/build_blog.py`) (#36)**:
  - Synced the generated hub blog pages to the current 5-plate topbar (`ERIC GITONGA` | `Dudus Drops Daguerreotypes Daubs Diffs` | `Bio Blog Shop Contact`), added HTML attribute escaping, lazy-loading images, and RSS 2.0 feed generation.
  - Added 3-column chronological post navigation (`← Previous` | `↑ Back to Blog` | `Next →`) at the bottom of every post in both PHP (`BlogService::getAdjacentPosts()`, `BlogController::post()`, `src/Views/blog/post.php`) and static hub (`apps/hub/scripts/build_blog.py`).
- **Automated Blog Tests (`tests/run_unit_tests.php`) (#36)**:
  - Added unit tests covering protected code blocks, images, lists, blockquotes, horizontal rules, XSS stripping, all 15 posts, local image integrity on both stacks, zero Substack CDN/CTA remnants, and valid RSS feeds.

  - Addressed Codex audit `review261222.md` blog/release findings: deterministic single-source blog sync + `--check` mode (`L02`), dynamic source-derived blog/RSS/navigation assertions + manifest parity check (`M06`), and synchronized `apps/dudus/{VERSION,package.json,package-lock.json}` to `0.8.0` (`L01`).

## [0.7.4] - 2026-12-22

### Security
- Added `.github/dependabot.yml` monitoring `github-actions`, `npm` (`/apps/dudus`, `/apps/hub`), and `pip` (`/apps/dudus/tools/dudu-intake`) weekly (closes #37).
- Added `.github/workflows/dependency-audit.yml` (SHA-pinned actions, `permissions: contents: read`, PR/weekly/manual triggers) running `npm audit --audit-level=high` across `apps/dudus` and `apps/hub` and `pip-audit` on `dudu-intake` (closes #37).
- Patched all 4 Critical and 11 High fixed CVEs detected by `grype` across `apps/dudus` (`next`, `eslint-config-next`, `sharp`, `source-map-js`, `cross-spawn`, `vite`, `brace-expansion`, `zod`) and `apps/hub` (`sharp`, `basic-ftp`, and `zod` override `^4.6.6`), bringing both `npm audit` and `grype --only-fixed --fail-on high` to **0** vulnerabilities (closes #39).

## [0.7.3] - 2026-12-16

### Added
- **Spoof-Proof Cloudflare Real-IP Resolution (`src/Security/AntiSpamGate.php`, `src/Controllers/ContactController.php`, `src/Controllers/ShopController.php`, `tests/run_unit_tests.php`)** (#34):
  - Added `AntiSpamGate::normalizeIp()`, `AntiSpamGate::ipInCidr()`, `AntiSpamGate::isTrustedCloudflareProxy()`, and `AntiSpamGate::resolveClientIp()` covering all 15 published Cloudflare IPv4 CIDRs and 7 IPv6 CIDRs with dual-stack IPv4-mapped IPv6 unwrapping.
  - Updated `ContactController::submit()` and `ShopController::checkout()` to resolve client IPs through `AntiSpamGate::resolveClientIp()`, trusting `HTTP_CF_CONNECTING_IP` strictly from published Cloudflare proxy CIDRs and ignoring spoofed headers from untrusted origins.
  - Added unit test coverage verifying trusted Cloudflare IPv4/IPv6/mapped peers, spoofed header rejection, and malformed header fallback.

## [0.7.2] - 2026-12-08

### Changed
- Updated Diffs (`/diffs`) project portfolio in `src/Views/hub/diffs.php` and `apps/hub/diffs.html`:
  - Added Societies Elections (`https://elections.ericgitonga.com`).
- Added unit test verifying Diffs portfolio platform entries.

## [0.7.1] - 2026-11-27

### Added
- **Desktop Native & Web GUI Uploaders**: Added `scripts/upload_photo_gui.py` (Tkinter native desktop app with image thumbnail preview) and `scripts/upload_gui_web.py` (Streamlit browser app with drag-and-drop) for 1-click photo intake.
- **Media Upload Guide**: Authored comprehensive documentation in `docs/MEDIA_UPLOAD_GUIDE.md` detailing architecture, direct upload workflows, album conventions, cover handling, and troubleshooting.

## [0.7.0] - 2026-11-27

### Added & Enhanced
- **Dynamic Drops Manifest Crawling**: Updated `apps/hub/api/media-manifest.js` to serve dynamic Drops collections crawled from Angry Hosting via Vercel Blob with seamless fallback to bundled static assets.
- **FTPS Intermediate TLS Validation for Media Sync**: Bundled Let's Encrypt Gen-Y intermediate certificate chain in `apps/hub/api/sync-media.js` and `letsencrypt_geny_intermediates.pem`, resolving unchained server cert verification so the daily/on-demand media sync succeeds strictly without TLS errors.
- **Protected Remote Drops Storage**: Added `Drops/` and `Daubs/` to `FORBIDDEN_PREFIXES` in `.github/scripts/ftps_deploy.py` to prevent code deployment workflows from modifying or retiring client-uploaded media directories.
- **Direct CLI Photo Uploader (`scripts/upload_plate_photo.py`)**: Added an automated 1-click photo uploader tool that connects to Angry Hosting via strict TLS 1.2+ FTPS, verifies remote byte size, and triggers an instant Vercel Blob manifest rebuild via `/api/sync-media`—bypassing Git commits, PRs, and manual redeployments completely.

## [0.6.2] - 2026-11-27

### Added
- **Water Droplet Collision Art Addition (`d_18.jpg`)**: Catalogued droplet collision photograph `d_18.jpg` (`/home/gitonga/Pictures/Yangu/Water Drops/Drops/d_18.jpg`) into `apps/hub/assets/drops/` and `public/media/drops/Drops/`, and registered it in `apps/hub/api/media-manifest.js` and `content/media/manifest.json`.

## [0.6.1] - 2026-11-26

### Added & Changed
- **3-over-2 Centered Wall Layout**: Formatted the homepage wall into an architectural 6-column grid with equal-height rows, displaying the first three plates (Plate I: Dudus, Plate II: Drops, Plate III: Daguerreotypes) across the top row, and centering the last two plates (Plate IV: Daubs, Plate V: Diffs) directly below them.
- **Updated Drops Hero & Album Cover (`d_03.jpg`)**: Adopted droplet collision sculpture `d_03.jpg` (`/home/gitonga/Pictures/Yangu/Water Drops/Drops/d_03.jpg`) as the hero cover across `apps/hub/assets/hub/drops.jpg` and `public/assets/hub/drops.jpg`, as well as the album cover thumbnail.
- **Direct Edge CDN Media Accessibility for Drops**: Bundled all 17 high-speed water droplet collision art photographs into `apps/hub/assets/drops/` for immediate global edge delivery, registered the collection in `apps/hub/api/media-manifest.js`, added `Drops` to `PLATES` in `apps/hub/api/sync-media.js`, and synced `content/media/manifest.json`.

## [0.6.0] - 2026-11-26

### Added
- **Plate II: Drops (High-Speed Droplet Art Gallery)**: Positioned Drops immediately following Dudus across the home wall and top navigation bar, sequencing plates as Plate I (Dudus), Plate II (Drops), Plate III (Daguerreotypes), Plate IV (Daubs), and Plate V (Diffs).
- **Web-Optimized Drops Collection**: Processed and catalogued 17 high-speed water droplet collision photographs from `/home/gitonga/Pictures/Yangu/Drops` into `public/media/drops/Drops/`, generated album thumbnail `cover.jpg`, and added hero plate card `public/assets/hub/drops.jpg`.
- **Media Manifest Registration**: Extended `content/media/manifest.json` and `MediaService.php` with the `drops` plate specification.
- **Interactive Gallery & Route**: Added `/drops` route dispatched via `HubController::drops()`, rendered through `src/Views/gallery/drops.php` with Dan Winters modal viewer (`initGallery('drops')`).
- **5-Column Wall & Unified Navbar**: Updated the home wall grid in `src/Views/hub/index.php` and `apps/hub/index.html` to support 5 plates with responsive breakpoints, and integrated `DROPS` across the topbar navigation.

## [0.5.0] - 2026-11-23

### Security & Privacy (Adversarial Audit Remediations)
- **Eliminated Production Credential Literals in CI**: Removed plaintext password and secret values from `.github/workflows/deploy-prod.yml`, loading config strictly from environment secrets (`PROD_ENV_CONTENT`) (#25).
- **Hardened FTPS Deployment TLS**: Replaced unverified FTPS peer settings in `.github/workflows/deploy-prod.yml` with strict TLS 1.2+ certificate chain validation (`connect_verified_ftps`) targeting `angryhosting.com` with Let's Encrypt Gen-Y intermediate bundle (#26).
- **Atomic Order Persistence & Verification Status**: Added `orders` schema table in `Database.php`, persisted checkout orders with unique ID (`ord_...`) and status `pending_verification`, and sanitized notification email subjects (#27).
- **7-Layer Anti-Spam Gate Integration**: Extended workspace anti-spam verification to shop checkout (`checkout.php`, `ShopController.php`) and hardened Vercel Hub contact form (`apps/hub/api/contact.js`) with heuristic filters, shouting detection, length bounds, and circuit-breaker rate limits (#28).
- **Gallery Cron & FTPS Security**: Enforced mandatory `CRON_SECRET` authorization (failing closed if unset), restricted HTTP methods, and defaulted FTPS connection to strict TLS certificate validation in `apps/hub/api/sync-media.js` (#29).
- **Kenya DPA 2019 Section 29 Compliance & IP Redaction**: Added statutory privacy notices and explicit consent checkboxes across contact dialogs (`modal-contact.php`, `apps/hub/index.html`) and checkout (`checkout.php`). Redacted raw visitor IP from email notification bodies and added automatic log rotation/redaction in `Mailer.php` (#30).
- **Deployment Maintenance Gate**: Added front controller check in `public/index.php` for `.maintenance_deploy.json`, returning HTTP 503 with `Retry-After: 5` and a clean status message during file promotion (#31).
- **Rate Quota Hardening & Child Telemetry Consent Gate**: Enforced per-IP rate limit quotas (<= 2 / 15m, <= 5 / 24h, global <= 15 / 1h) in `AntiSpamGate.php`, bounded cart quantities, sanitized Markdown links/scripts in `MarkdownParser.php`, added on-device privacy reassurance notice in `PhotoCapture.tsx`, and consent-gated Vercel telemetry in `apps/dudus/src/app/layout.tsx` (#32).
- Closes #24, closes #25, closes #26, closes #27, closes #28, closes #29, closes #30, closes #31, closes #32.

## [0.4.3] - 2026-11-20

### Changed
- Updated Diffs (`/diffs`) project portfolio:
  - Added Ndingi Foundation (`https://ndingifoundation.org`).
  - Added Men Let's Talk (`https://www.menletstalk.co.ke`).
  - Retained Busherian Biasharas (`https://www.busherianbiasharas.com`).
  - Removed Career-Transition and En Mascaradores entries.

## [0.4.2] - 2026-11-20

### Changed
- Standardized topbar header across all pages to unified 2-group Dan Winters minimalist layout matching reference design:
  - Left: `DUDUS    DAGUERREOTYPES    DAUBS    DIFFS` (all uppercase monospace, with active plate highlighted).
  - Right: `Bio    Blog    Shop    Contact` (title case monospace, Bio/Contact opening global dialogs, Blog/Shop linking to their sections).
  - Removed obsolete `topbar-home` ("ERIC GITONGA") from header bar; linked author credit in footer to `/`.
  - Removed duplicate and legacy `← ERIC GITONGA / ...` breadcrumbs from top-level plate and section pages (`/daubs`, `/diffs`, `/daguerreotypes`, `/dudus`, `/blog`, `/shop`).
  - Streamlined nested subpage breadcrumbs to point cleanly to parent sections (`← DUDUS`, `← BLOG`, `← SHOP`).
- Added unit test asserting topbar header uniformity and link presence across all views.

## [0.4.1] - 2026-11-20

### Added
- Replaced placeholder on Daubs (`/daubs`) with interactive album grid (`initGallery("daubs")`) and lightbox modal viewer.
- Integrated comprehensive production media manifest (`content/media/manifest.json`) covering all 18 Dudus albums, 3 Daguerreotypes albums, and 4 Daubs albums.
- Bundled ~3 sample items per section in `public/media/`, `public/photos/`, and `public/static/` for an authentic, self-contained preview experience without overwhelming storage.
- Mapped `photo_ref` in `DudusCatalogService` to ensure all 24 dudu species cards display their macro photographs.
- Added unit test suite for `MediaService` manifest integrity across all three plates.

## [0.4.0] - 2026-11-20

### Added
- Complete unified PHP 8.3 architecture on `preview` branch for `preview.ericgitonga.com`.
- Front Controller (`public/index.php`) and clean URL router (`src/Router.php`) with zero framework bloat.
- Abolished all subdomains into unified paths:
  - Dudus companion moved from `dudus.ericgitonga.com` to `ericgitonga.com/dudus/*` (`/dudus`, `/dudus/identify`, `/dudus/card/{id}`, `/dudus/orders/{order}`, `/dudus/search`, `/dudus/dutraits`).
  - Shop moved from `shop.ericgitonga.com` to `ericgitonga.com/shop/*` (`/shop`, `/shop/prints`, `/shop/daguerreotypes`, `/shop/apparel`, `/shop/coasters`, `/shop/cart`, `/shop/checkout`).
- Ported Flask print shop into native PHP session cart with 30% non-Dudu print discount rule, living-room wall mockup scaling, and SQLite M-Pesa anti-replay ledger.
- Ported dynamic Markdown blog engine (`src/Services/BlogService.php`) directly rendering `content/blog/*.md`.
- Enforced 7-layer public form anti-spam defense gate (`src/Security/AntiSpamGate.php`) on the Contact modal.
- Added strict media protection guards in `ftps_deploy.py` permanently forbidding mutation/deletion of `Daguerreotypes/`, `Dudus/`, `media/`, and uploads.
- Added automated unit test suite (`tests/run_unit_tests.php`) covering all 14 core subsystems.
- Added direct slug routing `/dudus/{id}` and route shortcuts for `/cart` and `/checkout`.
- Enforced isolated SQLite database for preview and CI unit tests.

## [0.3.4] - 2026-11-05

### Fixed

- Point the homepage `Shop` link in `apps/dudus` to `https://shop.ericgitonga.com/prints` instead of the deprecated `shop.dudus.ericgitonga.com` subdomain (closes #22).

## [0.3.3] - 2026-09-16

### Added

- Fix linking to Daubs in top navbar.

## [0.3.2] - 2026-09-16

### Added

- Fix PLATE numbering in pages after the Dudus move.


## [0.3.1] - 2026-09-16

### Added

- Moved Dudus to the left/front/top of all pages

## [0.3.0] - 2026-09-16

### Added

- Wired up Daubs so it displays art work.

## [0.2.0] - 2026-09-16

### Added

- Second app migrated into the monorepo: `apps/dudus` (formerly `dudus-app`), full commit
  history preserved via `git subtree` (78 commits: 77 original + 1 merge). CI split into three
  app-prefixed workflows (`dudus-e2e`, `dudus-unit`, `dudus-unit-dudu-intake`), running
  unconditionally rather than path-filtered — a required check that's path-filtered would stay
  permanently "expected" (and block merge) on any PR that doesn't touch this app; `dudus-app`'s
  own `tools/dudu-intake` workflow had already documented this exact constraint before the
  migration. `dudus-app`'s own VERSION/CHANGELOG/tag history stops here — this repo's shared
  version now covers it going forward. `apps/dudus/tools/dudu-intake` keeps its own independent
  versioning (`intake-vX.Y.Z`) unchanged, same nested-exception pattern as before the migration.

## [0.1.0] - 2026-09-16

### Added

- First app migrated into the monorepo: `apps/hub` (formerly `eric-gitonga-links`), full commit
  history preserved via `git subtree`. A trial run before deciding whether `dudus-app` and
  `dudu-merchandise` follow.
