FROM dunglas/frankenphp:1.14-php8.6-trixie AS base

RUN install-php-extensions exif gd intl mbstring pcntl zip

# The packages of the libraries PHP and FrankenPHP load, which the final image installs without the compilers of this one.
RUN ldd /usr/local/bin/php /usr/local/bin/frankenphp $(find /usr/local/lib -name '*.so*' -type f) \
    | awk '$2 == "=>" && $3 ~ "^/" { print $3 }' | xargs realpath | sort -u | grep -v '^/usr/local/' \
    | xargs dpkg-query -S | cut -d : -f 1 | sort -u > /tmp/packages


FROM base AS vendor

RUN install-php-extensions @composer

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader

COPY . .
RUN mkdir -p bootstrap/cache storage/app/public storage/framework/cache storage/framework/views storage/logs \
    && composer dump-autoload --no-dev


FROM node:26-trixie-slim AS build

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci

# The stylesheets are built from the views of the vendor packages too.
COPY --from=vendor /app ./

# Plugins and themes live in volumes, so the entrypoint copies the bundled ones there from `/opt/index`.
RUN npm run build \
    && npm --prefix themes/howdy run build \
    && rm -r node_modules \
    && mkdir /opt/index \
    && mv plugins themes /opt/index \
    && mkdir -p plugins themes public/plugins public/themes \
    && ln -s /app/storage/app/public public/storage \
    && ln -s /app/storage/app/.env .env


FROM debian:trixie-slim

WORKDIR /app

ENV DB_DATABASE=/app/storage/app/database.sqlite \
    LOG_CHANNEL=stderr \
    XDG_CONFIG_HOME=/data \
    XDG_DATA_HOME=/data

COPY --from=base /tmp/packages /tmp/packages
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl media-types $(cat /tmp/packages) \
    && rm -rf /var/lib/apt/lists/*

COPY --from=base /usr/local/bin/php /usr/local/bin/frankenphp /usr/local/bin/
COPY --from=base /usr/local/lib/lib* /usr/local/lib/
COPY --from=base /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=base /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d
COPY --from=base /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY docker/php.ini /usr/local/etc/php/conf.d/index.ini
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/index-entrypoint
COPY --from=build /opt/index /opt/index
COPY --from=build /app /app

# The code belongs to root, and the site only writes to what it has to.
RUN ldconfig \
    && mkdir /data \
    && chown -R www-data:www-data /data bootstrap/cache storage plugins themes public/plugins public/themes

USER www-data

ENTRYPOINT ["index-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
