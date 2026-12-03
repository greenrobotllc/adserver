#!/usr/bin/env bash
# Run the Liberty network and the adserver locally, connected to each other, with demo data.
#
#   ./scripts/dev-with-network.sh          # fresh demo databases every run
#   ./scripts/dev-with-network.sh --keep   # keep the data from the last run
#
# Needs PHP 8.3+, Composer, Node (for the admin assets) and SQLite, with the adnetwork repository
# checked out next to this one (../adnetwork). Ctrl-C stops both servers.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
NET_PORT="${NET_PORT:-8001}"
SRV_PORT="${SRV_PORT:-8002}"
NET_URL="http://127.0.0.1:$NET_PORT"
SRV_URL="http://127.0.0.1:$SRV_PORT"
KEEP=false
[[ "${1:-}" == "--keep" ]] && KEEP=true

for app in adnetwork adserver; do
  [[ -d "$ROOT/$app" ]] || { echo "Expected a checkout of $app at $ROOT/$app"; exit 1; }
done

# Settings shared by both apps; real environment variables override each app's .env.
export APP_ENV=local APP_DEBUG=true LOG_CHANNEL=stderr LOG_LEVEL=warning
export DB_CONNECTION=sqlite FILESYSTEM_DISK=public QUEUE_CONNECTION=sync SESSION_DRIVER=file CACHE_STORE=file

prepare() { # app
  cd "$ROOT/$1"
  [[ -d vendor ]] || composer install --no-interaction --quiet
  if [[ ! -f .env ]]; then cp .env.example .env; php artisan key:generate --quiet; fi
  touch database/dev.sqlite
  php artisan storage:link --quiet 2>/dev/null || true
}

pids=()
cleanup() { kill "${pids[@]}" 2>/dev/null || true; }
trap cleanup EXIT INT TERM

wait_up() { # url
  for _ in $(seq 1 60); do curl -fsS -o /dev/null "$1/up" 2>/dev/null && return 0; sleep 0.5; done
  echo "Server at $1 did not start"; exit 1
}

# --- Liberty network ---------------------------------------------------------
prepare adnetwork
export DB_DATABASE="$ROOT/adnetwork/database/dev.sqlite" APP_URL="$NET_URL"
KEY_FILE="$ROOT/adnetwork/storage/app/dev-publisher-api-key"
if $KEEP && [[ -f "$KEY_FILE" ]]; then
  php artisan migrate --force --quiet
else
  echo "lan_$(openssl rand -hex 20)" > "$KEY_FILE"
  DEMO_PUBLISHER_API_KEY="$(cat "$KEY_FILE")" php artisan migrate:fresh --seed --force --quiet
fi
PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=127.0.0.1 --port="$NET_PORT" --no-reload >/dev/null 2>&1 &
pids+=($!)
wait_up "$NET_URL"

# --- Adserver ----------------------------------------------------------------
prepare adserver
[[ -f public/build/manifest.json ]] || { npm ci --no-audit --no-fund --silent && npm run build --silent; }
export DB_DATABASE="$ROOT/adserver/database/dev.sqlite" APP_URL="$SRV_URL" ADNETWORK_URL="$NET_URL"
if $KEEP; then
  php artisan migrate --force --quiet
else
  DEMO_ADNETWORK_URL="$NET_URL" DEMO_ADNETWORK_API_KEY="$(cat "$KEY_FILE")" php artisan migrate:fresh --seed --force --quiet
fi
PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=127.0.0.1 --port="$SRV_PORT" --no-reload >/dev/null 2>&1 &
pids+=($!)
wait_up "$SRV_URL"

ZONE="$(sqlite3 "$ROOT/adserver/database/dev.sqlite" "select public_key from rewarded_zones order by id limit 1" 2>/dev/null || true)"
cat <<EOF

  Liberty network   $NET_URL   admin@example.com · advertiser@example.com · publisher@example.com
  Adserver          $SRV_URL/login   admin@example.com
  Password for every demo account: password

  Rewarded zone key: ${ZONE:-see Rewarded Zones}
  Try it:  open ../liberty-ads-sdk/examples/web/index.html through any static server with
           ?server=$SRV_URL&unit=${ZONE:-rz_…}

  Ctrl-C stops both servers.
EOF
wait
