FROM php:8.3-fpm-alpine

RUN apk add --no-cache tini \
 && docker-php-ext-install opcache

WORKDIR /var/www/html

# The application source is mounted read-only at runtime.
# Private submissions, settings and encryption keys are mounted separately.
RUN mkdir -p /var/lib/lexchain-private \
 && chown www-data:www-data /var/lib/lexchain-private \
 && chmod 0700 /var/lib/lexchain-private

ENV LEXCHAIN_PRIVATE=/var/lib/lexchain-private

EXPOSE 9000
CMD ["php-fpm", "-F"]
