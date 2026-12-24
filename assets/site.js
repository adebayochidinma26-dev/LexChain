// LexChain public preview. Demonstrations run locally; no tracking or form submission.
(() => {
  'use strict';
  const $ = id => document.getElementById(id);

  // Two-key activation: browser preview and private server configuration must both be approved.
  // Keep form fields interactive for preview, but prevent all browser submissions while closed.
  ['f1', 'f2'].forEach(id => {
    const form = $(id);
    if (!form) return;
    const enabled = form.dataset.submissionsEnabled === 'true';
    const status = form.querySelector('.form-status');

    if (!enabled) {
      form.setAttribute('aria-disabled', 'true');
      if (status) status.textContent = 'Preview mode: you can explore and complete the fields, but consultation responses are not being accepted. Nothing will be submitted or stored.';
      form.addEventListener('submit', event => {
        event.preventDefault();
        if (status) status.textContent = 'The consultation channel is not yet open. Your entries have remained in this browser and have not been submitted.';
      });
      return;
    }

    form.removeAttribute('aria-disabled');
    form.addEventListener('submit', () => {
      const submit = form.querySelector('button[type="submit"]');
      if (submit) {
        submit.disabled = true;
        submit.textContent = 'Submitting…';
      }
    });
  });

  // Original LexChain consultation flow: prepare an email; do not post or store responses.
  const survey = $('f3');
  survey?.addEventListener('submit', event => {
    event.preventDefault();
    const data = new FormData(survey);
    const body = [
      'Role: ' + data.get('r'),
      'Interested in: ' + (data.getAll('fmt').join(', ') || '(none selected)'),
      'Most I would pay monthly for the professional tier: ' + data.get('m'),
      'Most I would pay for one certification course: ' + data.get('s'),
      'Jurisdictions: ' + (data.get('j') || '(not specified)'),
      'Email (optional): ' + (data.get('e') || '(not provided)')
    ].join('\\n');
    const subject = 'LexChain pricing and format survey';
    $('mbt').value = 'To: contact@lexchain.org\\nSubject: ' + subject + '\\n\\n' + body;
    $('mb').hidden = false;
    const status = survey.querySelector('.form-status');
    if (status) status.textContent = 'Your answers are ready. Send the email that opens, or copy the answers below.';
    $('mc').onclick = async () => {
      const text = $('mbt').value;
      try {
        await navigator.clipboard.writeText(text);
        $('mc').textContent = 'Copied';
      } catch (_) {
        $('mbt').focus();
        $('mbt').select();
        document.execCommand('copy');
        $('mc').textContent = 'Copied — paste into your email';
      }
    };
    $('mx').onclick = () => { $('mb').hidden = true; };
    window.location.href = 'mailto:contact@lexchain.org?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body);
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
