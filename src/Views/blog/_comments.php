<?php
declare(strict_types=1);

/**
 * @var array $post
 * @var array $commentTree
 * @var int $commentCount
 */
$commentTree = $commentTree ?? [];
$commentCount = $commentCount ?? 0;
$cmtProof = \EricGitonga\Security\AntiSpamGate::generateProofToken();
$cmtUid = bin2hex(random_bytes(3));
$mailtoSubject = rawurlencode('Re: ' . (string)$post['title']);

$renderCommentBranch = static function (array $nodes, int $depth = 0) use (&$renderCommentBranch): void {
    foreach ($nodes as $node) {
        $indentDepth = min($depth, 4);
        $isReply = $depth > 0;
        $cid = (int)$node['id'];
        $name = (string)$node['author_name'];
        $isAuthor = !empty($node['is_author']);
        $parentName = isset($node['parent_author_name']) ? (string)$node['parent_author_name'] : '';
        $dateFmt = date('d M Y, H:i', (int)$node['created_at']);
        $bodySafe = nl2br(htmlspecialchars((string)$node['body_text'], ENT_QUOTES, 'UTF-8'));
        ?>
        <li class="comment-item<?= $isReply ? ' is-reply' : '' ?>" id="comment-<?= $cid ?>" data-depth="<?= $indentDepth ?>">
          <article class="comment-card">
            <header class="comment-meta">
              <span class="comment-author"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span>
              <?php if ($isAuthor): ?>
                <span class="comment-author-badge">Author</span>
              <?php endif; ?>
              <?php if ($parentName !== ''): ?>
                <span class="comment-reply-to">replying to <?= htmlspecialchars($parentName, ENT_QUOTES, 'UTF-8') ?></span>
              <?php endif; ?>
              <time class="comment-date" datetime="<?= date('c', (int)$node['created_at']) ?>"><?= $dateFmt ?></time>
            </header>
            <div class="comment-body"><?= $bodySafe ?></div>
            <div class="comment-actions">
              <button type="button" class="comment-reply-btn" data-reply-id="<?= $cid ?>" data-reply-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>">Reply</button>
            </div>
          </article>
          <?php if (!empty($node['children'])): ?>
            <ul class="comment-children">
              <?php $renderCommentBranch($node['children'], $depth + 1); ?>
            </ul>
          <?php endif; ?>
        </li>
        <?php
    }
};
?>
<style>
  .blog-comments {
    margin-top: 3rem;
    padding-top: 2rem;
    border-top: 1px solid var(--line);
  }
  .comments-header {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: .5rem 1rem;
    margin-bottom: 1.5rem;
  }
  .comments-header h2 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: 1.45rem;
    margin: 0;
    color: var(--ink);
  }
  .comments-private-link {
    font-family: var(--mono);
    font-size: .72rem;
    letter-spacing: .04em;
    color: var(--accent);
    border-bottom: 1px solid var(--accent-dim);
    padding-bottom: .1rem;
  }
  .comments-private-link:hover,
  .comments-private-link:focus-visible { border-color: var(--accent); }
  .comment-list,
  .comment-children {
    list-style: none;
    margin: 0;
    padding: 0;
  }
  .comment-children {
    margin-left: 1.35rem;
    padding-left: .95rem;
    border-left: 1px solid var(--line);
  }
  .comment-item[data-depth="4"] > .comment-children {
    margin-left: 0;
    padding-left: .65rem;
  }
  .comment-card {
    padding: .95rem 0;
    border-bottom: 1px solid var(--line);
  }
  .comment-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: .35rem .65rem;
    margin-bottom: .4rem;
  }
  .comment-author {
    font-family: var(--label);
    font-weight: 600;
    font-size: .96rem;
    color: var(--ink);
  }
  .comment-author-badge {
    font-family: var(--mono);
    font-size: .62rem;
    letter-spacing: .09em;
    text-transform: uppercase;
    padding: .1rem .4rem;
    background: var(--accent);
    color: var(--ground);
  }
  .comment-reply-to {
    font-family: var(--serif);
    font-style: italic;
    font-size: .84rem;
    color: var(--ink-muted);
  }
  .comment-date {
    font-family: var(--mono);
    font-size: .68rem;
    letter-spacing: .06em;
    color: var(--ink-muted);
  }
  .comment-body {
    font-family: var(--serif);
    font-size: 1rem;
    line-height: 1.55;
    color: var(--ink);
    word-break: break-word;
  }
  .comment-actions {
    margin-top: .4rem;
  }
  .comment-reply-btn {
    background: none;
    border: none;
    padding: 0;
    font-family: var(--mono);
    font-size: .68rem;
    letter-spacing: .08em;
    text-transform: uppercase;
    color: var(--accent);
    border-bottom: 1px solid var(--accent-dim);
    cursor: pointer;
  }
  .comment-reply-btn:hover,
  .comment-reply-btn:focus-visible { border-color: var(--accent); }
  .comments-empty {
    font-family: var(--serif);
    font-style: italic;
    font-size: .98rem;
    color: var(--ink-muted);
    margin: 0 0 1.5rem;
  }
  .comment-form-box {
    margin-top: 2rem;
    padding: 1.35rem;
    border: 1px solid var(--line);
    background: var(--ground-raised);
  }
  .comment-form-box h3 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: 1.2rem;
    margin: 0 0 .35rem;
    color: var(--ink);
  }
  .comment-form-note {
    font-family: var(--serif);
    font-size: .9rem;
    color: var(--ink-muted);
    margin: 0 0 1rem;
    line-height: 1.45;
  }
  .comment-reply-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    padding: .5rem .75rem;
    margin-bottom: .9rem;
    border-left: 3px solid var(--accent);
    background: var(--ground);
    font-family: var(--mono);
    font-size: .74rem;
    color: var(--ink);
  }
  .comment-reply-banner[hidden] { display: none; }
  .comment-reply-cancel {
    background: none;
    border: none;
    color: var(--accent);
    font-family: var(--mono);
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .06em;
    cursor: pointer;
    border-bottom: 1px solid var(--accent-dim);
    padding: 0;
  }
  .comment-form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: .75rem;
    margin-bottom: .75rem;
  }
  .comment-field label {
    display: block;
    font-family: var(--mono);
    font-size: .68rem;
    letter-spacing: .08em;
    text-transform: uppercase;
    color: var(--ink-muted);
    margin-bottom: .3rem;
  }
  .comment-field input,
  .comment-field textarea {
    width: 100%;
    padding: .6rem .7rem;
    border: 1px solid var(--line);
    background: var(--ground);
    color: var(--ink);
    font-family: var(--label);
    font-size: .96rem;
  }
  .comment-field textarea {
    font-family: var(--serif);
    min-height: 110px;
    resize: vertical;
  }
  .comment-hp {
    position: absolute;
    left: -9999px;
    width: 1px;
    height: 1px;
    overflow: hidden;
  }
  .comment-consent {
    display: flex;
    align-items: flex-start;
    gap: .5rem;
    margin: .75rem 0 1rem;
    font-size: .78rem;
    color: var(--ink-muted);
    line-height: 1.4;
  }
  .comment-consent input[type="checkbox"] {
    margin-top: .18rem;
    width: auto;
  }
  .comment-consent a { color: var(--accent); border-bottom: 1px solid var(--accent-dim); }
  .comment-submit-btn {
    padding: .62rem 1.25rem;
    border: none;
    background: var(--accent);
    color: var(--ground);
    font-family: var(--mono);
    font-size: .74rem;
    letter-spacing: .08em;
    text-transform: uppercase;
    cursor: pointer;
    transition: background .15s ease;
  }
  .comment-submit-btn:hover,
  .comment-submit-btn:focus-visible { background: var(--ink); }
  .comment-submit-btn:disabled { opacity: .6; cursor: wait; }
  .comment-status {
    font-family: var(--mono);
    font-size: .76rem;
    margin: .75rem 0 0;
    min-height: 1em;
    color: var(--ink-muted);
  }
  .comment-status.ok { color: var(--accent); }
  .comment-status.err { color: #a8432f; }
  @media (max-width: 600px) {
    .comment-form-row { grid-template-columns: 1fr; }
    .comment-children { margin-left: .65rem; padding-left: .65rem; }
    .comment-item[data-depth="2"] > .comment-children,
    .comment-item[data-depth="3"] > .comment-children,
    .comment-item[data-depth="4"] > .comment-children {
      margin-left: 0;
      padding-left: .55rem;
    }
  }
</style>

<section class="blog-comments" id="blog-comments" aria-label="Comments">
  <div class="comments-header">
    <h2>Comments<?= $commentCount > 0 ? ' (' . $commentCount . ')' : '' ?></h2>
    <a class="comments-private-link" href="mailto:gitonga@gmail.com?subject=<?= $mailtoSubject ?>">Or reply privately by email</a>
  </div>

  <?php if (!empty($commentTree)): ?>
    <ul class="comment-list">
      <?php $renderCommentBranch($commentTree, 0); ?>
    </ul>
  <?php else: ?>
    <p class="comments-empty">No comments yet. Start the conversation below.</p>
  <?php endif; ?>

  <div class="comment-form-box" id="comment-form-box-<?= $cmtUid ?>">
    <h3>Leave a comment</h3>
    <p class="comment-form-note">Your email is kept private and never shown on the page. Your first comment waits for approval; after that, future comments from the same email post straight away.</p>

    <div class="comment-reply-banner" id="comment-reply-banner-<?= $cmtUid ?>" hidden>
      <span id="comment-reply-label-<?= $cmtUid ?>"></span>
      <button type="button" class="comment-reply-cancel" id="comment-reply-cancel-<?= $cmtUid ?>">Cancel</button>
    </div>

    <form id="comment-form-<?= $cmtUid ?>" method="POST" action="/api/blog/comments">
      <div class="comment-hp" aria-hidden="true">
        <label for="cmt-website-<?= $cmtUid ?>">Website</label>
        <input id="cmt-website-<?= $cmtUid ?>" name="website" type="text" tabindex="-1" autocomplete="nope">
      </div>
      <input type="hidden" name="slug" value="<?= htmlspecialchars((string)$post['slug'], ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="parent_id" id="cmt-parent-<?= $cmtUid ?>" value="">
      <input type="hidden" name="ts" value="<?= (int)$cmtProof['timestamp'] ?>">
      <input type="hidden" name="salt" value="<?= htmlspecialchars((string)$cmtProof['salt'], ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="sig" value="<?= htmlspecialchars((string)$cmtProof['signature'], ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="_proof" value="">

      <div class="comment-form-row">
        <div class="comment-field">
          <label for="cmt-name-<?= $cmtUid ?>">Name</label>
          <input id="cmt-name-<?= $cmtUid ?>" name="name" type="text" required minlength="2" maxlength="80" placeholder="Your name" autocomplete="name">
        </div>
        <div class="comment-field">
          <label for="cmt-email-<?= $cmtUid ?>">Email (never published)</label>
          <input id="cmt-email-<?= $cmtUid ?>" name="email" type="email" required maxlength="191" placeholder="you@example.com" autocomplete="email">
        </div>
      </div>

      <div class="comment-field">
        <label for="cmt-body-<?= $cmtUid ?>">Comment</label>
        <textarea id="cmt-body-<?= $cmtUid ?>" name="message" required minlength="3" maxlength="3000" placeholder="Write your comment here... (up to one web address allowed, shown without clickable links)"></textarea>
      </div>

      <div class="comment-consent">
        <input type="checkbox" id="cmt-consent-<?= $cmtUid ?>" name="dpa_consent" value="yes" required>
        <label for="cmt-consent-<?= $cmtUid ?>">
          I agree to share my name, email, and comment under the Kenya Data Protection Act, 2019. My name and comment appear publicly once approved; my email stays private for moderation and trusted-commenter recognition. Delivered via our hosting and email service providers, never sold. Write to <a href="mailto:gitonga@gmail.com">gitonga@gmail.com</a> to request removal.
        </label>
      </div>

      <button type="submit" class="comment-submit-btn">Post Comment</button>
      <p class="comment-status" id="cmt-status-<?= $cmtUid ?>" role="status" aria-live="polite"></p>
    </form>
  </div>
</section>

<script>
(() => {
  const section = document.getElementById('blog-comments');
  const form = document.getElementById('comment-form-<?= $cmtUid ?>');
  const status = document.getElementById('cmt-status-<?= $cmtUid ?>');
  const parentInput = document.getElementById('cmt-parent-<?= $cmtUid ?>');
  const banner = document.getElementById('comment-reply-banner-<?= $cmtUid ?>');
  const replyLabel = document.getElementById('comment-reply-label-<?= $cmtUid ?>');
  const cancelBtn = document.getElementById('comment-reply-cancel-<?= $cmtUid ?>');
  const bodyInput = document.getElementById('cmt-body-<?= $cmtUid ?>');
  if (!section || !form || !status || !parentInput || !banner || !replyLabel || !cancelBtn) return;

  section.querySelectorAll('.comment-reply-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-reply-id') || '';
      const name = btn.getAttribute('data-reply-name') || 'comment';
      parentInput.value = id;
      replyLabel.textContent = `Replying to ${name}`;
      banner.hidden = false;
      form.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (bodyInput) bodyInput.focus();
    });
  });

  cancelBtn.addEventListener('click', () => {
    parentInput.value = '';
    banner.hidden = true;
    replyLabel.textContent = '';
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    status.textContent = 'Posting comment...';
    status.className = 'comment-status';

    try {
      const resp = await fetch('/api/blog/comments', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'Accept': 'application/json' },
      });
      const data = await resp.json();
      if (resp.ok && data.success) {
        status.textContent = data.message || 'Comment received.';
        status.className = 'comment-status ok';
        if (data.auto_approved && data.comment_id) {
          window.location.hash = 'comment-' + data.comment_id;
          window.location.reload();
        } else {
          form.reset();
          parentInput.value = '';
          banner.hidden = true;
        }
      } else {
        status.textContent = data.error || 'Could not post comment. Please try again.';
        status.className = 'comment-status err';
      }
    } catch (err) {
      status.textContent = 'Network error. Please try again.';
      status.className = 'comment-status err';
    } finally {
      if (btn) btn.disabled = false;
    }
  });
})();
</script>
