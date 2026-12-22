#!/usr/bin/env python3
"""Import all posts from https://ericgitonga.substack.com/feed into ericgitonga-com.

Writes identical Markdown posts to BOTH:
  - content/blog/<slug>.md        (PHP monolith: preview.ericgitonga.com & AngryHosting)
  - apps/hub/blog/posts/<slug>.md (Static Vercel hub: ericgitonga.com)

Downloads and web-optimizes every embedded image locally into BOTH:
  - public/assets/blog/<slug>/img-XX.<ext>
  - apps/hub/assets/blog/<slug>/img-XX.<ext>

Never creates a public/blog/ directory (Apache .htaccess -d rule collision).
Run with:
    conda run -n ds python scripts/import_substack.py
"""
from __future__ import annotations

import email.utils
import io
import json
import re
import shutil
import sys
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path
from typing import Optional
from urllib.parse import parse_qs, urlparse

import yaml
from bs4 import BeautifulSoup, NavigableString, Tag
from PIL import Image, ImageOps

REPO_ROOT = Path(__file__).resolve().parent.parent
FEED_URL = "https://ericgitonga.substack.com/feed"
LOCAL_FEED_FALLBACK = Path(
    "/home/gitonga/Develop/projects/extras/personal/me/blog/ericgitonga.substack.com/feed"
)

CONTENT_BLOG_DIR = REPO_ROOT / "content" / "blog"
HUB_POSTS_DIR = REPO_ROOT / "apps" / "hub" / "blog" / "posts"
PUBLIC_ASSETS_DIR = REPO_ROOT / "public" / "assets" / "blog"
HUB_ASSETS_DIR = REPO_ROOT / "apps" / "hub" / "assets" / "blog"

USER_AGENT = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36"
MAX_IMAGE_WIDTH = 1400
JPEG_QUALITY = 82
LEGACY_HASH_RE = re.compile(r"-[0-9a-f]{12}$")

EXT_TO_LANG = {
    ".py": "python",
    ".sql": "sql",
    ".r": "r",
    ".sh": "bash",
    ".bash": "bash",
    ".js": "javascript",
    ".ts": "typescript",
    ".json": "json",
    ".yml": "yaml",
    ".yaml": "yaml",
    ".html": "html",
    ".css": "css",
    ".csv": "csv",
    ".txt": "text",
    ".md": "markdown",
}


def fetch_feed_bytes() -> bytes:
    """Fetch Substack RSS feed, falling back to local archived copy only if offline."""
    try:
        req = urllib.request.Request(FEED_URL, headers={"User-Agent": USER_AGENT})
        with urllib.request.urlopen(req, timeout=30) as resp:
            data = resp.read()
            print(f"Fetched live RSS feed ({len(data):,} bytes) from {FEED_URL}")
            return data
    except Exception as exc:
        if LOCAL_FEED_FALLBACK.is_file():
            print(f"Live feed unavailable ({exc}); using fallback {LOCAL_FEED_FALLBACK}")
            return LOCAL_FEED_FALLBACK.read_bytes()
        raise


def clean_slug(link: str) -> str:
    raw = link.rstrip("/").split("/p/")[-1].strip().lower()
    return LEGACY_HASH_RE.sub("", raw)


def infer_code_lang(code: str, filename: str = "") -> str:
    if filename:
        ext = Path(filename).suffix.lower()
        if ext in EXT_TO_LANG:
            return EXT_TO_LANG[ext]
    sample = code.strip()
    if re.search(r"^(import |from \w+ import |def |df\s*=|print\()", sample, re.M):
        return "python"
    if re.search(r"^(SELECT |CREATE TABLE|INSERT INTO|WITH )", sample, re.M | re.I):
        return "sql"
    if re.search(r"^(sudo |gm convert|apt |pip |conda )", sample, re.M):
        return "bash"
    return ""


def normalize_inline_ws(text: str) -> str:
    text = text.replace("\xa0", " ")
    text = re.sub(r"[ \t\r\n]+", " ", text)
    return text


def format_emphasis(marker: str, inner: str) -> str:
    if not inner.strip():
        return inner
    lead = len(inner) - len(inner.lstrip())
    trail = len(inner) - len(inner.rstrip())
    core = inner.strip()
    return f"{inner[:lead]}{marker}{core}{marker}{inner[len(inner) - trail:] if trail else ''}"


def escape_alt_text(text: str) -> str:
    text = normalize_inline_ws(text).strip()
    return text.replace("[", r"\[").replace("]", r"\]")


def extract_image_candidates(img: Tag) -> list[str]:
    """Return ordered URL candidates: signed substackcdn URL first, raw S3 fallback."""
    candidates: list[str] = []
    # Prefer img[src] (signed substackcdn.com fetch URL, always works even when bucketeer S3 403s)
    src = (img.get("src") or "").strip()
    if src:
        candidates.append(src)
    # Also check parent anchor href (often full-res substackcdn URL)
    parent_a = img.find_parent("a")
    if parent_a and parent_a.get("href"):
        href = str(parent_a["href"]).strip()
        if "substackcdn.com/image/fetch" in href and href not in candidates:
            candidates.append(href)
    da = img.get("data-attrs")
    if da:
        try:
            data = json.loads(da)
            raw = (data.get("src") or "").strip()
            if raw and raw not in candidates:
                candidates.append(raw)
        except Exception:
            pass
    return candidates


def download_and_optimize_image(
    url_or_candidates: str | list[str],
    slug: str,
    idx: int,
) -> tuple[str, int, int]:
    """Download image, optimize with Pillow, write to both public/ and apps/hub/."""
    candidates = [url_or_candidates] if isinstance(url_or_candidates, str) else url_or_candidates
    raw_bytes = b""
    content_type = ""
    used_url = ""
    last_err: Optional[Exception] = None
    for url in candidates:
        try:
            req = urllib.request.Request(url, headers={"User-Agent": USER_AGENT, "Accept": "image/jpeg,image/png,image/gif,*/*;q=0.8"})
            with urllib.request.urlopen(req, timeout=45) as resp:
                raw_bytes = resp.read()
                content_type = (resp.headers.get("Content-Type") or "").lower()
                used_url = url
                break
        except Exception as exc:
            last_err = exc
    if not raw_bytes:
        raise RuntimeError(f"Failed to download image for {slug} (#{idx}): {candidates} -> {last_err}")

    url = used_url
    raw_size = len(raw_bytes)
    img_format = ""
    is_gif = "gif" in content_type or urlparse(url).path.lower().endswith(".gif")
    is_png = "png" in content_type or urlparse(url).path.lower().endswith(".png")

    pub_dir = PUBLIC_ASSETS_DIR / slug
    hub_dir = HUB_ASSETS_DIR / slug
    pub_dir.mkdir(parents=True, exist_ok=True)
    hub_dir.mkdir(parents=True, exist_ok=True)

    # Preserve animated GIFs verbatim
    if is_gif:
        with Image.open(io.BytesIO(raw_bytes)) as im:
            n_frames = getattr(im, "n_frames", 1)
        if n_frames > 1:
            filename = f"img-{idx:02d}.gif"
            out_bytes = raw_bytes
            (pub_dir / filename).write_bytes(out_bytes)
            (hub_dir / filename).write_bytes(out_bytes)
            return f"/assets/blog/{slug}/{filename}", raw_size, len(out_bytes)

    with Image.open(io.BytesIO(raw_bytes)) as im:
        im = ImageOps.exif_transpose(im)
        img_format = (im.format or "").upper()
        has_alpha = im.mode in ("RGBA", "LA") or (
            im.mode == "P" and "transparency" in im.info
        )

        # Resize down if wider than MAX_IMAGE_WIDTH
        if im.width > MAX_IMAGE_WIDTH:
            new_h = int(round(im.height * (MAX_IMAGE_WIDTH / im.width)))
            im = im.resize((MAX_IMAGE_WIDTH, new_h), Image.Resampling.LANCZOS)

        buf = io.BytesIO()
        # Convert JPEGs and very large opaque non-screenshot PNGs to progressive JPEG
        keep_png = (img_format == "PNG" or is_png) and (has_alpha or raw_size <= 450_000)

        if keep_png:
            filename = f"img-{idx:02d}.png"
            im.save(buf, format="PNG", optimize=True)
            out_bytes = buf.getvalue()
            # If resizing/re-saving made a small PNG larger, keep original bytes if unmodified
            if len(out_bytes) > raw_size and im.width <= MAX_IMAGE_WIDTH:
                buf_raw = io.BytesIO(raw_bytes)
                with Image.open(buf_raw) as orig_im:
                    if orig_im.width <= MAX_IMAGE_WIDTH and (orig_im.format or "").upper() == "PNG":
                        out_bytes = raw_bytes
        else:
            # Also try JPEG for large opaque PNGs; keep whichever is meaningfully smaller
            if im.mode not in ("RGB", "L"):
                if has_alpha:
                    bg = Image.new("RGB", im.size, (243, 239, 227))
                    rgba = im.convert("RGBA")
                    bg.paste(rgba, mask=rgba.split()[3])
                    im_rgb = bg
                else:
                    im_rgb = im.convert("RGB")
            else:
                im_rgb = im

            im_rgb.save(buf, format="JPEG", quality=JPEG_QUALITY, optimize=True, progressive=True)
            jpeg_bytes = buf.getvalue()

            if img_format == "PNG" or is_png:
                png_buf = io.BytesIO()
                im.save(png_buf, format="PNG", optimize=True)
                png_bytes = png_buf.getvalue()
                if len(png_bytes) <= len(jpeg_bytes) * 1.15:
                    filename = f"img-{idx:02d}.png"
                    out_bytes = png_bytes
                else:
                    filename = f"img-{idx:02d}.jpg"
                    out_bytes = jpeg_bytes
            else:
                filename = f"img-{idx:02d}.jpg"
                out_bytes = jpeg_bytes

    (pub_dir / filename).write_bytes(out_bytes)
    (hub_dir / filename).write_bytes(out_bytes)
    return f"/assets/blog/{slug}/{filename}", raw_size, len(out_bytes)


def convert_video_embed(tag: Tag) -> Optional[str]:
    cls = " ".join(tag.get("class") or [])
    if "youtube-wrap" in cls:
        da = tag.get("data-attrs") or "{}"
        try:
            data = json.loads(da)
            vid = data.get("videoId")
            start = data.get("startTime")
            if vid:
                url = f"https://www.youtube.com/watch?v={vid}"
                if start and str(start).isdigit() and int(start) > 0:
                    url += f"&t={start}s"
                return f"> **Watch on YouTube:** [{url}]({url})"
        except Exception:
            pass
    iframe = tag if tag.name == "iframe" else tag.find("iframe")
    if iframe and iframe.get("src"):
        src = iframe["src"]
        parsed = urlparse(src)
        if "youtube" in parsed.netloc:
            vid = parsed.path.rstrip("/").split("/")[-1]
            qs = parse_qs(parsed.query)
            url = f"https://www.youtube.com/watch?v={vid}"
            if "start" in qs and qs["start"][0].isdigit() and int(qs["start"][0]) > 0:
                url += f"&t={qs['start'][0]}s"
            return f"> **Watch on YouTube:** [{url}]({url})"
        if "vimeo" in parsed.netloc:
            vid = parsed.path.rstrip("/").split("/")[-1]
            url = f"https://vimeo.com/{vid}"
            return f"> **Watch on Vimeo:** [{url}]({url})"
    return None


def convert_gist(tag: Tag) -> Optional[str]:
    filename = ""
    meta = tag.find("div", class_="gist-meta")
    if meta:
        for a in meta.find_all("a"):
            txt = a.get_text(strip=True)
            href = a.get("href") or ""
            if txt and txt.lower() not in ("view raw", "github"):
                filename = txt
                break
            if "/raw/" in href:
                filename = href.rsplit("/", 1)[-1]

    rows = tag.find_all("td", class_="blob-code-inner")
    if rows:
        lines = [r.get_text().replace("\xa0", " ").rstrip("\r\n") for r in rows]
        code = "\n".join(lines).rstrip("\n")
    else:
        da = tag.get("data-attrs") or ""
        if da:
            try:
                inner_html = json.loads(da).get("innerHTML", "")
                inner_soup = BeautifulSoup(inner_html, "html.parser")
                if not filename:
                    m = inner_soup.find("div", class_="gist-meta")
                    if m:
                        for a in m.find_all("a"):
                            txt = a.get_text(strip=True)
                            if txt and txt.lower() not in ("view raw", "github"):
                                filename = txt
                                break
                inner_rows = inner_soup.find_all("td", class_="blob-code-inner")
                if inner_rows:
                    lines = [r.get_text().replace("\xa0", " ").rstrip("\r\n") for r in inner_rows]
                    code = "\n".join(lines).rstrip("\n")
                else:
                    return None
            except Exception:
                return None
        else:
            return None

    lang = infer_code_lang(code, filename)
    fence = "````" if "```" in code else "```"
    return f"{fence}{lang}\n{code}\n{fence}"


def is_substack_chrome_link(a: Tag) -> bool:
    href = (a.get("href") or "").lower()
    txt = normalize_inline_ws(a.get_text()).strip().lower()
    if any(p in href for p in ("/subscribe", "/comments", "action=share", "substack.com/app")):
        return True
    if txt in ("subscribe now", "subscribe", "leave a comment", "share", "share this post"):
        return True
    return False


def render_inline(node, slug: str, img_state: dict) -> str:
    if isinstance(node, NavigableString):
        return str(node).replace("\xa0", " ")
    if not isinstance(node, Tag):
        return ""

    name = node.name.lower()
    cls = " ".join(node.get("class") or [])

    if name in ("script", "style", "button", "svg"):
        return ""
    if "image-link-expand" in cls or "subscription-widget" in cls or "button-wrapper" in cls:
        return ""

    if name == "br":
        return "\n"

    if name == "code":
        code_text = node.get_text().replace("\xa0", " ")
        if "`" in code_text:
            return f"`` {code_text} ``"
        return f"`{code_text}`"

    if name in ("strong", "b"):
        inner = "".join(render_inline(c, slug, img_state) for c in node.children)
        return format_emphasis("**", inner)

    if name in ("em", "i"):
        inner = "".join(render_inline(c, slug, img_state) for c in node.children)
        return format_emphasis("*", inner)

    if name == "img":
        candidates = extract_image_candidates(node)
        if not candidates:
            return ""
        alt = escape_alt_text(node.get("alt") or "")
        local_url = img_state["download"](candidates)
        return f"![{alt}]({local_url})"

    if name == "a":
        if is_substack_chrome_link(node):
            return ""
        href = (node.get("href") or "").strip()
        # If wrapping an image (Substack image2 lightbox link), unwrap directly
        if node.find("img") or "image-link" in cls:
            return "".join(render_inline(c, slug, img_state) for c in node.children)
        inner = "".join(render_inline(c, slug, img_state) for c in node.children)
        inner_clean = normalize_inline_ws(inner).strip()
        if not inner_clean:
            return ""
        if not href or href.startswith("#") or href.startswith("javascript:"):
            return inner_clean
        return f"[{inner_clean}]({href})"

    return "".join(render_inline(c, slug, img_state) for c in node.children)


def render_pre(pre: Tag) -> str:
    # Preserve <br> as newline inside <pre>
    clone = BeautifulSoup(str(pre), "html.parser")
    for br in clone.find_all("br"):
        br.replace_with("\n")
    text = clone.get_text().replace("\xa0", " ").strip("\r\n")
    lang = infer_code_lang(text)
    fence = "````" if "```" in text else "```"
    return f"{fence}{lang}\n{text}\n{fence}"


def render_blocks(container: Tag, slug: str, img_state: dict) -> list[str]:
    blocks: list[str] = []

    for child in container.children:
        if isinstance(child, NavigableString):
            txt = normalize_inline_ws(str(child)).strip()
            if txt and txt.lower() not in ("subscribe now", "leave a comment", "share"):
                blocks.append(txt)
            continue

        if not isinstance(child, Tag):
            continue

        name = child.name.lower()
        cls = " ".join(child.get("class") or [])

        # Strip Substack chrome widgets
        if name in ("script", "style", "button", "svg"):
            continue
        if any(
            k in cls
            for k in (
                "subscription-widget",
                "button-wrapper",
                "image-link-expand",
                "subscribe-widget",
                "footer-wrap",
                "share-dialog",
                "captioned-button",
            )
        ):
            continue

        # GitHub Gists -> fenced code blocks
        if "github-gist" in cls:
            md = convert_gist(child)
            if md:
                blocks.append(md)
            continue

        # Video embeds -> clean blockquote links
        if "youtube-wrap" in cls or "vimeo" in cls or name == "iframe":
            md = convert_video_embed(child)
            if md:
                blocks.append(md)
            continue
        if child.find("iframe") and not child.find("p"):
            md = convert_video_embed(child)
            if md:
                blocks.append(md)
            continue

        # Captioned image figures
        if "captioned-image-container" in cls or name == "figure":
            fig = child if name == "figure" else (child.find("figure") or child)
            imgs = fig.find_all("img")
            fc = fig.find("figcaption")
            caption = normalize_inline_ws(fc.get_text(" ", strip=True)).strip() if fc else ""
            if imgs:
                img_mds = []
                for im in imgs:
                    candidates = extract_image_candidates(im)
                    if not candidates:
                        continue
                    raw_alt = im.get("alt") or caption or ""
                    alt = escape_alt_text(raw_alt)
                    local_url = img_state["download"](candidates)
                    img_mds.append(f"![{alt}]({local_url})")
                if img_mds:
                    blocks.extend(img_mds)
                    if caption:
                        blocks.append(f"*{caption}*")
            continue

        # Headings
        if name in ("h1", "h2", "h3", "h4", "h5", "h6"):
            level = int(name[1])
            # Shift h1 down to h2 inside post body since template renders post title as h1
            if level == 1:
                level = 2
            inner = normalize_inline_ws(render_inline(child, slug, img_state)).strip()
            if inner:
                blocks.append(f"{'#' * level} {inner}")
            continue

        # Preformatted code blocks
        if name == "pre":
            blocks.append(render_pre(child))
            continue

        # Horizontal rule
        if name == "hr":
            blocks.append("---")
            continue

        # Blockquotes
        if name == "blockquote":
            sub_blocks = render_blocks(child, slug, img_state)
            if sub_blocks:
                quoted_lines = []
                for sb in sub_blocks:
                    for line in sb.splitlines():
                        quoted_lines.append(f"> {line}" if line.strip() else ">")
                blocks.append("\n".join(quoted_lines))
            continue

        # Lists
        if name in ("ul", "ol"):
            items = []
            for idx, li in enumerate(child.find_all("li", recursive=False), 1):
                prefix = f"{idx}." if name == "ol" else "-"
                li_text = normalize_inline_ws(
                    "".join(render_inline(c, slug, img_state) for c in li.children)
                ).strip()
                if li_text:
                    items.append(f"{prefix} {li_text}")
            if items:
                blocks.append("\n".join(items))
            continue

        # Paragraphs
        if name == "p":
            # Check for standalone video/iframe inside p
            if child.find("iframe"):
                md = convert_video_embed(child)
                if md:
                    blocks.append(md)
                continue
            inner = "".join(render_inline(c, slug, img_state) for c in child.children)
            # Clean trailing whitespace on lines while preserving intentional line breaks
            lines = [re.sub(r"[ \t]+", " ", ln).strip() for ln in inner.splitlines()]
            txt = "\n".join(ln for ln in lines if ln).strip()
            if txt and txt.lower() not in (
                "subscribe now",
                "leave a comment",
                "share",
                "thanks for reading! subscribe for free to receive new posts and support my work.",
            ):
                blocks.append(txt)
            continue

        # Generic container div/section/article/etc.
        if name in ("div", "section", "article", "center"):
            blocks.extend(render_blocks(child, slug, img_state))
            continue

        # Fallback for any other element containing text/images
        inner = "".join(render_inline(c, slug, img_state) for c in child.children).strip()
        if inner:
            blocks.append(inner)

    return blocks


def derive_excerpt(raw_desc: str, body_blocks: list[str]) -> str:
    desc = normalize_inline_ws(BeautifulSoup(raw_desc or "", "html.parser").get_text()).strip()
    if desc and desc.lower() != "introduction" and len(desc) >= 25:
        return desc[:220]

    # Pick first plain prose paragraph
    for b in body_blocks:
        s = b.strip()
        if (
            not s
            or s.startswith("#")
            or s.startswith("![")
            or s.startswith("```")
            or s.startswith(">")
            or s.startswith("*")
            or s.startswith("-")
            or re.match(r"^\d+\.", s)
        ):
            continue
        # Strip inline markdown links and formatting for excerpt
        s = re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", s)
        s = re.sub(r"[*_`]", "", s)
        s = normalize_inline_ws(s).strip()
        if len(s) >= 25:
            if len(s) <= 180:
                return s
            cut = s[:177].rsplit(" ", 1)[0].rstrip(",;:")
            return cut + "…"
    return desc or "Read on ericgitonga.com/blog."


def strip_trailing_substack_cta(blocks: list[str]) -> list[str]:
    """Remove any trailing Substack CTA boilerplate blocks."""
    noise = {
        "subscribe now",
        "leave a comment",
        "share",
        "share this post",
        "thanks for reading!",
        "subscribe",
    }
    while blocks:
        last_plain = re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", blocks[-1])
        last_plain = re.sub(r"[*_`]", "", last_plain).strip().lower()
        if last_plain in noise or last_plain == "":
            blocks.pop()
        else:
            break
    return blocks


def format_frontmatter(meta: dict) -> str:
    dumped = yaml.safe_dump(
        meta,
        allow_unicode=True,
        sort_keys=False,
        width=1000,
    ).strip()
    return f"---\n{dumped}\n---\n"


def main() -> None:
    feed_bytes = fetch_feed_bytes()
    root = ET.fromstring(feed_bytes)
    items = root.findall("./channel/item")
    if not items:
        raise SystemExit("No <item> entries found in RSS feed.")

    CONTENT_BLOG_DIR.mkdir(parents=True, exist_ok=True)
    HUB_POSTS_DIR.mkdir(parents=True, exist_ok=True)
    PUBLIC_ASSETS_DIR.mkdir(parents=True, exist_ok=True)
    HUB_ASSETS_DIR.mkdir(parents=True, exist_ok=True)

    total_raw = 0
    total_opt = 0
    total_imgs = 0
    seen_slugs: set[str] = set()
    summary = []

    for i, item in enumerate(items, 1):
        title = (item.findtext("title") or "").strip()
        link = (item.findtext("link") or "").strip()
        pub_raw = (item.findtext("pubDate") or "").strip()
        desc = (item.findtext("description") or "").strip()
        html_body = item.findtext("{http://purl.org/rss/1.0/modules/content/}encoded") or ""

        slug = clean_slug(link)
        if slug in seen_slugs:
            raise SystemExit(f"Duplicate slug detected: {slug}")
        seen_slugs.add(slug)

        pub_dt = email.utils.parsedate_to_datetime(pub_raw)
        date_str = pub_dt.date().isoformat()

        # Clean destination image folders for idempotent reruns
        for base in (PUBLIC_ASSETS_DIR, HUB_ASSETS_DIR):
            target = base / slug
            if target.exists():
                shutil.rmtree(target)

        img_counter = {"n": 0, "cache": {}, "raw": 0, "opt": 0}

        def download_fn(candidates: list[str]) -> str:
            key = candidates[0]
            if key in img_counter["cache"]:
                return img_counter["cache"][key]
            img_counter["n"] += 1
            local_url, raw_b, opt_b = download_and_optimize_image(
                candidates, slug, img_counter["n"]
            )
            img_counter["cache"][key] = local_url
            img_counter["raw"] += raw_b
            img_counter["opt"] += opt_b
            return local_url

        img_state = {"download": download_fn}
        soup = BeautifulSoup(html_body, "html.parser")
        blocks = render_blocks(soup, slug, img_state)
        blocks = strip_trailing_substack_cta(blocks)

        excerpt = derive_excerpt(desc, blocks)
        meta = {
            "title": title,
            "date": date_str,
            "excerpt": excerpt,
            "slug": slug,
        }
        md_content = format_frontmatter(meta) + "\n" + "\n\n".join(blocks).strip() + "\n"

        (CONTENT_BLOG_DIR / f"{slug}.md").write_text(md_content, encoding="utf-8")
        (HUB_POSTS_DIR / f"{slug}.md").write_text(md_content, encoding="utf-8")

        n_imgs = img_counter["n"]
        r_mb = img_counter["raw"] / (1024 * 1024)
        o_mb = img_counter["opt"] / (1024 * 1024)
        total_raw += img_counter["raw"]
        total_opt += img_counter["opt"]
        total_imgs += n_imgs
        summary.append((i, date_str, slug, title, n_imgs, r_mb, o_mb))
        print(
            f"[{i:2d}/{len(items)}] {date_str} {slug:48s} "
            f"imgs={n_imgs:2d} ({r_mb:5.2f} MB -> {o_mb:4.2f} MB)"
        )

    print("\n" + "=" * 72)
    print(f"Imported {len(summary)} posts, {total_imgs} images.")
    print(
        f"Total image size: {total_raw / (1024*1024):.2f} MB -> "
        f"{total_opt / (1024*1024):.2f} MB "
        f"({(1 - total_opt / max(total_raw, 1)) * 100:.1f}% savings)"
    )
    print("=" * 72)


if __name__ == "__main__":
    main()
