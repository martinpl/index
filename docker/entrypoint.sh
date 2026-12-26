#!/bin/sh
set -e

# Only the web server prepares the site. The queue and the scheduler start once it is healthy.
if [ "$1" = 'frankenphp' ]; then
    # Replace the bundled plugins and themes with the ones of this image, leaving the others alone.
    for package in plugins/* themes/*; do
        [ ! -d "/opt/index/$package" ] || rm -r "$package"
    done
    cp -R /opt/index/. .

    # The installer writes the application key to this file, which is in the `storage` volume.
    [ -f .env ] || echo 'APP_KEY=' > .env

    php artisan migrate --force
    php artisan storage:link --quiet
fi

exec "$@"
