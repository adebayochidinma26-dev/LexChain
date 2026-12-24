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
- SMTP credentials remain only in private VPS configuration; never commit them.

The private configuration is loaded by `app/leads.php`. The default recipient list in code matches the confirmed routing, and the configured SMTP sender is used as the From identity.

## Submission review

The authenticated dashboard is `/admin/submissions.php`. Set `admin_user` and `admin_password` in the private configuration (or provide `LEXCHAIN_ADMIN_USER` and `LEXCHAIN_ADMIN_PASSWORD` environment variables). Do not commit these credentials.

The command-line utility `app/manage.php` supports:
- `php app/manage.php check` — inspect storage and send a test message to each configured recipient.
- `php app/manage.php export` — export submissions as CSV.
- `php app/manage.php erase <email>` — erase submissions associated with an email address.
- `php app/manage.php daily` — deliver queued notifications and apply retention cleanup.

Keep private storage outside the public web root. Never place mailbox passwords, encryption keys, private configuration or visitor submissions in this repository.

## Development and verification

Requirements: PHP 8.2+, OpenSSL and cURL.

Run:
```bash
bash tests/check.sh
```

The check uses temporary local storage and does not send real email. SMTP delivery is verified separately using `php app/manage.php check` on the configured environment.

## Staging deployment

**Do not use the production `docker-compose.yml` for staging.** It mounts `/opt/lexchain/private`, which is the production private-data location. The staging stack in `deploy/docker-compose.staging.yml` uses a separate `/opt/lexchain/staging-private` directory and binds its web port to loopback only.

On the VPS, prepare the isolated private directory and copy only the configuration file (never the production data directory or encryption key):

```bash
install -d -o 82 -g 82 -m 0700 /opt/lexchain/staging-private
install -o 82 -g 82 -m 0600 /opt/lexchain/private/config.php /opt/lexchain/staging-private/config.php
```

Review the staging config's SMTP recipients and admin credentials without printing secrets. The staging directory must not contain copied production submission logs or `secret.key`.

From the staging checkout, validate and start only the staging stack:

```bash
docker compose -p lexchain-staging -f deploy/docker-compose.staging.yml config -q
docker compose -p lexchain-staging -f deploy/docker-compose.staging.yml up -d --build
```

The staging network is isolated. On this VPS, Docker's host-port forwarding did not become effective even though the Compose port binding is declared. Do not restart Docker or alter firewall/proxy settings to work around this. For private review, obtain the current staging container address on the VPS:

```bash
docker inspect lexchain-staging-web --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}'
```

Then, from Windows PowerShell, open an SSH tunnel using that address:

```powershell
ssh -N -L 18089:STAGING_CONTAINER_IP:8080 root@YOUR_VPS_IP
```

Keep the SSH session open and browse to `http://127.0.0.1:18089/`. The container address may change when the staging network is recreated. Do not expose staging publicly or change production proxy routes.

Verify the dashboard, forms, storage and notification delivery on staging before merging or changing production. Production must remain unchanged by staging deployment.
