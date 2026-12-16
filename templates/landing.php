<section class="hero">
  <p class="eyebrow">ECE Teaching Tools</p>
  <h1>RedLine</h1>
  <p>Redline review for engineering design drawings. Teams submit PDF drawings, the instructor and TAs mark them up, and students answer every item.</p>
  <p class="psu-only"><strong>For Portland State University use only.</strong> Accounts need a confirmed @pdx.edu email address.</p>
</section>

<section class="card accent-left account">
  <div>
    <h2>Sign in to RedLine</h2>
    <p>Students see their team's project folders and reviews. Instructors and TAs see the review queue.</p>
  </div>
  <div class="actions">
    <a class="btn" href="<?= h(url('login')) ?>">Sign in</a>
    <a class="btn ghost" href="<?= h(url('signup')) ?>">Create an account</a>
  </div>
</section>

<section class="pen-legend card" aria-labelledby="pens-h">
  <h2 id="pens-h">The three redline pens</h2>
  <ul class="legend-list">
    <li><span class="swatch pen-red" aria-hidden="true"></span><strong>Red: Add.</strong> Additions, new dimensions, or items to be inserted.</li>
    <li><span class="swatch pen-yellow" aria-hidden="true"></span><strong>Yellow: Delete.</strong> Deletions, items to be removed, or areas to be cleared.</li>
    <li><span class="swatch pen-blue" aria-hidden="true"></span><strong>Blue: Comment.</strong> General comments, questions, or instructions for the drafter that shouldn't be printed on the final drawing.</li>
  </ul>
</section>
