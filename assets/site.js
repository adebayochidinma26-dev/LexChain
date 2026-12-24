// LexChain public preview. Demonstrations run locally; no tracking or form submission.
(() => {
  'use strict';
  const $ = id => document.getElementById(id);

  // Send all public forms to the encrypted server-side submissions endpoint.
  ['f1', 'f2', 'f3', 'f4'].forEach(id => {
    const form = $(id);
    if (!form) return;
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const button = form.querySelector('button[type="submit"]');
      const original = button?.textContent || 'Submit';
      const status = form.querySelector('.form-status') || document.createElement('p');
      status.className = 'form-status note';
      status.setAttribute('role', 'status');
      status.setAttribute('aria-live', 'polite');
      if (!status.parentNode) form.append(status);
      if (button) { button.disabled = true; button.textContent = 'Submitting…'; }
      try {
        const response = await fetch('/api/submit.php', { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Submission failed. Please try again.');
        status.textContent = result.message || 'Thank you. Your submission has been received.';
        form.reset();
      } catch (error) {
        status.textContent = error.message || 'We could not submit your response. Please try again.';
      } finally {
        if (button) { button.disabled = false; button.textContent = original; }
      }
    });
  });

  // Educational scam-awareness quiz. No personal information is requested or transmitted.
  const questions = [
    ['A stranger offers to recover your lost crypto', 'A “recovery specialist” contacts you after you posted about a loss and asks for an upfront fee.', 1, 'Warning sign. Unsolicited recovery offers and upfront fees are common red flags. Verify independently and be cautious of unexpected contact.'],
    ['A friendly match shares a “guaranteed” platform', 'After weeks of conversation, someone directs you to an unfamiliar platform showing steady profits.', 1, 'Warning sign. Relationship-building followed by investment pressure is a recognised fraud pattern. Guaranteed returns are a red flag.'],
    ['An airdrop asks you to connect and sign', 'A link says you have been selected for a free token and asks you to connect your wallet and approve a transaction.', 1, 'Potential wallet-drainer risk. Never sign a transaction you do not understand, and never share a seed phrase.'],
    ['A firm says it is licensed', 'An exchange claims a licence. You independently check the regulator’s official register and verify the exact legal entity and permission.', 0, 'Good practice. Check the regulator’s own register, confirm the exact entity and scope of permission, and beware of lookalike names.']
  ];
  let questionIndex = 0;
  function showQuestion() {
    const q = questions[questionIndex % questions.length];
    $('qt').textContent = q[0];
    $('qp').textContent = q[1];
    $('qf').textContent = '';
  }
  $('quiz')?.addEventListener('click', event => {
    const button = event.target.closest('[data-a]');
    if (!button) return;
    const q = questions[questionIndex % questions.length];
    const feedback = $('qf');
    feedback.textContent = (Number(button.dataset.a) === q[2] ? 'Correct. ' : 'Not quite. ') + q[3] + ' ';
    const next = document.createElement('button');
    next.type = 'button';
    next.className = 'btn o2';
    next.textContent = 'Next scenario';
    next.addEventListener('click', () => { questionIndex++; showQuestion(); });
    feedback.append(next);
  });

  // Illustrative research themes only — deliberately no assertion about current law.
  const topics = {
    India: 'Potential research topics include virtual digital asset taxation, reporting obligations and relevant financial-sector rules. This is a topic map only, not a statement of current law.',
    EU: 'Potential research topics include crypto-asset service regulation, market integrity, consumer protection and cross-border implementation. This is not legal guidance.',
    UK: 'Potential research topics include financial promotions, authorisation, consumer protection and taxation. Verify current requirements with official sources.',
    US: 'Potential research topics include federal and state regulatory responsibilities, taxation, reporting and consumer protection. No current legal position is asserted.'
  };
  $('cc')?.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (button && topics[button.textContent]) $('ci').textContent = topics[button.textContent];
  });
})();
