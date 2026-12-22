<?php
declare(strict_types=1);

$subProof = \EricGitonga\Security\AntiSpamGate::generateProofToken();
$subUid = bin2hex(random_bytes(3));
?>
<style>
  .blog-subscribe {
    margin-top: 3rem;
    padding: 1.5rem;
    border: 1px solid var(--line);
    background: var(--ground-raised);
  }
  .blog-subscribe h2 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: 1.35rem;
    margin: 0 0 .35rem;
    color: var(--ink);
  }
  .blog-subscribe .sub-copy {
    font-family: var(--serif);
    font-size: .96rem;
    color: var(--ink-muted);
    margin: 0 0 1rem;
    line-height: 1.45;
  }
  .blog-sub-row {
    display: flex;
    gap: .6rem;
    flex-wrap: wrap;
  }
  .blog-sub-row input[type="email"] {
    flex: 1 1 220px;
    padding: .6rem .75rem;
    border: 1px solid var(--line);
    background: var(--ground);
    color: var(--ink);
    font-family: var(--label);
    font-size: .98rem;
  }
  .blog-sub-row button {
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
  .blog-sub-row button:hover,
  .blog-sub-row button:focus-visible { background: var(--ink); }
  .blog-sub-row button:disabled { opacity: .6; cursor: wait; }
  .blog-sub-hp {
    position: absolute;
    left: -9999px;
    width: 1px;
    height: 1px;
    overflow: hidden;
  }
  .blog-sub-consent {
    display: flex;
    align-items: flex-start;
    gap: .5rem;
    margin-top: .75rem;
    font-size: .78rem;
    color: var(--ink-muted);
    line-height: 1.4;
  }
  .blog-sub-consent input[type="checkbox"] {
    margin-top: .18rem;
    width: auto;
  }
  .blog-sub-consent a { color: var(--accent); border-bottom: 1px solid var(--accent-dim); }
  .blog-sub-status {
    font-family: var(--mono);
    font-size: .78rem;
    margin: .7rem 0 0;
    min-height: 1em;
    color: var(--ink-muted);
  }
  .blog-sub-status.ok { color: var(--accent); }
  .blog-sub-status.err { color: #a8432f; }
</style>

<section class="blog-subscribe" aria-label="Email updates">
  <h2>Get new posts by email</h2>
  <p class="sub-copy">An occasional email when something new goes up. No spam, double opt-in, and one-click unsubscribe anytime — or follow via <a href="/feed.xml" style="color: var(--accent); border-bottom: 1px solid var(--accent-dim);">RSS</a>.</p>

  <form id="blog-sub-form-<?= $subUid ?>" class="blog-sub-form" method="POST" action="/api/blog/subscribe">
    <div class="blog-sub-hp" aria-hidden="true">
      <label for="sub-website-<?= $subUid ?>">Website</label>
      <input id="sub-website-<?= $subUid ?>" name="website" type="text" tabindex="-1" autocomplete="nope">
    </div>
    <input type="hidden" name="ts" value="<?= (int)$subProof['timestamp'] ?>">
    <input type="hidden" name="salt" value="<?= htmlspecialchars((string)$subProof['salt'], ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="sig" value="<?= htmlspecialchars((string)$subProof['signature'], ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="_proof" value="">

    <div class="blog-sub-row">
      <label for="sub-email-<?= $subUid ?>" class="blog-sub-hp">Email address</label>
      <input id="sub-email-<?= $subUid ?>" name="email" type="email" required maxlength="191" placeholder="you@example.com" autocomplete="email">
      <button type="submit">Subscribe</button>
    </div>

    <div class="blog-sub-consent">
      <input type="checkbox" id="sub-consent-<?= $subUid ?>" name="dpa_consent" value="yes" required>
      <label for="sub-consent-<?= $subUid ?>">
        I agree to receive blog update emails under the Kenya Data Protection Act, 2019. Emails are delivered via our hosting and email service providers (such as Resend), never sold or used for unrelated marketing, and you can unsubscribe with one click or write to <a href="mailto:gitonga@gmail.com">gitonga@gmail.com</a>.
      </label>
    </div>

    <p class="blog-sub-status" id="sub-status-<?= $subUid ?>" role="status" aria-live="polite"></p>
  </form>
</section>

<script>
(() => {
  const form = document.getElementById('blog-sub-form-<?= $subUid ?>');
  const status = document.getElementById('sub-status-<?= $subUid ?>');
  if (!form || !status) return;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    status.textContent = 'Sending confirmation link...';
    status.className = 'blog-sub-status';

    try {
      const resp = await fetch('/api/blog/subscribe', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'Accept': 'application/json' },
      });
      const data = await resp.json();
      if (resp.ok && data.success) {
        status.textContent = data.message || 'Check your inbox for a confirmation link.';
        status.className = 'blog-sub-status ok';
        form.reset();
      } else {
        status.textContent = data.error || 'Could not process subscription. Please try again.';
        status.className = 'blog-sub-status err';
      }
    } catch (err) {
      status.textContent = 'Network error. Please try again.';
      status.className = 'blog-sub-status err';
    } finally {
      if (btn) btn.disabled = false;
    }
  });
})();
</script>
