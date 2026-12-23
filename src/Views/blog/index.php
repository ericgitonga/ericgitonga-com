<?php
/** @var array $posts */
$featured = $posts[0] ?? null;
$subsequent = array_slice($posts, 1);
?>
<style>
  .blog-page {
    max-width: 1040px;
    margin: 0 auto;
    padding: clamp(2rem, 5vw, 3.5rem) 1.5rem 4rem;
    width: 100%;
  }
  .blog-header {
    text-align: center;
    max-width: 640px;
    margin: 0 auto 2.75rem;
  }
  h1 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: clamp(2.2rem, 6vw, 3rem);
    line-height: 1.1;
    margin: 0 0 .5rem;
  }
  .intro {
    font-family: var(--serif);
    font-size: 1.05rem;
    color: var(--ink-muted);
    max-width: 36em;
    margin: 0 auto 1rem;
    line-height: 1.5;
  }
  .rss-link {
    display: inline-block;
    font-family: var(--mono);
    font-size: .7rem;
    letter-spacing: .12em;
    text-transform: uppercase;
    color: var(--accent);
    border-bottom: 1px solid var(--accent-dim);
    padding-bottom: .15rem;
  }
  .rss-link:hover, .rss-link:focus-visible { border-color: var(--accent); }
  .post-date {
    display: block;
    font-family: var(--mono);
    font-size: .7rem;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: var(--ink-muted);
    margin-bottom: .35rem;
  }
  .post-featured {
    max-width: 720px;
    margin: 0 auto 3rem;
    padding-bottom: 2.5rem;
    border-bottom: 1px solid var(--line);
    text-align: center;
  }
  .post-featured-img-wrap {
    display: block;
    overflow: hidden;
    margin: 0 0 1.25rem;
    border: 1px solid var(--line);
    background: var(--ground-raised);
  }
  .post-featured-img {
    width: 100%;
    aspect-ratio: 3 / 2;
    object-fit: cover;
    display: block;
    transition: transform .35s ease;
  }
  .post-featured:hover .post-featured-img { transform: scale(1.015); }
  .post-featured-title {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: clamp(1.75rem, 3.5vw, 2.3rem);
    line-height: 1.15;
    margin: 0 0 .55rem;
    text-wrap: balance;
  }
  .post-featured-title a { transition: color .15s ease; }
  .post-featured:hover .post-featured-title a,
  .post-featured-title a:focus-visible { color: var(--accent); }
  .post-featured .post-excerpt {
    font-family: var(--serif);
    font-size: 1.05rem;
    color: var(--ink-muted);
    margin: 0 auto;
    max-width: 38em;
    line-height: 1.5;
  }
  .post-grid {
    list-style: none;
    margin: 0 auto;
    padding: 0;
    max-width: 980px;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1.75rem 2.25rem;
  }
  .post-card {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 124px;
    gap: 1rem;
    align-items: start;
    padding-bottom: 1.5rem;
    border-bottom: 1px solid var(--line);
  }
  .post-card.no-thumb {
    grid-template-columns: 1fr;
  }
  .post-card-text { min-width: 0; }
  .post-title {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: 1.25rem;
    line-height: 1.25;
    margin: 0 0 .35rem;
  }
  .post-title a { transition: color .15s ease; }
  .post-card:hover .post-title a,
  .post-title a:focus-visible { color: var(--accent); }
  .post-card .post-excerpt {
    font-family: var(--serif);
    font-size: .92rem;
    color: var(--ink-muted);
    margin: 0;
    line-height: 1.45;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .post-thumb-link {
    display: block;
    overflow: hidden;
    border: 1px solid var(--line);
    background: var(--ground-raised);
  }
  .post-thumb {
    width: 124px;
    aspect-ratio: 3 / 2;
    object-fit: cover;
    display: block;
    transition: transform .3s ease;
  }
  .post-card:hover .post-thumb { transform: scale(1.03); }
  .blog-subscribe-wrap {
    max-width: 680px;
    margin: 3rem auto 0;
  }
  @media (max-width: 760px) {
    .post-grid {
      grid-template-columns: 1fr;
      gap: 1.5rem;
    }
    .post-card {
      grid-template-columns: minmax(0, 1fr) 104px;
      gap: .85rem;
    }
    .post-thumb { width: 104px; }
  }
  @media (prefers-reduced-motion: reduce) {
    .post-featured-img, .post-thumb { transition: none; }
    .post-featured:hover .post-featured-img,
    .post-card:hover .post-thumb { transform: none; }
  }
</style>

<div class="blog-page">
  <header class="blog-header">
    <h1>Tech &amp; Art with Eric</h1>
    <p class="intro">Tech and art — software, photography, drawing, watercolour, and dudus, in whatever combination a given post needs.</p>
    <a class="rss-link" href="/feed.xml">RSS Feed</a>
  </header>

  <?php if ($featured !== null): ?>
    <article class="post-featured">
      <?php if (!empty($featured['image'])): ?>
        <a class="post-featured-img-wrap" href="/blog/<?= htmlspecialchars($featured['slug'], ENT_QUOTES, 'UTF-8') ?>">
          <img class="post-featured-img" src="<?= htmlspecialchars($featured['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($featured['image_alt'], ENT_QUOTES, 'UTF-8') ?>" fetchpriority="high">
        </a>
      <?php endif; ?>
      <span class="post-date"><?= date('d M Y', strtotime($featured['date'])) ?></span>
      <h2 class="post-featured-title"><a href="/blog/<?= htmlspecialchars($featured['slug'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($featured['title'], ENT_QUOTES, 'UTF-8') ?></a></h2>
      <p class="post-excerpt"><?= htmlspecialchars($featured['excerpt'], ENT_QUOTES, 'UTF-8') ?></p>
    </article>
  <?php endif; ?>

  <?php if (!empty($subsequent)): ?>
    <ul class="post-grid">
      <?php foreach ($subsequent as $p): ?>
        <?php $hasThumb = !empty($p['image']); ?>
        <li class="post-card<?= $hasThumb ? '' : ' no-thumb' ?>">
          <div class="post-card-text">
            <span class="post-date"><?= date('d M Y', strtotime($p['date'])) ?></span>
            <h2 class="post-title"><a href="/blog/<?= htmlspecialchars($p['slug'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8') ?></a></h2>
            <p class="post-excerpt"><?= htmlspecialchars($p['excerpt'], ENT_QUOTES, 'UTF-8') ?></p>
          </div>
          <?php if ($hasThumb): ?>
            <a class="post-thumb-link" href="/blog/<?= htmlspecialchars($p['slug'], ENT_QUOTES, 'UTF-8') ?>" tabindex="-1" aria-hidden="true">
              <img class="post-thumb" src="<?= htmlspecialchars($p['image'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
            </a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <div class="blog-subscribe-wrap">
    <?php require __DIR__ . '/_subscribe.php'; ?>
  </div>
</div>
