<?php
/**
 * @var string $modHeading
 * @var string $modMessage
 * @var bool $modOk
 * @var bool $modShowConfirm
 * @var string $modToken
 * @var string $modActionLabel
 * @var ?array $modComment
 */
$modShowConfirm = $modShowConfirm ?? false;
$modToken = $modToken ?? '';
$modActionLabel = $modActionLabel ?? 'Confirm';
$modComment = $modComment ?? null;
?>
<style>
  .mod-page {
    max-width: 620px;
    margin: 0 auto;
    padding: clamp(2.5rem, 6vw, 4.5rem) 1.5rem 4rem;
    width: 100%;
  }
  .mod-kicker {
    font-family: var(--mono);
    font-size: .72rem;
    letter-spacing: .12em;
    text-transform: uppercase;
    color: <?= $modOk ? 'var(--accent)' : '#a8432f' ?>;
    margin: 0 0 .6rem;
  }
  .mod-page h1 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: clamp(1.9rem, 4.5vw, 2.5rem);
    line-height: 1.15;
    margin: 0 0 1rem;
  }
  .mod-msg {
    font-family: var(--serif);
    font-size: 1.05rem;
    line-height: 1.55;
    color: var(--ink-muted);
    margin: 0 0 1.5rem;
  }
  .mod-preview {
    background: var(--ground-raised);
    border: 1px solid var(--line);
    border-left: 3px solid var(--accent-dim);
    padding: 1rem 1.25rem;
    margin: 0 0 1.5rem;
  }
  .mod-preview-meta {
    font-family: var(--mono);
    font-size: .72rem;
    color: var(--ink-muted);
    margin: 0 0 .6rem;
  }
  .mod-preview-body {
    font-family: var(--serif);
    font-size: 1rem;
    line-height: 1.55;
    color: var(--ink);
  }
  .mod-confirm-btn {
    padding: .68rem 1.35rem;
    border: none;
    background: var(--accent);
    color: var(--ground);
    font-family: var(--mono);
    font-size: .76rem;
    letter-spacing: .08em;
    text-transform: uppercase;
    cursor: pointer;
    margin-right: 1rem;
  }
  .mod-confirm-btn:hover,
  .mod-confirm-btn:focus-visible { background: var(--ink); }
  .mod-back {
    display: inline-block;
    font-family: var(--mono);
    font-size: .76rem;
    letter-spacing: .04em;
    color: var(--accent);
    border-bottom: 1px solid var(--accent-dim);
    padding-bottom: .12rem;
  }
</style>

<div class="mod-page">
  <p class="mod-kicker">TECH &amp; ART WITH ERIC / COMMENTS</p>
  <h1><?= htmlspecialchars($modHeading, ENT_QUOTES, 'UTF-8') ?></h1>
  <p class="mod-msg"><?= htmlspecialchars($modMessage, ENT_QUOTES, 'UTF-8') ?></p>

  <?php if (is_array($modComment)): ?>
    <div class="mod-preview">
      <p class="mod-preview-meta">
        #<?= (int)$modComment['id'] ?> &middot; <?= htmlspecialchars((string)$modComment['author_name'], ENT_QUOTES, 'UTF-8') ?>
        (<?= htmlspecialchars((string)$modComment['author_email'], ENT_QUOTES, 'UTF-8') ?>)
        &middot; post: <?= htmlspecialchars((string)$modComment['slug'], ENT_QUOTES, 'UTF-8') ?>
        &middot; status: <?= htmlspecialchars((string)$modComment['status'], ENT_QUOTES, 'UTF-8') ?>
      </p>
      <div class="mod-preview-body"><?= nl2br(htmlspecialchars((string)$modComment['body_text'], ENT_QUOTES, 'UTF-8')) ?></div>
    </div>
  <?php endif; ?>

  <?php if ($modShowConfirm): ?>
    <form method="POST" action="/blog/comment-action" style="margin-bottom:1.5rem;">
      <input type="hidden" name="token" value="<?= htmlspecialchars($modToken, ENT_QUOTES, 'UTF-8') ?>">
      <button type="submit" class="mod-confirm-btn"><?= htmlspecialchars($modActionLabel, ENT_QUOTES, 'UTF-8') ?></button>
    </form>
  <?php endif; ?>

  <a class="mod-back" href="/blog">← Back to Blog</a>
</div>
