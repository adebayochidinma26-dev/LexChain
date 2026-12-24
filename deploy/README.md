# LexChain Docker deployment

This deployment adds LexChain as an independent website beside AB Global Law.
It uses the existing external Docker network `proxy-net`; it does not publish
host ports and does not modify Nginx Proxy Manager or the other website.

## Services

- `lexchain-web`: read-only Nginx static site and the only public upstream.
- `lexchain-php`: PHP 8.3-FPM, reachable only on the private Compose network.
- `/opt/lexchain/private`: host-mounted private storage, outside the document root.
- Public form collection remains disabled by default.

## Host preparation

Use a separate project directory, and first verify that `proxy-net` exists:

```sh
docker network inspect proxy-net
mkdir -p /opt/lexchain/private
chown 82:82 /opt/lexchain/private
chmod 0700 /opt/lexchain/private
```

Do not reuse AB Global Law's directories, volumes, credentials or container names.

## Deploy

From `/opt/lexchain/site`, check out the approved commit from
`release/1.0-foundation`, then run:

```sh
docker compose config --quiet
docker compose build --pull
docker compose up -d
docker compose ps
docker compose logs --tail 80 lexchain-web lexchain-php
```

In Nginx Proxy Manager, create a new proxy host:

- Domain: `lexchain.org` (add `www.lexchain.org` only after deciding canonical handling)
- Forward scheme: `http`
- Forward hostname: `lexchain-web`
- Forward port: `8080`
- Network: the existing `proxy-net`

Enable a valid TLS certificate and Force SSL only after the domain resolves to
this VPS and certificate issuance succeeds. Do not enable HSTS until HTTPS has
been verified.

## Verification

```sh
docker compose exec lexchain-web nginx -t
docker compose exec lexchain-php php -v
docker compose exec lexchain-php php -r 'echo extension_loaded("openssl") ? "OpenSSL OK\n" : "OpenSSL MISSING\n";'
docker compose exec lexchain-web wget -S -O /dev/null http://127.0.0.1:8080/
docker compose exec lexchain-web wget -S -O /dev/null http://127.0.0.1/api/submit.php
```

The API check should return 405 for HEAD/GET, not a PHP source response.
Do not enable public submissions. Do not add SMTP credentials or enable
collection until the privacy and operator release gates are separately approved.
