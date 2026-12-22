# PHP Production Cutover Runbook (`ericgitonga.com`)

This runbook documents the cutover of **`ericgitonga.com`** from the legacy Vercel static hub
(`216.198.79.1`) to the unified PHP 8.3 monolith on **AngryHosting (`68.94.116.145`)**, where
`preview.ericgitonga.com` already runs.

> **IMPORTANT — Protect email records:** Never modify or remove the `MX` records
> (`0 mx1.angryhosting.com.`, `10 mx2.angryhosting.com.`).

---

## 1. Pre-Cutover Checklist (Completed in `v0.9.0`)

- [x] Blog migrated (all 14 Substack posts + `welcome`, 143 optimized images, 3-column post nav, deterministic RSS feed `/feed.xml`).
- [x] `content/media/manifest.json` `drops` URLs pointed to `/media/drops/Drops/...`.
- [x] All 25 Dudus species photos copied into `public/photos/`.
- [x] `ShopService` maps `$img['full']` → `src`, supports `SHOP_MEDIA_BASE_URL`, and falls back cleanly to `https://shop.ericgitonga.com` until the 106 MB catalogue is uploaded to AngryHosting.
- [x] Real M-Pesa config read from `MPESA_NUMBER` / `MPESA_NAME` (defaults `+254725561459` / `Eric Mbaya`).
- [x] Audit remediations: transactional M-Pesa + order insert (`H01`), persisted notification delivery status (`M01`), truthful Kenya DPA 2019 privacy notices (`H02`), rolling 24h atomic anti-spam quota (`H03`), TTL operational record pruning (`H04`), minimized simulation logs (`M04`).

---

## 2. Production `.env` Verification (`/ericgitonga.com/www/.env`)

Ensure the following keys are configured on AngryHosting (do **not** commit values to Git):

```env
APP_ENV=production
APP_URL=https://ericgitonga.com
APP_HMAC_SECRET=<strong-random-64-hex-secret>
DB_DRIVER=mysql          # or sqlite if staying on local SQLite
DB_HOST=localhost
DB_NAME=<db-name>
DB_USER=<db-user>
DB_PASS=<db-pass>
SIMULATE_EMAILS=no
RESEND_API_KEY=<resend-key>
FROM_EMAIL=Eric Gitonga <hello@ericgitonga.com>
MPESA_NUMBER=+254725561459
MPESA_NAME=Eric Mbaya
# Optional — set after running scripts/upload_shop_catalogue.py:
SHOP_MEDIA_BASE_URL=https://media.ericgitonga.com/shop-catalogue
```

---

## 3. Optional: Upload Shop Catalogue Images (106 MB) to AngryHosting

Until uploaded, `ShopService` serves images cleanly from `https://shop.ericgitonga.com`. To make
the shop 100% independent of Vercel:

```bash
python3 scripts/upload_shop_catalogue.py --dry-run
python3 scripts/upload_shop_catalogue.py
```

Then add `SHOP_MEDIA_BASE_URL=https://media.ericgitonga.com/shop-catalogue` to
`/ericgitonga.com/www/.env`.

---

## 4. Pre-Flight Origin Test (Before Touching DNS)

```bash
curl -sS --resolve ericgitonga.com:443:68.94.116.145 https://ericgitonga.com/api/health
for p in / /dudus /drops /daguerreotypes /daubs /diffs /blog /feed.xml /shop /shop/prints /photos/red-velvet-mites.jpg /media/drops/Drops/d_01.jpg; do
  printf "%-30s -> %s\n" "$p" "$(curl -sS --resolve ericgitonga.com:443:68.94.116.145 -o /dev/null -w '%{http_code}' "https://ericgitonga.com${p}")"
done
```

Confirm `/api/health` returns `"version":"0.9.0","env":"production"` and every route returns `200`.

---

## 5. Cloudflare DNS Cutover

In **Cloudflare Dashboard → `ericgitonga.com` → DNS → Records**:

1. Edit `A` record `@` (`ericgitonga.com`): `216.198.79.1` → **`68.94.116.145`**, Proxy status: **Proxied** (orange cloud).
2. Edit `A` record `www` (`www.ericgitonga.com`): `216.198.79.1` → **`68.94.116.145`**, Proxy status: **Proxied**.
3. Leave `preview`, `media`, `MX`, and email `TXT`/DKIM records untouched.
4. *(Optional, after verifying live traffic)* Add Cloudflare 301 Redirect Rules:
   - `dudus.ericgitonga.com/*` → `https://ericgitonga.com/dudus`
   - `shop.ericgitonga.com/*` → `https://ericgitonga.com/shop`

---

## 6. Post-Cutover Verification

```bash
curl -sS https://ericgitonga.com/api/health
for p in / /dudus /drops /daguerreotypes /daubs /diffs /blog /blog/prompting-like-a-boss /feed.xml /shop /shop/prints; do
  printf "%-30s -> %s\n" "$p" "$(curl -sS -o /dev/null -w '%{http_code}' "https://ericgitonga.com${p}")"
done
```

Also submit one live test message via the Contact modal to confirm Resend delivery arrives cleanly.

---

## 7. Instant Rollback

If anything unexpected occurs, revert the two Cloudflare `A` records (`@` and `www`) back to
`216.198.79.1` (Vercel). Traffic returns to the previous Vercel hub within seconds.
