#!/usr/bin/env bash
# Focused release checks for the original LexChain consultation website and form collection.
set -euo pipefail
cd "$(dirname "$0")/.."
PHP=${PHP:-php}
version=$("$PHP" -r 'echo PHP_VERSION_ID;')
[ "$version" -ge 80200 ]
"$PHP" -r 'exit(extension_loaded("openssl") ? 0 : 1);'
command -v curl >/dev/null
"$PHP" tests/consultation-forms.php

for f in .htaccess .gitignore index.html 404.html robots.txt sitemap.xml site.webmanifest favicon.ico \
  privacy/index.html terms/index.html assets/site.js assets/og-image.png api/submit.php app/leads.php \
  app/PHPMailer/PHPMailer.php deploy/Dockerfile deploy/nginx.conf docker-compose.yml deploy/docker-compose.staging.yml; do
  [ -s "$f" ] || { echo "Missing required file: $f"; exit 1; }
done
grep -Fq "LEXCHAIN_PRIVATE: /var/lib/lexchain-private" docker-compose.yml
grep -Fq "/opt/lexchain/staging-private:/var/lib/lexchain-private" deploy/docker-compose.staging.yml
grep -Fq '"127.0.0.1:18089:8080"' deploy/docker-compose.staging.yml
if grep -Fq "/opt/lexchain/private" deploy/docker-compose.staging.yml; then
  echo "Staging Compose must not mount production private storage"
  exit 1
fi
grep -Fq "public_submissions_enabled" app/leads.php
grep -Fq "fastcgi_pass lexchain-php:9000" deploy/nginx.conf
[ "$(tr -d '\r\n' < app/PHPMailer/VERSION)" = "7.5.0" ]
[ -s app/PHPMailer/LICENSE ]
grep -Fq "Digital asset law, cited, versioned and always current." index.html
grep -Fq 'src="/assets/site.js" defer' index.html
grep -Fq "9a.bhattacharya@gmail.com" app/leads.php
grep -Fq "info@aunetwork.org" app/leads.php
grep -Fq "smtp.hostinger.com" app/leads.php
grep -Fq 'name="comments"' index.html
grep -Fq 'name="partnership"' index.html
grep -Fq 'id="f4"' index.html
grep -Fq 'id="fw"' index.html
[ -s admin/submissions.php ]
grep -Fq "admin_user" admin/submissions.php
grep -Fq "admin_password" admin/submissions.php
grep -Fq "location = /admin/submissions.php" deploy/nginx.conf
found=$(find . -path ./.git -prune -o \( -name config.php -o -name '*.key' -o -name '*.log' -o -name '.env*' -o -name lexchain-private \) -print)
[ -z "$found" ] || { echo "Private material in repository: $found"; exit 1; }
found=$(grep -nE '<script>|\son[a-z]+="' index.html 404.html privacy/index.html terms/index.html || true)
[ -z "$found" ] || { echo "Inline script or event handler found: $found"; exit 1; }
for f in index.html 404.html privacy/index.html terms/index.html; do grep -q '^<style>$' "$f"; done
for id in f1 f2 f3 f4 fw; do
  grep -Fq "<form id=\"$id\" method=\"post\" action=\"/api/submit.php\">" index.html || { echo "$id is not wired to POST"; exit 1; }
done

tmp=$(mktemp -d)
export LEXCHAIN_PRIVATE="$tmp/private"
start_server() {
  "$PHP" -S 127.0.0.1:8765 >>"$tmp/server.log" 2>&1 &
  server=$!
  for _ in $(seq 50); do curl -s -o /dev/null http://127.0.0.1:8765/ && return 0; sleep 0.1; done
  return 1
}
stop_server() { kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; }
trap 'stop_server; rm -rf "$tmp"' EXIT
post() {
  local label=$1 expected=$2 actual
  shift 2
  actual=$(curl -s -o "$tmp/response.json" -w '%{http_code}' -H 'Accept: application/json' "$@" http://127.0.0.1:8765/api/submit.php)
  [ "$actual" = "$expected" ] || { echo "$label: expected $expected, got $actual"; cat "$tmp/response.json"; exit 1; }
  echo "PASS $label ($actual)"
}
unset LEXCHAIN_PUBLIC_SUBMISSIONS_ENABLED
start_server
post "missing private config fails closed" 503 --data-urlencode 'form=waitlist' --data-urlencode 'interest=DeFi Risk' --data-urlencode 'email=a@example.com'
[ ! -e "$tmp/private/data" ] && [ ! -e "$tmp/private/secret.key" ]
stop_server
mkdir -p "$tmp/private"
cat >"$tmp/private/config.php" <<'PHP'
<?php
return ['public_submissions_enabled' => false];
PHP
start_server
post "private config collection-off switch" 503 --data-urlencode 'form=waitlist' --data-urlencode 'interest=DeFi Risk' --data-urlencode 'email=a@example.com'
[ ! -e "$tmp/private/data" ] && [ ! -e "$tmp/private/secret.key" ]
stop_server
rm -rf "$tmp/private"
export LEXCHAIN_PUBLIC_SUBMISSIONS_ENABLED=0
start_server
post "environment collection-off override" 503 --data-urlencode 'form=waitlist' --data-urlencode 'interest=DeFi Risk' --data-urlencode 'email=a@example.com'
[ ! -e "$tmp/private/data" ] && [ ! -e "$tmp/private/secret.key" ]
post "GET rejected" 405 -X GET
post "unknown form rejected" 400 --data-urlencode 'form=unknown'
post "cross-site request rejected" 403 -H 'Sec-Fetch-Site: cross-site' --data-urlencode 'form=waitlist'
stop_server
export LEXCHAIN_PUBLIC_SUBMISSIONS_ENABLED=1
mkdir -p "$tmp/private"
cat >"$tmp/private/config.php" <<'PHP'
<?php
return ['public_submissions_enabled' => true, 'notify_to' => [], 'smtp_host' => 'smtp.hostinger.com', 'smtp_user' => '', 'smtp_pass' => ''];
PHP
start_server
post "early-access waitlist" 200 --data-urlencode 'form=waitlist' --data-urlencode 'interest=DeFi Risk' --data-urlencode 'email=a@example.com'
post "institutional letter of intent" 200 --data-urlencode 'form=loi' --data-urlencode 'name=Test Person' --data-urlencode 'organisation=Example Org' --data-urlencode 'email=b@example.com' --data-urlencode 'jurisdictions=India' --data-urlencode 'use=Research or other'
post "founding contributor application" 200 --data-urlencode 'form=contributor' --data-urlencode 'name=Test Person' --data-urlencode 'email=c@example.com' --data-urlencode 'credential=ICAI' --data-urlencode 'jurisdictions=India'
post "public consultation survey with comments and proposal" 200 --data-urlencode 'form=survey' --data-urlencode 'role=Other' --data-urlencode 'interests[]=Free community and datasets' --data-urlencode 'monthly=$29' --data-urlencode 'course_price=$149' --data-urlencode 'jurisdictions=India' --data-urlencode 'email=d@example.com' --data-urlencode 'comments=Useful suggestion' --data-urlencode 'partnership=Potential collaboration'
post "general contact and suggestion" 200 --data-urlencode 'form=contact' --data-urlencode 'name=Test Person' --data-urlencode 'email=e@example.com' --data-urlencode 'category=Suggestion' --data-urlencode 'message=Please add a jurisdiction'
post "invalid email rejected" 422 --data-urlencode 'form=waitlist' --data-urlencode 'interest=DeFi Risk' --data-urlencode 'email=not-an-email'
post "bot trap ignored" 200 --data-urlencode 'form=waitlist' --data-urlencode 'interest=DeFi Risk' --data-urlencode 'email=bot@example.com' --data-urlencode 'website=filled'
rows=$("$PHP" app/manage.php export | tail -n +2 | wc -l | tr -d ' ')
[ "$rows" = 5 ] || { echo "Expected five saved submissions, found $rows"; exit 1; }
queued=$("$PHP" -r 'require "app/leads.php"; echo (new Leads())->waiting();')
[ "$queued" = 10 ] || { echo "Expected ten recipient-specific notifications for five submissions, found $queued"; exit 1; }
if grep -q 'example.com' "$tmp/private/data/leads.log"; then echo "Submission data is not encrypted"; exit 1; fi
echo "PASS five submissions recorded as encrypted data; ten recipient-specific notifications queued; bot submission ignored"
echo "All LexChain checks passed."
