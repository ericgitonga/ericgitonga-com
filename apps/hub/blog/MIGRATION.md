# Migrating & Publishing Blog Posts

All 14 posts originally published at `ericgitonga.substack.com` (2018–2025) have been migrated
into this repository with verbatim text, extracted code blocks, and locally hosted,
web-optimized images — zero hotlinks back to Substack.

## How the migration worked

`scripts/import_substack.py` pulled every `<item>` directly from Substack's full-text RSS feed
(`https://ericgitonga.substack.com/feed`):

1. Cleaned legacy Medium hash suffixes from older post slugs (e.g.
   `processing-videos-with-moviepy-25b238302af6` → `processing-videos-with-moviepy`).
2. Stripped Substack UI chrome (`Subscribe now`, `Leave a comment`, `Share`, lightbox buttons).
3. Extracted embedded GitHub Gists into native fenced Markdown code blocks.
4. Converted YouTube/Vimeo `<iframe>` embeds into clean links (preserving start timestamps).
5. Downloaded every post image, resized to a maximum width of `1400px` with progressive JPEG /
   optimized PNG compression, and saved identical copies to both:
   - `public/assets/blog/<slug>/` (PHP monolith — **never** create `public/blog/` due to Apache's
     `.htaccess` directory rule)
   - `apps/hub/assets/blog/<slug>/` (static Vercel hub)
6. Wrote identical Markdown source files to both:
   - `content/blog/<slug>.md`
   - `apps/hub/blog/posts/<slug>.md`

## Publishing a new post going forward

`content/blog/` and `public/assets/blog/` are the **single canonical editorial source**. Do not
edit `apps/hub/blog/posts/`, `apps/hub/blog/*.html`, `apps/hub/assets/blog/`, or `feed.xml` by
hand — `build_blog.py` synchronizes and generates all of them deterministically.

1. Create `content/blog/<slug>.md` with YAML frontmatter:

   ```markdown
   ---
   title: Post Title
   date: 2026-12-22
   excerpt: One-sentence teaser shown on /blog and in RSS.
   slug: post-slug
   ---

   Markdown body here...
   ```

2. Drop any images in `public/assets/blog/<slug>/` and reference them as
   `![Description](/assets/blog/<slug>/image.jpg)`.
3. Rebuild and verify the static hub HTML, mirrored Markdown/assets, and deterministic RSS feeds:

   ```bash
   conda run -n ds python apps/hub/scripts/build_blog.py
   conda run -n ds python apps/hub/scripts/build_blog.py --check
   ```

   This syncs `content/blog/*.md` → `apps/hub/blog/posts/*.md` and `public/assets/blog/**` →
   `apps/hub/assets/blog/**`, removes any stale files, and regenerates `apps/hub/blog.html`, every
   `apps/hub/blog/<slug>.html`, `apps/hub/feed.xml`, and `public/feed.xml`.
4. Run `php tests/run_unit_tests.php`, commit on a branch, push to `preview` to verify live, then
   merge the PR to `main`.

## Email Subscriptions & New-Post Notifications

Readers can subscribe directly on `/blog` and at the bottom of every post (double opt-in,
7-layer anti-spam protection, Kenya DPA 2019 notice, and one-click unsubscribe via
`/blog/unsubscribe`).

### One-time server setup

Add a strong random token (`>= 32` chars, e.g. `openssl rand -hex 32`) to
`/ericgitonga.com/www/.env` on AngryHosting:

```env
BLOG_ADMIN_TOKEN=<64-hex-token>
```

### Importing Substack subscribers & sending notifications

```bash
# Preview import safely (never prints email addresses)
python3 scripts/notify_subscribers.py --import-csv /path/to/email_list.ericgitonga.csv --dry-run

# Import active subscribers (skips email_disabled and never reactivates unsubscribed readers)
python3 scripts/notify_subscribers.py --import-csv /path/to/email_list.ericgitonga.csv

# Preview, test, and send a new post
python3 scripts/notify_subscribers.py my-new-post --dry-run
python3 scripts/notify_subscribers.py my-new-post --test you@example.com
python3 scripts/notify_subscribers.py my-new-post --send
```

## Winding down Substack

Substack does not support HTTP redirects to an external domain. Once production is live:

1. Download any subscriber emails from **Settings → Exports** (if keeping a mailing list).
2. Publish one short pinned note/post on Substack pointing readers to `https://ericgitonga.com/blog`.
3. Pause or unpublish the Substack publication from **Settings → Danger Zone**.
