#!/usr/bin/env bash
# Checks the repository and runs the real forms against a temporary PHP server.
# Needs PHP 8.2+ and curl. Set PHP=/path/to/php to use a particular version.
set -uo pipefail
cd "$(dirname "$0")/.."
PHP=${PHP:-php}
fails=0
ok()  { echo "ok    $1"; }
bad() { echo "FAIL  $1"; fails=$((fails + 1)); }
version=$("$PHP" -r 'echo PHP_VERSION_ID;')
[ "$version" -ge 80200 ] && ok "PHP 8.2+ runtime" || bad "PHP 8.2+ is required"
"$PHP" -r 'exit(extension_loaded("openssl") ? 0 : 1);' && ok "OpenSSL extension present" || bad "OpenSSL extension is required"
command -v curl >/dev/null 2>&1 && ok "curl available" || bad "curl is required"

# Everything arrived, including the files whose names start with a dot
missing=
for f in .htaccess .gitignore index.html 404.html robots.txt sitemap.xml site.webmanifest favicon.ico \
  privacy/index.html terms/index.html assets/site.js assets/og-image.png api/submit.php app/leads.php \
  app/PHPMailer/PHPMailer.php deploy/Dockerfile deploy/nginx.conf docker-compose.yml; do
  [ -s "$f" ] || missing="$missing $f"
done
[ -z "$missing" ] && ok "all files present" || bad "missing:$missing"

grep -Fq "LEXCHAIN_PRIVATE: /var/lib/lexchain-private" docker-compose.yml \
  && ok "private data mounted separately from public source" || bad "private data mount missing"
grep -Fq "public_submissions_enabled" app/leads.php \
  && ok "submission activation remains configuration-gated" || bad "submission gate missing"
grep -Fq "fastcgi_pass lexchain-php:9000" deploy/nginx.conf \
  && ok "Nginx routes only the intended PHP-FPM upstream" || bad "PHP-FPM upstream missing"
php_service=$(sed -n '/^  lexchain-php:/,/^  lexchain-web:/p' docker-compose.yml)\nweb_service=$(sed -n '/^  lexchain-web:/,/^networks:/p' docker-compose.yml)\nprintf "%s\\n" "$php_service" | grep -Fq "SETUID" && printf "%s\\n" "$php_service" | grep -Fq "SETGID" \\
  && ! printf "%s\\n" "$web_service" | grep -Fq "cap_add:" \\
  && ok "PHP-FPM has only identity capabilities; Nginx has none" || bad "container capability configuration incomplete"

# Keep the reviewed vendored mailer release and licence explicit.
[ "$(tr -d '\r\n' < app/PHPMailer/VERSION)" = "7.5.0" ] && ok "PHPMailer pinned to reviewed 7.5.0 source" || bad "unexpected PHPMailer version"
[ -s app/PHPMailer/LICENSE ] && ok "PHPMailer licence retained" || bad "PHPMailer licence is missing"

# No assumed operator email or premature service claims remain in public copy.
if grep -RniE "contact@lexchain\.org|always.current|verified counsel ID|90.day freshness|commercial SLA tiers" index.html privacy terms README.md; then bad "unverified public claim or contact remains"; else ok "no unverified contact or service claims"; fi

# Nothing private was committed
found=$(find . -path ./.git -prune -o \( -name config.php -o -name '*.key' -o -name '*.log' -o -name '.env*' -o -name lexchain-private \) -print)
[ -z "$found" ] && ok "no settings, keys or submissions" || bad "must not be in the repository: $found"

# The security policy blocks inline scripts, and pages must keep their built-in styling
found=$(grep -nE '<script>|\son[a-z]+="|cdn-cgi' index.html 404.html privacy/index.html terms/index.html)
[ -z "$found" ] && ok "no inline scripts" || bad "inline code: $found"

plain=
for f in index.html 404.html privacy/index.html terms/index.html; do grep -q '^<style>$' "$f" || plain="$plain $f"; done
[ -z "$plain" ] && ok "styling built into every page" || bad "no styling in:$plain"

# Every public form must use POST; never put respondent data in a URL.
for id in f1 f2 f3; do
  grep -Fq "<form id=\"$id\" method=\"post\" action=\"/api/submit.php\">" index.html \
    && ok "$id uses POST" || bad "$id must submit with POST"
done

# No unverified security contact or DNS/mail configuration is published.
[ ! -e .well-known/security.txt ] && [ ! -e dns/lexchain.org.zone ] && [ ! -d mta-sts ] && ok "unverified contact and DNS templates excluded" || bad "remove unverified contact or DNS templates"

broken=
while IFS= read -r f; do "$PHP" -l "$f" >/dev/null 2>&1 || broken="$broken $f"; done < <(find . -name '*.php' -not -path './.git/*')
[ -z "$broken" ] && ok "PHP is valid" || bad "PHP errors in:$broken"

# Forms, with a throwaway private folder and email switched off
tmp=$(mktemp -d)
export LEXCHAIN_PRIVATE="$tmp/private"
"$PHP" -S 127.0.0.1:8765 >"$tmp/server.log" 2>&1 &
server=$!
trap 'kill $server 2>/dev/null; rm -rf "$tmp"' EXIT
for _ in $(seq 50); do curl -s -o /dev/null http://127.0.0.1:8765/ && break; sleep 0.1; done
post() { # name, expected status, form data...
  local name=$1 want=$2 got; shift 2
  got=$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' "$@" http://127.0.0.1:8765/api/submit.php)
  [ "$got" = "$want" ] && ok "$name ($got)" || bad "$name: expected $want, got $got"
}
post "submissions disabled by default" 503 -d 'form=waitlist&interest=DeFi Risk&email=a@example.com&consent=yes'
# Reject unsupported methods, unknown forms and cross-site fetches before processing.
got=$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8765/api/submit.php)
[ "$got" = 405 ] && ok "GET rejected (405)" || bad "GET should be rejected (405), got $got"
post "unknown form rejected" 400 -d 'form=unknown'
post "cross-site fetch metadata rejected" 403 -H 'Sec-Fetch-Site: cross-site' -d 'form=waitlist&interest=DeFi Risk&email=a@example.com&consent=yes'
[ ! -s "$tmp/private/data/leads.log" ] && ok "disabled endpoint stores no submission" || bad "disabled endpoint stored data"
cat >"$tmp/private/config.php" <<'PHP'
<?php
return ['public_submissions_enabled' => true, 'notify_to' => []];
PHP
post "waitlist"            200 -d 'form=waitlist&interest=DeFi Risk&email=a@example.com&consent=yes'
post "letter of intent"    200 -d 'form=loi&name=A&organisation=B&email=b@example.com&use=Research or other&consent=yes'
post "contributor"         200 -d 'form=contributor&name=A&email=c@example.com&credential=ICAI&jurisdictions=India&consent=yes'
post "public consultation survey" 200 -d 'form=survey&role=Other&challenges[]=Finding reliable primary regulatory sources&interests[]=Cited jurisdiction research&priority=Primary sources'
post "no consent"          422 -d 'form=waitlist&interest=DeFi Risk&email=a@example.com'
post "bad email"           422 -d 'form=waitlist&interest=DeFi Risk&email=nope&consent=yes'
post "from another site"   403 -H 'Origin: https://evil.example' -d 'form=waitlist&interest=DeFi Risk&email=a@example.com&consent=yes'
post "bot trap"            200 -d 'form=waitlist&interest=DeFi Risk&email=bot@example.com&consent=yes&website=x'
rows=$("$PHP" app/manage.php export | tail -n +2 | wc -l | tr -d ' ')
[ "$rows" = 4 ] && ok "4 submissions saved, bot ignored" || bad "expected 4 saved submissions, found $rows"
grep -q example.com "$tmp/private/data/leads.log" && bad "submissions are not encrypted" || ok "submissions are encrypted"

[ "$fails" = 0 ] && echo "All checks passed" || { echo "$fails check(s) failed"; exit 1; }
