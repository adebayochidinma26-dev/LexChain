# LexChain — Release 1.0 Public Preview

This repository contains the static public-preview website for the proposed LexChain initiative. Its immediate purpose is to explain the concept, invite public discussion and validate audience needs before any full platform is built.

**This is not the operational LexChain platform.** No live regulatory database, public API, professional community, courses, credentials, paid service, wallet, trading or custody service is provided.

## Repository layout

- `index.html` — public-preview homepage and browser-based demonstrations.
- `privacy/` and `terms/` — provisional notices pending confirmation of the legal operator and actual processing arrangements.
- `assets/` — local visual assets and JavaScript.
- `api/submit.php` and `app/` — retained form-processing implementation; public submission is disabled by default.
- `tests/` — local and CI checks.
- `docs/` — public-preview release gates.

## Public submission safety gate

The form endpoint returns HTTP 503 and stores nothing unless private server configuration explicitly enables `public_submissions_enabled`. **Do not enable this setting yet.** Before activation, confirm and approve the responsible legal entity, privacy contact, purposes and lawful bases, hosting/email providers, international-transfer arrangements, retention and deletion procedures, security contact and final privacy notice. Configure a monitored notification recipient and test the complete workflow.

No credentials, private keys, mailbox passwords, production configuration, encryption keys or visitor records belong in this repository.

## Development workflow

1. Work on `release/1.0-foundation`.
2. Run `bash tests/check.sh` with PHP 8.2+ and `curl`.
3. Resolve CI findings and review current desktop and mobile browsers.
4. Keep `main` unchanged until a separately approved merge.
5. Do not connect this branch to automatic production deployment.

## Deployment is not authorised

No one-click Hostinger, DNS, email or production deployment procedure is provided. The target host, document root, PHP configuration, reverse-proxy/CDN behaviour, domain records, mail provider and existing services must be inspected and confirmed first. Do not import DNS records from this repository.

## PHP prerequisites

The form processor requires PHP 8.2 or newer with `openssl`; the test suite also requires `curl`. UTF-8 validation uses PCRE and does not require `mbstring`. The endpoint must remain disabled until the public data-governance gate is satisfied.

## Tests

Run `bash tests/check.sh`. The test suite uses temporary data only and does not contact a real mailbox or production service.

## Scope boundary

Release 1.0 is a public-preview and market-validation edition. It should remain honest about product readiness, privacy-conscious and isolated from unrelated applications and services. Production deployment, public data collection and merge to `main` require separate approval.