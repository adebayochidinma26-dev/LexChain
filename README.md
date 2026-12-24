# LexChain — pre-launch consultation website

This repository contains the LexChain public-facing pre-launch consultation website. Its purpose is to explain the proposed digital-asset regulatory information portal and professional learning community, demonstrate selected concepts, and collect views from prospective users, professionals and institutions before the full platform is built.

The original public-page content and visual structure are retained in `index.html`. The interactive page includes the scam-awareness quiz, jurisdiction selector, early-access waitlist, institutional letter of intent, founding-contributor application, one-minute survey, comments, suggestions, partnership proposals and general contact form.

## Submission handling

All public forms submit by HTTPS POST to `/api/submit.php`. The backend validates each form, encrypts saved submissions, writes records to private server-side storage, and queues one email notification per configured recipient.

Confirmed mail configuration:
- SMTP host: `smtp.hostinger.com`
- Port: `465` with SSL/TLS
- Sender account: `info@aunetwork.org`
- Notification recipients: `9a.bhattacharya@gmail.com` and `info@aunetwork.org`
- SMTP credentials remain only in the VPS private configuration at `/opt/lexchain/private/config.php`; never commit them.

The private configuration is loaded by `app/leads.php`. The default recipient list in code matches the confirmed routing, and the configured SMTP sender is used as the From identity.

## Submission review

The authenticated dashboard is `/admin/submissions.php`. Add `admin_user` and `admin_password` to the existing private `/opt/lexchain/private/config.php` file (or provide the corresponding `LEXCHAIN_ADMIN_USER` and `LEXCHAIN_ADMIN_PASSWORD` environment variables). Do not commit these credentials.

The command-line utility `app/manage.php` supports:
- `php app/manage.php check` — inspect storage and send a test message to each configured recipient.
- `php app/manage.php export` — export submissions as CSV.
- `php app/manage.php erase <email>` — erase submissions associated with an email address.
- `php app/manage.php daily` — deliver queued notifications and apply retention cleanup.

Keep the private storage directory outside the public web root. Never place mailbox passwords, encryption keys, private configuration or visitor submissions in this repository.

## Development and verification

Requirements: PHP 8.2+, OpenSSL and cURL.

Run:
```bash
bash tests/check.sh
```

The check uses temporary local storage and does not send real email. SMTP delivery is verified separately using `php app/manage.php check` on the configured VPS.

## Deployment

The feature branch is prepared for staging. Verify the deployed forms, storage, dashboard access and notification delivery on staging before merging or changing production. Production must not be modified by a staging deployment.
