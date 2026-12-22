<?php
/** @var array $post */
?>
<style>
  .post-page {
    max-width: 680px;
    margin: 0 auto;
    padding: clamp(2rem, 5vw, 3.5rem) 1.5rem 4rem;
    width: 100%;
  }
  .post-meta {
    font-family: var(--mono);
    font-size: .72rem;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: var(--ink-muted);
    margin-bottom: .6rem;
  }
  h1 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: clamp(2.2rem, 6vw, 3.2rem);
    line-height: 1.1;
    margin: 0 0 1.5rem;
    text-wrap: balance;
  }
  .post-body {
    font-family: var(--serif);
    font-size: 1.12rem;
    line-height: 1.65;
    color: var(--ink);
  }
  .post-body p { margin: 0 0 1.25rem; }
  .post-body h2 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: 1.55rem;
    margin: 2.2rem 0 .8rem;
    line-height: 1.2;
  }
  .post-body h3 {
    font-family: var(--label);
    font-weight: 600;
    font-size: .95rem;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--ink-muted);
    margin: 1.8rem 0 .6rem;
  }
  .post-body h4 {
    font-family: var(--serif);
    font-weight: 500;
    font-size: 1.15rem;
    margin: 1.5rem 0 .5rem;
  }
  .post-body ul, .post-body ol {
    margin: 0 0 1.25rem;
    padding-left: 1.4rem;
  }
  .post-body li { margin-bottom: .45rem; }
  .post-body a {
    color: var(--accent);
    border-bottom: 1px solid var(--accent-dim);
    transition: border-color .15s ease;
    word-break: break-word;
  }
  .post-body a:hover, .post-body a:focus-visible { border-color: var(--accent); }
  .post-body figure.post-figure {
    margin: 1.75rem 0;
  }
  .post-body img {
    max-width: 100%;
    height: auto;
    display: block;
    margin: 1.5rem 0;
    border: 1px solid var(--line);
    background: var(--ground-raised);
  }
  .post-body figure.post-figure img { margin: 0 auto; }
  .post-body figcaption {
    font-family: var(--mono);
    font-size: .74rem;
    color: var(--ink-muted);
    margin-top: .5rem;
    text-align: center;
  }
  .post-body blockquote {
    margin: 1.4rem 0;
    padding: .25rem 0 .25rem 1.1rem;
    border-left: 3px solid var(--accent-dim);
    color: var(--ink-muted);
  }
  .post-body blockquote p:last-child { margin-bottom: 0; }
  .post-body hr {
    border: 0;
    border-top: 1px solid var(--line);
    margin: 2.2rem 0;
  }
  .post-body pre {
    background: var(--ground-raised);
    border: 1px solid var(--line);
    padding: 1rem;
    overflow-x: auto;
    font-family: var(--mono);
    font-size: .85rem;
    line-height: 1.5;
    margin: 1.4rem 0;
  }
  .post-body code {
    font-family: var(--mono);
    font-size: .88em;
    background: var(--ground-raised);
    padding: .1em .3em;
  }
  .post-body pre code { background: none; padding: 0; font-size: inherit; }
  .back-link {
    display: inline-block;
    margin-top: 3rem;
    font-family: var(--mono);
    font-size: .78rem;
    text-transform: uppercase;
    color: var(--accent);
    border-bottom: 1px solid var(--accent);
    padding-bottom: .2rem;
  }
</style>

<div class="post-page">
  <div class="breadcrumb" aria-label="Breadcrumb">
    <a href="/blog">← BLOG</a>
    <span class="crumb-sep">/</span>
    <span aria-current="page"><?= htmlspecialchars($post['slug'], ENT_QUOTES, 'UTF-8') ?></span>
  </div>

  <p class="post-meta"><?= date('d M Y', strtotime($post['date'])) ?></p>
  <h1><?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?></h1>

  <div class="post-body">
    <?= $post['body_html'] ?>
  </div>

  <a class="back-link" href="/blog">← Back to Blog</a>
</div>
