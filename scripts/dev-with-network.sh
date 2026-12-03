#!/usr/bin/env bash
# Run the Liberty network and the adserver locally, connected to each other, with demo data.
#
#   ./scripts/dev-with-network.sh          # fresh demo databases every run
#   ./scripts/dev-with-network.sh --keep   # keep the data from the last run
#
# Needs PHP 8.3+, Composer, Node (for the admin assets) and SQLite, with the adnetwork repository
# checked out next to this one (../adnetwork) or ADNETWORK_DIR pointing at it. Ctrl-C stops both servers.
set -euo pipefail

SRV_DIR="$(cd "$(dirname "$0")/.." && pwd)"
NET_DIR="${ADNETWORK_DIR:-$SRV_DIR/../adnetwork}"
NET_PORT="${NET_PORT:-8001}"
SRV_PORT="${SRV_PORT:-8002}"
NET_URL="http://127.0.0.1:$NET_PORT"
SRV_URL="http://127.0.0.1:$SRV_PORT"

KEEP=false
for arg in "$@"; do
  case "$arg" in
    --keep) KEEP=true ;;
    -h | --help) sed -n '2,8p' "$0"; exit 0 ;;
    *) echo "Unknown argument: $arg (usage: $0 [--keep])" >&2; exit 2 ;;
  esac
done

[[ -f "$NET_DIR/artisan" ]] || { echo "Expected an adnetwork checkout at $NET_DIR (or set ADNETWORK_DIR)" >&2; exit 1; }
NET_DIR="$(cd "$NET_DIR" && pwd)"

for port in "$NET_PORT" "$SRV_PORT"; do
  if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then
    echo "Port $port is already in use: stop that server or set NET_PORT / SRV_PORT" >&2
    exit 1
  fi
done

# Settings shared by both apps; real environment variables override each app's .env.
export APP_ENV=local APP_DEBUG=true LOG_CHANNEL=stderr LOG_LEVEL=warning
export DB_CONNECTION=sqlite FILESYSTEM_DISK=public QUEUE_CONNECTION=sync SESSION_DRIVER=file CACHE_STORE=file

prepare() { # dir
  cd "$1"
  [[ -d vendor ]] || composer install --no-interaction --quiet
  if [[ ! -f .env ]]; then cp .env.example .env; php artisan key:generate --quiet; fi
  touch database/dev.sqlite
  php artisan storage:link --quiet 2>/dev/null || true
}

pids=()
# `artisan serve` starts `php -S`, which forks workers: stop the whole tree, or the workers keep the ports.
kill_tree() { # pid
  local child
  for child in $(pgrep -P "$1" 2>/dev/null); do kill_tree "$child"; done
  kill "$1" 2>/dev/null || true
}
cleanup() {
  local pid
  for pid in ${pids[@]+"${pids[@]}"}; do kill_tree "$pid"; done
}
trap cleanup EXIT INT TERM

wait_up() { # url pid log
  for _ in $(seq 1 60); do
    kill -0 "$2" 2>/dev/null || { echo "The server for $1 exited before it was ready; see $3" >&2; exit 1; }
    curl -fsS -o /dev/null "$1/up" 2>/dev/null && return 0
    sleep 0.5
  done
  echo "Server at $1 did not start; see $3" >&2
  exit 1
}

# --- Liberty network ---------------------------------------------------------
prepare "$NET_DIR"
export DB_DATABASE="$NET_DIR/database/dev.sqlite" APP_URL="$NET_URL"
KEY_FILE="$NET_DIR/storage/app/dev-publisher-api-key"
NET_LOG="$NET_DIR/storage/logs/dev-server.log"
NET_RESEEDED=false
if $KEEP && [[ -f "$KEY_FILE" ]]; then
  php artisan migrate --force --quiet
else
  $KEEP && echo "No saved network API key, so both demo databases are reseeded"
  echo "lan_$(openssl rand -hex 20)" > "$KEY_FILE"
  DEMO_PUBLISHER_API_KEY="$(cat "$KEY_FILE")" php artisan migrate:fresh --seed --force --quiet
  NET_RESEEDED=true
fi
PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=127.0.0.1 --port="$NET_PORT" --no-reload >"$NET_LOG" 2>&1 &
pids+=($!)
wait_up "$NET_URL" "$!" "$NET_LOG"

# --- Adserver ----------------------------------------------------------------
prepare "$SRV_DIR"
[[ -f public/build/manifest.json ]] || { npm ci --no-audit --no-fund --silent && npm run build --silent; }
export DB_DATABASE="$SRV_DIR/database/dev.sqlite" APP_URL="$SRV_URL" ADNETWORK_URL="$NET_URL"
SRV_LOG="$SRV_DIR/storage/logs/dev-server.log"
# A reseeded network issued a new API key, so the adserver must be reseeded to store it.
if $KEEP && ! $NET_RESEEDED; then
  php artisan migrate --force --quiet
else
  DEMO_ADNETWORK_URL="$NET_URL" DEMO_ADNETWORK_API_KEY="$(cat "$KEY_FILE")" php artisan migrate:fresh --seed --force --quiet
fi
PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=127.0.0.1 --port="$SRV_PORT" --no-reload >"$SRV_LOG" 2>&1 &
pids+=($!)
wait_up "$SRV_URL" "$!" "$SRV_LOG"

ZONE="$(sqlite3 "$SRV_DIR/database/dev.sqlite" "select public_key from rewarded_zones order by id limit 1" 2>/dev/null || true)"
cat <<EOF

  Liberty network   $NET_URL   admin@example.com · advertiser@example.com · publisher@example.com
  Adserver          $SRV_URL/login   admin@example.com
  Password for every demo account: password

  Rewarded zone key: ${ZONE:-see Rewarded Zones}
  Server logs: storage/logs/dev-server.log in each app
EOF
SDK_DIR="$SRV_DIR/../liberty-ads-sdk"
if [[ -f "$SDK_DIR/examples/web/index.html" ]]; then
  cat <<EOF
  SDK web demo: serve $(cd "$SDK_DIR" && pwd) with any static server, then open
                examples/web/index.html?server=$SRV_URL&unit=${ZONE:-rz_…}
EOF
fi
printf '\n  Ctrl-C stops both servers.\n'
wait
