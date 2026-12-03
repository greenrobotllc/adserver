#!/bin/sh
# Container entrypoint: "app" (web, default), "worker" (queue) or "scheduler".
set -e
cd /app

# APP_KEY encrypts stored credentials and sessions, so it must never change between
# deploys. Prefer setting it in Coolify; otherwise one is generated once and kept on
# the persistent storage volume.
if [ -z "$APP_KEY" ]; then
  keyfile=storage/app/.app_key
  if [ ! -s "$keyfile" ]; then
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$keyfile"
    chmod 600 "$keyfile"
    echo "Generated APP_KEY in $keyfile (back it up, or copy it into the APP_KEY variable)." >&2
  fi
  APP_KEY="$(cat "$keyfile")"
  export APP_KEY
fi

mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

case "${1:-app}" in
  app)
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
      php artisan migrate --force --no-interaction
    fi
    php artisan storage:link >/dev/null 2>&1 || true
    php artisan optimize
    exec frankenphp php-server --listen :8080 --root public/
    ;;
  worker)
    php artisan optimize
    exec php artisan queue:work --sleep=1 --tries=3 --max-time=3600
    ;;
  scheduler)
    php artisan optimize
    exec php artisan schedule:work
    ;;
  *)
    exec "$@"
    ;;
esac
