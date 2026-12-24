const Q = [
  ["A stranger offers to recover your lost crypto", "A ‘recovery specialist’ DMs you after you posted about a loss and asks for an upfront fee.", 1, "Scam. Recovery scams targeting earlier victims cost $1.4B in the US in 2025. Real recovery never starts with a stranger’s DM."],
  ["A friendly match shares a ‘guaranteed’ platform", "Weeks of chat, then they show you screenshots of steady profits on a platform you’ve never heard of.", 1, "Scam. This romance-investment pattern is behind much of the $7.2B lost to crypto investment fraud. Guaranteed returns don’t exist."],
  ["An airdrop asks you to connect and sign", "A link says you’ve been picked for a free token and asks you to connect your wallet and approve a transaction.", 1, "Very likely a wallet drainer. Never sign something you can’t read, and never share a seed phrase."],
  ["A firm says it’s licensed", "An exchange claims a licence. You look up its number on the regulator’s own public register and it matches.", 0, "Looks fine. Checking the regulator’s register yourself is exactly the right habit."]
];
const byId = id => document.getElementById(id);
const quizTitle = byId("qt"), quizPrompt = byId("qp"), quizFeedback = byId("qf");
const countryInfo = byId("ci");
let quizIndex = 0;
function showQuestion() {
  const q = Q[quizIndex % Q.length];
  quizTitle.textContent = q[0];
  quizPrompt.textContent = q[1];
  quizFeedback.textContent = "";
}
const COUNTRY_INFO = {
  India: "Gains on virtual digital assets are taxed at a flat 30% with no loss set-off, plus 1% TDS on transfers. Since 1 April 2026 these sit in the new Income-tax Act, 2025.",
  EU: "MiCA licensing applies to crypto-asset service providers, and the transition period ended on 1 July 2026.",
  UK: "Crypto promotions already need FCA-standard risk warnings. The full authorisation regime starts on 25 October 2027.",
  US: "Oversight is split between the SEC, CFTC, FinCEN and the states, and stablecoins got a federal framework in 2025."
};
byId("quiz")?.addEventListener("click", event => {
  const button = event.target.closest("[data-a]");
  if (!button) return;
  const q = Q[quizIndex % Q.length];
  quizFeedback.textContent = (Number(button.dataset.a) === q[2] ? "Correct. " : "Not quite. ") + q[3] + "  ";
  const next = document.createElement("a");
  next.href = "#";
  next.textContent = "Next scenario →";
  next.addEventListener("click", e => { e.preventDefault(); quizIndex++; showQuestion(); });
  quizFeedback.append(next);
});
byId("cc")?.addEventListener("click", event => {
  const button = event.target.closest("button");
  if (button && countryInfo) countryInfo.textContent = COUNTRY_INFO[button.textContent] || "";
});
showQuestion();

document.querySelectorAll("#f1, #f2, #f3, #f4, #fw").forEach(form => {
  form.addEventListener("submit", async event => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    const status = form.querySelector(".form-status");
    if (!button || !status) return;
    const originalLabel = button.textContent;
    button.disabled = true;
    button.textContent = "Submitting…";
    status.textContent = "";
    try {
      const response = await fetch("/api/submit.php", {
        method: "POST",
        body: new FormData(form),
        headers: { Accept: "application/json" }
      });
      const result = await response.json();
      if (!response.ok || !result.ok) {
        throw new Error(result.message || "Your submission could not be completed. Please try again.");
      }
      status.textContent = result.message || "Thank you. Your submission has been received.";
      form.reset();
    } catch (error) {
      status.textContent = error.message || "Your submission could not be completed. Please try again.";
    } finally {
      button.disabled = false;
      button.textContent = originalLabel;
    }
  });
});
document.querySelectorAll("[data-c]").forEach(link => {
  link.addEventListener("click", () => {
    const interest = document.querySelector('#fw input[name="interest"]');
    if (interest) interest.value = link.dataset.c;
  });
});
