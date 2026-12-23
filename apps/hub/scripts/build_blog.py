#!/usr/bin/env python3
"""Generate blog.html and blog/<slug>.html from blog/posts/*.md.

Run locally (conda env `ds`) after adding/editing a post, then commit the
generated HTML alongside the Markdown source — this repo has no build step
on Vercel, so the generated files are what actually gets deployed.

    conda run -n ds python scripts/build_blog.py
"""
from __future__ import annotations

import argparse
import datetime as dt
import email.utils
import html
import re
import shutil
from pathlib import Path
from xml.sax.saxutils import escape as xml_escape

import markdown
import yaml

ROOT = Path(__file__).resolve().parent.parent
REPO_ROOT = ROOT.parent.parent
CANONICAL_POSTS_DIR = REPO_ROOT / "content" / "blog"
CANONICAL_ASSETS_DIR = REPO_ROOT / "public" / "assets" / "blog"
POSTS_DIR = ROOT / "blog" / "posts"
HUB_ASSETS_DIR = ROOT / "assets" / "blog"
OUT_DIR = ROOT / "blog"
INDEX_PATH = ROOT / "blog.html"
HUB_FEED_PATH = ROOT / "feed.xml"
PUBLIC_FEED_PATH = REPO_ROOT / "public" / "feed.xml"
SITE_URL = "https://ericgitonga.com"

FRONTMATTER_RE = re.compile(r"\A---\n(.*?)\n---\n(.*)\Z", re.DOTALL)

FONT_LINKS = (
    '<meta name="viewport" content="width=device-width, initial-scale=1">\n'
    '<link rel="icon" href="/favicon.ico" sizes="any">\n'
    '<link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">\n'
    '<link rel="icon" href="/favicon-16x16.png" type="image/png" sizes="16x16">\n'
    '<link rel="apple-touch-icon" href="/apple-touch-icon.png">\n'
    '<link rel="alternate" type="application/rss+xml" title="Tech &amp; Art with Eric" href="/feed.xml">\n'
    '<link rel="preconnect" href="https://fonts.googleapis.com">\n'
    '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>\n'
    '<link href="https://fonts.googleapis.com/css2?family=Archivo+Narrow:ital,wght@0,500;0,600;1,500'
    '&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;1,6..72,400;1,6..72,500'
    '&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">'
)

SHARED_CSS = """
  :root{
    --ground:#f3efe3;
    --ground-raised:#ece4cf;
    --ink:#241f16;
    --ink-muted:#7a7160;
    --accent:#3f6b53;
    --accent-dim:#8ba38f;
    --line:#d9cfb8;
    --serif:'Newsreader', Georgia, 'Times New Roman', serif;
    --label:'Archivo Narrow', 'Arial Narrow', sans-serif;
    --mono:'IBM Plex Mono', ui-monospace, 'SFMono-Regular', Menlo, monospace;
  }
  *{box-sizing:border-box;}
  body{
    margin:0;
    background:var(--ground);
    color:var(--ink);
    font-family:var(--label);
    line-height:1.5;
    -webkit-font-smoothing:antialiased;
  }
  a{color:inherit;text-decoration:none;}
  @media (prefers-reduced-motion:reduce){
    *{animation-duration:.01ms !important;transition-duration:.01ms !important;}
  }
  a:focus-visible, button:focus-visible{
    outline:2px solid var(--accent);
    outline-offset:3px;
  }
  .topbar{
    display:grid;
    grid-template-columns:1fr auto 1fr;
    align-items:center;
    gap:.6rem 1.5rem;
    padding:1.3rem 1.8rem;
    border-bottom:1px solid var(--line);
    position:sticky;
    top:0;
    z-index:10;
    background:var(--ground);
  }
  .topbar-home{
    justify-self:start;
    font-family:var(--mono);
    font-size:.82rem;
    font-weight:600;
    letter-spacing:.22em;
    color:var(--ink);
    transition:color .15s ease;
  }
  a.topbar-home:hover, a.topbar-home:focus-visible{color:var(--accent);}
  .topbar-plates{
    justify-self:center;
    display:flex;
    flex-wrap:wrap;
    justify-content:center;
    gap:1.25rem;
  }
  .topbar-plates a, .topbar-plates span{
    font-family:var(--mono);
    font-size:.72rem;
    font-weight:500;
    letter-spacing:.1em;
    text-transform:uppercase;
    color:var(--ink-muted);
    transition:color .15s ease;
  }
  .topbar-plates a:hover, .topbar-plates a:focus-visible{color:var(--accent);}
  .topbar-plates [aria-current="page"]{color:var(--ink);}
  .topbar-links{
    justify-self:end;
    display:flex;
    flex-wrap:wrap;
    justify-content:flex-end;
    gap:1.4rem;
  }
  .topbar-links a{
    font-family:var(--mono);
    font-size:.72rem;
    letter-spacing:.18em;
    color:var(--ink-muted);
    transition:color .15s ease;
  }
  .topbar-links a:hover, .topbar-links a:focus-visible{color:var(--accent);}
  .topbar-links [aria-current="page"]{
    font-family:var(--mono);
    font-size:.72rem;
    letter-spacing:.18em;
    color:var(--ink);
  }
  @media (max-width:760px){
    .topbar{
      grid-template-columns:1fr;
      justify-items:center;
      text-align:center;
    }
    .topbar-home, .topbar-plates, .topbar-links{justify-self:center;}
  }
  .page{
    max-width:680px;
    margin:0 auto;
    padding:clamp(2.5rem,6vw,4rem) clamp(1.25rem,4vw,1.5rem) 4rem;
  }
  h1{
    font-family:var(--serif);
    font-style:italic;
    font-weight:500;
    font-size:clamp(2.2rem,6vw,3rem);
    line-height:1.1;
    margin:0 0 .5rem;
    text-wrap:balance;
  }
  .intro{
    font-family:var(--serif);
    font-size:1.05rem;
    color:var(--ink-muted);
    max-width:36em;
    margin:0 0 1rem;
    line-height:1.5;
  }
  .rss-link{
    display:inline-block;
    font-family:var(--mono);
    font-size:.7rem;
    letter-spacing:.12em;
    text-transform:uppercase;
    color:var(--accent);
    border-bottom:1px solid var(--accent-dim);
    margin:0 0 2.5rem;
    padding-bottom:.15rem;
  }
  .rss-link:hover, .rss-link:focus-visible{border-color:var(--accent);}
  .foot{
    display:flex;
    justify-content:space-between;
    align-items:center;
    padding:.9rem 1.8rem;
    border-top:1px solid var(--line);
    font-family:var(--mono);
    font-size:.68rem;
    letter-spacing:.08em;
    color:var(--ink-muted);
  }
"""

INDEX_CSS = """
  .page{max-width:1040px;}
  .blog-header{
    text-align:center;
    max-width:640px;
    margin:0 auto 2.75rem;
  }
  .intro{margin:0 auto 1rem;}
  .rss-link{margin:0;}
  .post-date{
    display:block;
    font-family:var(--mono);
    font-size:.7rem;
    letter-spacing:.1em;
    text-transform:uppercase;
    color:var(--ink-muted);
    margin-bottom:.35rem;
  }
  .post-featured{
    max-width:720px;
    margin:0 auto 3rem;
    padding-bottom:2.5rem;
    border-bottom:1px solid var(--line);
    text-align:center;
  }
  .post-featured-img-wrap{
    display:block;
    overflow:hidden;
    margin:0 0 1.25rem;
    border:1px solid var(--line);
    background:var(--ground-raised);
  }
  .post-featured-img{
    width:100%;
    aspect-ratio:3 / 2;
    object-fit:cover;
    display:block;
    transition:transform .35s ease;
  }
  .post-featured:hover .post-featured-img{transform:scale(1.015);}
  .post-featured-title{
    font-family:var(--serif);
    font-style:italic;
    font-weight:500;
    font-size:clamp(1.75rem,3.5vw,2.3rem);
    line-height:1.15;
    margin:0 0 .55rem;
    text-wrap:balance;
  }
  .post-featured-title a{transition:color .15s ease;}
  .post-featured:hover .post-featured-title a, .post-featured-title a:focus-visible{color:var(--accent);}
  .post-featured .post-excerpt{
    font-family:var(--serif);
    font-size:1.05rem;
    color:var(--ink-muted);
    margin:0 auto;
    max-width:38em;
    line-height:1.5;
  }
  .post-grid{
    list-style:none;
    margin:0 auto;
    padding:0;
    max-width:980px;
    display:grid;
    grid-template-columns:repeat(2, minmax(0, 1fr));
    gap:1.75rem 2.25rem;
  }
  .post-card{
    display:grid;
    grid-template-columns:minmax(0, 1fr) 124px;
    gap:1rem;
    align-items:start;
    padding-bottom:1.5rem;
    border-bottom:1px solid var(--line);
  }
  .post-card.no-thumb{grid-template-columns:1fr;}
  .post-card-text{min-width:0;}
  .post-title{
    font-family:var(--serif);
    font-style:italic;
    font-weight:500;
    font-size:1.25rem;
    line-height:1.25;
    margin:0 0 .35rem;
  }
  .post-title a{transition:color .15s ease;}
  .post-card:hover .post-title a, .post-title a:focus-visible{color:var(--accent);}
  .post-card .post-excerpt{
    font-family:var(--serif);
    font-size:.92rem;
    color:var(--ink-muted);
    margin:0;
    line-height:1.45;
    display:-webkit-box;
    -webkit-line-clamp:3;
    -webkit-box-orient:vertical;
    overflow:hidden;
  }
  .post-thumb-link{
    display:block;
    overflow:hidden;
    border:1px solid var(--line);
    background:var(--ground-raised);
  }
  .post-thumb{
    width:124px;
    aspect-ratio:3 / 2;
    object-fit:cover;
    display:block;
    transition:transform .3s ease;
  }
  .post-card:hover .post-thumb{transform:scale(1.03);}
  @media (max-width:760px){
    .post-grid{grid-template-columns:1fr; gap:1.5rem;}
    .post-card{grid-template-columns:minmax(0, 1fr) 104px; gap:.85rem;}
    .post-thumb{width:104px;}
  }
  @media (prefers-reduced-motion:reduce){
    .post-featured-img, .post-thumb{transition:none;}
    .post-featured:hover .post-featured-img, .post-card:hover .post-thumb{transform:none;}
  }
"""

POST_CSS = """
  .post-meta{
    font-family:var(--mono);
    font-size:.72rem;
    letter-spacing:.08em;
    text-transform:uppercase;
    color:var(--ink-muted);
    margin:0 0 2rem;
  }
  .post-body{
    font-family:var(--serif);
    font-size:1.08rem;
    line-height:1.65;
  }
  .post-body p{margin:0 0 1.2rem;}
  .post-body h2{
    font-family:var(--serif);
    font-style:italic;
    font-weight:500;
    font-size:1.5rem;
    margin:2rem 0 .8rem;
  }
  .post-body h3{
    font-family:var(--label);
    font-weight:600;
    font-size:.95rem;
    text-transform:uppercase;
    letter-spacing:.05em;
    color:var(--ink-muted);
    margin:1.8rem 0 .6rem;
  }
  .post-body ul, .post-body ol{margin:0 0 1.2rem; padding-left:1.4rem;}
  .post-body li{margin-bottom:.4rem;}
  .post-body a{color:var(--accent); border-bottom:1px solid var(--accent-dim); word-break:break-word;}
  .post-body a:hover, .post-body a:focus-visible{border-color:var(--accent);}
  .post-body figure.post-figure{margin:1.75rem 0;}
  .post-body img{
    max-width:100%;
    height:auto;
    display:block;
    margin:1.5rem auto;
    border:1px solid var(--line);
    background:var(--ground-raised);
  }
  .post-body figure.post-figure img{margin:0 auto;}
  .post-body figcaption{
    font-family:var(--serif);
    font-style:italic;
    font-size:.92rem;
    color:var(--ink-muted);
    margin-top:.55rem;
    text-align:center;
  }
  .post-body hr{
    border:0;
    border-top:1px solid var(--line);
    margin:2.2rem 0;
  }
  .post-body pre{
    background:var(--ground-raised);
    border:1px solid var(--line);
    padding:1rem;
    overflow-x:auto;
    font-family:var(--mono);
    font-size:.85rem;
    line-height:1.5;
    margin:1.4rem 0;
  }
  .post-body code{
    font-family:var(--mono);
    font-size:.9em;
    background:var(--ground-raised);
    padding:.1em .3em;
  }
  .post-body pre code{background:none; padding:0;}
  .post-body blockquote{
    margin:0 0 1.2rem;
    padding-left:1rem;
    border-left:3px solid var(--accent-dim);
    color:var(--ink-muted);
  }
  .post-nav{
    display:grid;
    grid-template-columns:1fr auto 1fr;
    align-items:start;
    gap:1rem;
    margin-top:3rem;
    padding-top:1.5rem;
    border-top:1px solid var(--line);
  }
  .post-nav-link{
    display:flex;
    flex-direction:column;
    gap:.25rem;
    min-width:0;
    border-bottom:none !important;
  }
  .post-nav-prev{justify-self:start; text-align:left;}
  .post-nav-top{margin-top:0; margin-bottom:2rem; padding-top:0; padding-bottom:1.25rem; border-top:none; border-bottom:1px solid var(--line);}
  .post-nav-blog{justify-self:center; text-align:center;}
  .post-nav-next{justify-self:end; text-align:right;}
  .post-nav-label{
    font-family:var(--mono);
    font-size:.76rem;
    letter-spacing:.04em;
    color:var(--accent);
    border-bottom:1px solid var(--accent-dim);
    padding-bottom:.15rem;
    white-space:nowrap;
    width:fit-content;
    transition:border-color .15s ease;
  }
  .post-nav-next .post-nav-label{align-self:flex-end;}
  .post-nav-blog .post-nav-label{align-self:center;}
  .post-nav-link:hover .post-nav-label,
  .post-nav-link:focus-visible .post-nav-label{border-color:var(--accent);}
  .post-nav-title{
    font-family:var(--serif);
    font-style:italic;
    font-size:.92rem;
    line-height:1.3;
    color:var(--ink-muted);
    display:-webkit-box;
    -webkit-line-clamp:2;
    -webkit-box-orient:vertical;
    overflow:hidden;
  }
  @media (max-width:520px){
    .post-nav{gap:.6rem;}
    .post-nav-label{font-size:.7rem;}
    .post-nav-title{display:none;}
  }
"""

MD = markdown.Markdown(extensions=["fenced_code", "tables", "smarty"])


def load_post(path: Path) -> dict:
    text = path.read_text(encoding="utf-8")
    m = FRONTMATTER_RE.match(text)
    if not m:
        raise ValueError(f"{path}: missing YAML frontmatter (--- ... ---)")
    meta = yaml.safe_load(m.group(1)) or {}
    body_md = m.group(2).strip()
    MD.reset()
    body_html = MD.convert(body_md)

    required = ("title", "date", "excerpt")
    missing = [k for k in required if k not in meta]
    if missing:
        raise ValueError(f"{path}: frontmatter missing {missing}")

    slug = meta.get("slug") or path.stem
    date_val = meta["date"]
    if isinstance(date_val, str):
        date_val = dt.date.fromisoformat(date_val)
    title_str = str(meta["title"])

    image = str(meta["image"]).strip() if meta.get("image") else None
    image_alt = str(meta["image_alt"]).strip() if meta.get("image_alt") else ""
    img_m = re.search(r'<img\b[^>]*\bsrc="([^"]+)"[^>]*>', body_html, re.IGNORECASE)
    if img_m:
        if not image:
            image = html.unescape(img_m.group(1))
        if not image_alt:
            alt_m = re.search(r'\balt="([^"]*)"', img_m.group(0), re.IGNORECASE)
            if alt_m:
                image_alt = html.unescape(alt_m.group(1))
    if not image_alt:
        image_alt = title_str

    return {
        "slug": slug,
        "title": title_str,
        "excerpt": str(meta["excerpt"]),
        "date": date_val,
        "image": image,
        "image_alt": image_alt,
        "body_html": body_html,
        "source": path.name,
    }


def page_shell(title: str, description: str, is_index: bool, extra_css: str, body: str) -> str:
    safe_title = html.escape(title, quote=True)
    safe_desc = html.escape(description, quote=True)
    blog_nav = '<span aria-current="page">Blog</span>' if is_index else '<a href="/blog">Blog</a>'
    full_title = safe_title if is_index else f"{safe_title} — Tech &amp; Art with Eric"
    return f"""<title>{full_title}</title>
{FONT_LINKS}
<meta name="description" content="{safe_desc}">

<style>
{SHARED_CSS}
{extra_css}
</style>

<header class="topbar">
  <a class="topbar-home" href="/">ERIC GITONGA</a>
  <nav class="topbar-plates" aria-label="Plates">
      <a href="/dudus">Dudus</a>
      <a href="/drops">Drops</a>
      <a href="/daguerreotypes">Daguerreotypes</a>
      <a href="/daubs">Daubs</a>
      <a href="/diffs">Diffs</a>
  </nav>
  <nav class="topbar-links" aria-label="Site">
      <a href="/#bio-modal">Bio</a>
      {blog_nav}
      <a href="https://shop.ericgitonga.com">Shop</a>
      <a href="/#contact-modal">Contact</a>
  </nav>
</header>

{body}

<footer class="foot">
  <span>ERIC GITONGA</span>
  <span>ericgitonga.com/blog</span>
</footer>
"""


def render_index(posts: list[dict]) -> str:
    featured = posts[0] if posts else None
    subsequent = posts[1:]

    featured_html = ""
    if featured is not None:
        safe_ft = html.escape(featured["title"])
        safe_fe = html.escape(featured["excerpt"])
        img_block = ""
        if featured.get("image"):
            img_block = (
                f'    <a class="post-featured-img-wrap" href="/blog/{featured["slug"]}">\n'
                f'      <img class="post-featured-img" src="{html.escape(featured["image"], quote=True)}"'
                f' alt="{html.escape(featured["image_alt"], quote=True)}" fetchpriority="high">\n'
                "    </a>\n"
            )
        featured_html = (
            '  <article class="post-featured">\n'
            f"{img_block}"
            f'    <span class="post-date">{featured["date"]:%d %b %Y}</span>\n'
            f'    <h2 class="post-featured-title"><a href="/blog/{featured["slug"]}">{safe_ft}</a></h2>\n'
            f'    <p class="post-excerpt">{safe_fe}</p>\n'
            "  </article>\n"
        )

    items = []
    for post in subsequent:
        safe_title = html.escape(post["title"])
        safe_excerpt = html.escape(post["excerpt"])
        has_thumb = bool(post.get("image"))
        card_cls = "post-card" if has_thumb else "post-card no-thumb"
        thumb_html = ""
        if has_thumb:
            thumb_html = (
                f'\n      <a class="post-thumb-link" href="/blog/{post["slug"]}" tabindex="-1" aria-hidden="true">'
                f'<img class="post-thumb" src="{html.escape(post["image"], quote=True)}" alt="" loading="lazy"></a>'
            )
        items.append(
            f'    <li class="{card_cls}">\n'
            '      <div class="post-card-text">\n'
            f'        <span class="post-date">{post["date"]:%d %b %Y}</span>\n'
            f'        <h2 class="post-title"><a href="/blog/{post["slug"]}">{safe_title}</a></h2>\n'
            f'        <p class="post-excerpt">{safe_excerpt}</p>\n'
            f"      </div>{thumb_html}\n"
            "    </li>"
        )

    grid_html = ""
    if items:
        grid_html = '  <ul class="post-grid">\n' + "\n".join(items) + "\n  </ul>\n"

    body = (
        '<div class="page">\n'
        '  <header class="blog-header">\n'
        "    <h1>Tech &amp; Art with Eric</h1>\n"
        '    <p class="intro">Tech and art — software, photography, drawing, watercolour, and dudus,'
        " in whatever combination a given post needs.</p>\n"
        '    <a class="rss-link" href="/feed.xml">RSS Feed</a>\n'
        "  </header>\n"
        f"{featured_html}{grid_html}"
        "</div>"
    )
    return page_shell(
        "Tech & Art with Eric",
        "Tech and art — software, photography, drawing, watercolour, and dudus.",
        True,
        INDEX_CSS,
        body,
    )


def render_post(post: dict, prev_post: dict | None = None, next_post: dict | None = None) -> str:
    safe_title = html.escape(post["title"])
    body_html = re.sub(r"<img (?![^>]*loading=)", '<img loading="lazy" ', post["body_html"])
    body_html = re.sub(
        r"<p>(<img [^>]+>)</p>\s*<p><em>(.*?)</em>\*?</p>",
        r'<figure class="post-figure">\1<figcaption><em>\2</em></figcaption></figure>',
        body_html,
        flags=re.DOTALL,
    )
    body_html = re.sub(
        r"<p>(<img [^>]+>)</p>",
        r'<figure class="post-figure">\1</figure>',
        body_html,
    )
    if prev_post is not None:
        prev_html = (
            f'    <a class="post-nav-link post-nav-prev" href="/blog/{prev_post["slug"]}">\n'
            '      <span class="post-nav-label">← Previous</span>\n'
            f'      <span class="post-nav-title">{html.escape(prev_post["title"])}</span>\n'
            '    </a>'
        )
    else:
        prev_html = '    <span aria-hidden="true"></span>'

    if next_post is not None:
        next_html = (
            f'    <a class="post-nav-link post-nav-next" href="/blog/{next_post["slug"]}">\n'
            '      <span class="post-nav-label">Next →</span>\n'
            f'      <span class="post-nav-title">{html.escape(next_post["title"])}</span>\n'
            '    </a>'
        )
    else:
        next_html = '    <span aria-hidden="true"></span>'

    nav_inner = (
        f"{prev_html}\n"
        '    <a class="post-nav-link post-nav-blog" href="/blog">\n'
        '      <span class="post-nav-label">↑ Back to Blog</span>\n'
        '    </a>\n'
        f"{next_html}\n"
    )
    body = (
        '<div class="page">\n'
        '  <nav class="post-nav post-nav-top" aria-label="Top post navigation">\n'
        f"{nav_inner}"
        '  </nav>\n'
        f'  <p class="post-meta">{post["date"]:%d %b %Y}</p>\n'
        f"  <h1>{safe_title}</h1>\n"
        f'  <div class="post-body">\n{body_html}\n  </div>\n'
        '  <nav class="post-nav" aria-label="Post navigation">\n'
        f"{nav_inner}"
        '  </nav>\n'
        "</div>"
    )
    return page_shell(post["title"], post["excerpt"], False, POST_CSS, body)


def render_rss(posts: list[dict]) -> str:
    # Deterministic lastBuildDate derived from the newest post so repeated builds are byte-identical
    newest_date = posts[0]["date"]
    build_rfc = email.utils.format_datetime(
        dt.datetime.combine(newest_date, dt.time(12, 0), tzinfo=dt.timezone.utc)
    )
    items_xml = []
    for post in posts:
        url = f"{SITE_URL}/blog/{post['slug']}"
        pub_dt = dt.datetime.combine(post["date"], dt.time(12, 0), tzinfo=dt.timezone.utc)
        pub_rfc = email.utils.format_datetime(pub_dt)
        items_xml.append(
            "    <item>\n"
            f"      <title>{xml_escape(post['title'])}</title>\n"
            f"      <link>{xml_escape(url)}</link>\n"
            f"      <guid isPermaLink=\"true\">{xml_escape(url)}</guid>\n"
            f"      <pubDate>{pub_rfc}</pubDate>\n"
            f"      <description>{xml_escape(post['excerpt'])}</description>\n"
            "    </item>"
        )
    return (
        '<?xml version="1.0" encoding="UTF-8"?>\n'
        '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">\n'
        "  <channel>\n"
        "    <title>Tech &amp; Art with Eric</title>\n"
        f"    <link>{SITE_URL}/blog</link>\n"
        "    <description>Tech and art — software, photography, drawing, watercolour, and dudus.</description>\n"
        "    <language>en</language>\n"
        f"    <lastBuildDate>{build_rfc}</lastBuildDate>\n"
        f'    <atom:link href="{SITE_URL}/feed.xml" rel="self" type="application/rss+xml"/>\n'
        + "\n".join(items_xml)
        + "\n  </channel>\n</rss>\n"
    )


def list_relative_files(base: Path, pattern: str = "*") -> dict[Path, Path]:
    if not base.is_dir():
        return {}
    return {
        p.relative_to(base): p
        for p in sorted(base.rglob(pattern))
        if p.is_file()
    }


def sync_markdown_and_assets(check_only: bool) -> list[str]:
    """Sync canonical content/blog/*.md and public/assets/blog/** into apps/hub/."""
    drifts: list[str] = []

    # 1. Markdown posts: content/blog/*.md -> apps/hub/blog/posts/*.md
    src_md = {p.name: p for p in sorted(CANONICAL_POSTS_DIR.glob("*.md"))}
    dst_md = {p.name: p for p in sorted(POSTS_DIR.glob("*.md"))} if POSTS_DIR.is_dir() else {}

    for name, src_path in src_md.items():
        dst_path = POSTS_DIR / name
        src_bytes = src_path.read_bytes()
        if not dst_path.is_file() or dst_path.read_bytes() != src_bytes:
            if check_only:
                drifts.append(f"markdown out of sync: apps/hub/blog/posts/{name}")
            else:
                POSTS_DIR.mkdir(parents=True, exist_ok=True)
                dst_path.write_bytes(src_bytes)
                print(f"synced blog/posts/{name}")

    for stale_name in sorted(set(dst_md) - set(src_md)):
        if check_only:
            drifts.append(f"stale markdown in hub: apps/hub/blog/posts/{stale_name}")
        else:
            dst_md[stale_name].unlink()
            print(f"removed stale blog/posts/{stale_name}")

    # 2. Blog assets: public/assets/blog/** -> apps/hub/assets/blog/**
    src_assets = list_relative_files(CANONICAL_ASSETS_DIR)
    dst_assets = list_relative_files(HUB_ASSETS_DIR)

    for rel, src_path in src_assets.items():
        dst_path = HUB_ASSETS_DIR / rel
        if not dst_path.is_file() or dst_path.read_bytes() != src_path.read_bytes():
            if check_only:
                drifts.append(f"asset out of sync: apps/hub/assets/blog/{rel}")
            else:
                dst_path.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(src_path, dst_path)
                print(f"synced assets/blog/{rel}")

    for stale_rel in sorted(set(dst_assets) - set(src_assets)):
        if check_only:
            drifts.append(f"stale asset in hub: apps/hub/assets/blog/{stale_rel}")
        else:
            stale_path = dst_assets[stale_rel]
            stale_path.unlink()
            print(f"removed stale assets/blog/{stale_rel}")
            # Remove empty parent directories inside apps/hub/assets/blog
            parent = stale_path.parent
            while parent != HUB_ASSETS_DIR and parent.is_dir() and not any(parent.iterdir()):
                parent.rmdir()
                parent = parent.parent

    return drifts


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Build or verify static hub blog pages, synced assets, and RSS feeds from content/blog."
    )
    parser.add_argument(
        "--check",
        action="store_true",
        help="Verify committed files match canonical content/blog and public/assets/blog without writing.",
    )
    args = parser.parse_args()

    if not CANONICAL_POSTS_DIR.is_dir():
        raise SystemExit(f"Canonical posts directory not found: {CANONICAL_POSTS_DIR}")

    md_files = sorted(CANONICAL_POSTS_DIR.glob("*.md"))
    if not md_files:
        raise SystemExit(f"No posts found in {CANONICAL_POSTS_DIR}")

    posts = [load_post(p) for p in md_files]
    posts.sort(key=lambda p: (p["date"], p["slug"]), reverse=True)

    slugs = [p["slug"] for p in posts]
    dupes = {s for s in slugs if slugs.count(s) > 1}
    if dupes:
        raise SystemExit(f"Duplicate slugs: {dupes}")

    drifts = sync_markdown_and_assets(check_only=args.check)

    if not args.check:
        OUT_DIR.mkdir(exist_ok=True)

    # Render & write or verify blog.html
    expected_index = render_index(posts)
    if args.check:
        if not INDEX_PATH.is_file() or INDEX_PATH.read_text(encoding="utf-8") != expected_index:
            drifts.append("apps/hub/blog.html is out of date")
    else:
        INDEX_PATH.write_text(expected_index, encoding="utf-8")
        print(f"wrote {INDEX_PATH.relative_to(ROOT)}")

    # Render & write or verify each post HTML
    expected_html_names = {f"{p['slug']}.html" for p in posts}
    for i, post in enumerate(posts):
        prev_post = posts[i + 1] if i + 1 < len(posts) else None
        next_post = posts[i - 1] if i > 0 else None
        out_path = OUT_DIR / f"{post['slug']}.html"
        expected_post_html = render_post(post, prev_post, next_post)
        if args.check:
            if not out_path.is_file() or out_path.read_text(encoding="utf-8") != expected_post_html:
                drifts.append(f"apps/hub/blog/{out_path.name} is out of date")
        else:
            out_path.write_text(expected_post_html, encoding="utf-8")
            print(f"wrote {out_path.relative_to(ROOT)}  (from {post['source']})")

    # Detect or remove stale generated post HTML files
    existing_htmls = {p.name: p for p in sorted(OUT_DIR.glob("*.html"))} if OUT_DIR.is_dir() else {}
    for stale_html in sorted(set(existing_htmls) - expected_html_names):
        if args.check:
            drifts.append(f"stale HTML in hub: apps/hub/blog/{stale_html}")
        else:
            existing_htmls[stale_html].unlink()
            print(f"removed stale blog/{stale_html}")

    # Render & write or verify RSS feeds
    rss_xml = render_rss(posts)
    for feed_path, rel_label in (
        (HUB_FEED_PATH, "apps/hub/feed.xml"),
        (PUBLIC_FEED_PATH, "public/feed.xml"),
    ):
        if args.check:
            if not feed_path.is_file() or feed_path.read_text(encoding="utf-8") != rss_xml:
                drifts.append(f"{rel_label} is out of date")
        elif feed_path.parent.is_dir():
            feed_path.write_text(rss_xml, encoding="utf-8")
            print(f"wrote {rel_label}")

    if args.check:
        if drifts:
            print("Blog build check FAILED — drift detected:")
            for d in drifts:
                print(f"  - {d}")
            raise SystemExit(1)
        print(f"Blog build check PASSED: {len(posts)} post(s), synced assets, and RSS feeds match canonical source.")
        return

    print(f"\n{len(posts)} post(s) built deterministically + synced + RSS feeds generated.")


if __name__ == "__main__":
    main()
