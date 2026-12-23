<?php
/**
 * @var array $post
 * @var ?array $prevPost
 * @var ?array $nextPost
 */
$prevPost = $prevPost ?? null;
$nextPost = $nextPost ?? null;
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
    font-family: var(--serif);
    font-style: italic;
    font-size: .92rem;
    color: var(--ink-muted);
    margin-top: .55rem;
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
  .post-nav {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: start;
    gap: 1rem;
    margin-top: 3rem;
    padding-top: 1.5rem;
    border-top: 1px solid var(--line);
  }
  .post-nav-top {
    margin-top: 0;
    margin-bottom: 2rem;
    padding-top: 0;
    padding-bottom: 1.25rem;
    border-top: none;
    border-bottom: 1px solid var(--line);
  }
  .post-nav-link {
    display: flex;
    flex-direction: column;
    gap: .25rem;
    min-width: 0;
  }
  .post-nav-prev { justify-self: start; text-align: left; }
  .post-nav-blog { justify-self: center; text-align: center; }
  .post-nav-next { justify-self: end; text-align: right; }
  .post-nav-label {
    font-family: var(--mono);
    font-size: .76rem;
    letter-spacing: .04em;
    color: var(--accent);
    border-bottom: 1px solid var(--accent-dim);
    padding-bottom: .15rem;
    white-space: nowrap;
    width: fit-content;
    transition: border-color .15s ease;
  }
  .post-nav-next .post-nav-label { align-self: flex-end; }
  .post-nav-blog .post-nav-label { align-self: center; }
  .post-nav-link:hover .post-nav-label,
  .post-nav-link:focus-visible .post-nav-label { border-color: var(--accent); }
  .post-nav-title {
    font-family: var(--serif);
    font-style: italic;
    font-size: .92rem;
    line-height: 1.3;
    color: var(--ink-muted);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  @media (max-width: 520px) {
    .post-nav { gap: .6rem; }
    .post-nav-label { font-size: .7rem; }
    .post-nav-title { display: none; }
  }
</style>

<?php
$renderPostNav = static function (string $extraClass, string $ariaLabel) use ($prevPost, $nextPost): void {
?>
  <nav class="post-nav<?= $extraClass ?>" aria-label="<?= htmlspecialchars($ariaLabel, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($prevPost !== null): ?>
      <a class="post-nav-link post-nav-prev" href="/blog/<?= htmlspecialchars($prevPost['slug'], ENT_QUOTES, 'UTF-8') ?>">
        <span class="post-nav-label">← Previous</span>
        <span class="post-nav-title"><?= htmlspecialchars($prevPost['title'], ENT_QUOTES, 'UTF-8') ?></span>
      </a>
    <?php else: ?>
      <span aria-hidden="true"></span>
    <?php endif; ?>

    <a class="post-nav-link post-nav-blog" href="/blog">
      <span class="post-nav-label">↑ Back to Blog</span>
    </a>

    <?php if ($nextPost !== null): ?>
      <a class="post-nav-link post-nav-next" href="/blog/<?= htmlspecialchars($nextPost['slug'], ENT_QUOTES, 'UTF-8') ?>">
        <span class="post-nav-label">Next →</span>
        <span class="post-nav-title"><?= htmlspecialchars($nextPost['title'], ENT_QUOTES, 'UTF-8') ?></span>
      </a>
    <?php else: ?>
      <span aria-hidden="true"></span>
    <?php endif; ?>
  </nav>
<?php
};
?>

<div class="post-page">
  <?php $renderPostNav(' post-nav-top', 'Top post navigation'); ?>

  <p class="post-meta"><?= date('d M Y', strtotime($post['date'])) ?></p>
  <h1><?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?></h1>

  <div class="post-body">
    <?= $post['body_html'] ?>
  </div>

  <?php require __DIR__ . '/_comments.php'; ?>

  <?php require __DIR__ . '/_subscribe.php'; ?>

  <?php $renderPostNav('', 'Post navigation'); ?>
</div>
