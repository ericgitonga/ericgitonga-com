<?php
/**
 * @var string $statusHeading
 * @var string $statusMessage
 * @var bool $statusOk
 */
?>
<style>
  .sub-status-page {
    max-width: 580px;
    margin: 0 auto;
    padding: clamp(3rem, 7vw, 5rem) 1.5rem 4rem;
    width: 100%;
  }
  .sub-status-kicker {
    font-family: var(--mono);
    font-size: .72rem;
    letter-spacing: .12em;
    text-transform: uppercase;
    color: <?= $statusOk ? 'var(--accent)' : '#a8432f' ?>;
    margin: 0 0 .6rem;
  }
  .sub-status-page h1 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: clamp(2rem, 5vw, 2.75rem);
    line-height: 1.15;
    margin: 0 0 1rem;
  }
  .sub-status-page p.msg {
    font-family: var(--serif);
    font-size: 1.08rem;
    line-height: 1.6;
    color: var(--ink-muted);
    margin: 0 0 2rem;
  }
  .sub-status-back {
    display: inline-block;
    font-family: var(--mono);
    font-size: .78rem;
    letter-spacing: .04em;
    color: var(--accent);
    border-bottom: 1px solid var(--accent-dim);
    padding-bottom: .15rem;
  }
  .sub-status-back:hover { border-color: var(--accent); }
</style>

<div class="sub-status-page">
  <p class="sub-status-kicker">TECH &amp; ART WITH ERIC</p>
  <h1><?= htmlspecialchars($statusHeading, ENT_QUOTES, 'UTF-8') ?></h1>
  <p class="msg"><?= htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8') ?></p>
  <a class="sub-status-back" href="/blog">← Back to Blog</a>
</div>
