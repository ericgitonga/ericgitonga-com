<style>
  .plate-page {
    max-width: 960px;
    margin: 0 auto;
    padding: clamp(2rem, 5vw, 3.5rem) 1.5rem 4rem;
    width: 100%;
  }
  .plate-no {
    display: block;
    font-family: var(--mono);
    font-size: .68rem;
    letter-spacing: .15em;
    color: var(--ink-muted);
    margin-bottom: .4rem;
  }
  h1 {
    font-family: var(--serif);
    font-style: italic;
    font-weight: 500;
    font-size: clamp(2.4rem, 6vw, 3.2rem);
    line-height: 1.05;
    margin: 0 0 .7rem;
  }
  .intro {
    font-family: var(--serif);
    font-size: 1.05rem;
    color: var(--ink-muted);
    max-width: 36em;
    margin: 0 0 2rem;
    line-height: 1.5;
  }
  .entries {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: .75rem;
  }
  .entry {
    border: 1px solid var(--line);
    background: var(--ground-raised);
    transition: border-color .15s ease;
  }
  .entry:hover { border-color: var(--accent); }
  .entry a {
    display: block;
    padding: 1.2rem 1.4rem;
  }
  .entry-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
  }
  .entry-name {
    font-family: var(--mono);
    font-weight: 500;
    font-size: 1rem;
    color: var(--ink);
  }
  .entry-name .slash { color: var(--accent); }
  .entry-arrow {
    font-family: var(--mono);
    color: var(--ink-muted);
    transition: transform .15s ease, color .15s ease;
  }
  .entry:hover .entry-arrow {
    transform: translate(2px, -2px);
    color: var(--accent);
  }
  .entry-desc {
    margin: .4rem 0 0;
    font-family: var(--serif);
    font-size: .95rem;
    color: var(--ink-muted);
    line-height: 1.45;
  }
</style>

<div class="plate-page">
  <span class="plate-no">PLATE V</span>
  <h1>Diffs</h1>
  <p class="intro">Software and systems — Eric Gitonga's technical practice. Selected tools, platforms, and products.</p>

  <ul class="entries">
    <li class="entry">
      <a href="https://ndingifoundation.org" target="_blank" rel="noopener">
        <div class="entry-top">
          <span class="entry-name">ndingi<span class="slash">/</span>foundation</span>
          <span class="entry-arrow">↗</span>
        </div>
        <p class="entry-desc">Archbishop Ndingi Mwana a'Nzeki Foundation — education scholarships, endowment fund, and community youth development in Kenya.</p>
      </a>
    </li>

    <li class="entry">
      <a href="https://www.menletstalk.co.ke" target="_blank" rel="noopener">
        <div class="entry-top">
          <span class="entry-name">men<span class="slash">/</span>lets-talk</span>
          <span class="entry-arrow">↗</span>
        </div>
        <p class="entry-desc">A safe space for men to reflect, share, and navigate life's challenges — community conversations, mental wellness, and mentorship initiatives across Kenya.</p>
      </a>
    </li>

    <li class="entry">
      <a href="https://www.busherianbiasharas.com" target="_blank" rel="noopener">
        <div class="entry-top">
          <span class="entry-name">busherian<span class="slash">/</span>biasharas</span>
          <span class="entry-arrow">↗</span>
        </div>
        <p class="entry-desc">Alliance High School & Alliance Girls High School alumni business directory, connecting verified busherian businesses worldwide.</p>
      </a>
    </li>

    <li class="entry">
      <a href="https://elections.ericgitonga.com" target="_blank" rel="noopener">
        <div class="entry-top">
          <span class="entry-name">societies<span class="slash">/</span>elections</span>
          <span class="entry-arrow">↗</span>
        </div>
        <p class="entry-desc">Multi-organization electronic voting and AGM governance platform for societies, clubs, and associations — secret ballots, quorum tracking, and live tallying.</p>
      </a>
    </li>
  </ul>
</div>
