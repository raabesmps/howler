#!/usr/bin/env bash
# Restore drill (#50): proves the backup is a backup. Everything runs in throwaway containers on a private Docker network and
# never touches the development database or production.
#
#   1. a "source" Postgres gets the migrations and N fake howlers (and some metrics);
#   2. it is dumped with the same command deploy/backup.sh uses (pg_dump | gzip);
#   3. the dump is restored into an empty "target" Postgres with the command from docs/guides/DEPLOYMENT.md (gunzip | psql),
#      and that step is timed;
#   4. read-only smoke on the target: same row counts as the source, the migrations all "Ran", `howler:stats` and a token
#      lookup by hash work.
#
# Run it where Docker runs (inside WSL on Windows), from anywhere:  scripts/restore-drill.sh [howlers=5000]
# The test data is fake. The same drill with a real production dump is a step for the owner (DEPLOYMENT.md, section 8).
set -euo pipefail
cd "$(dirname "$0")/.."

ROWS="${1:-5000}"
NET="howler-drill-$$"
PG_IMAGE="postgres:17-alpine"   # keep equal to docker-compose.yml and deploy/docker-compose.prod.yml
PHP_IMAGE="howler-php"          # built by `docker compose build backend`
KEY="base64:$(head -c 32 /dev/urandom | base64)"
now() { date +%s.%N; }
secs() { awk -v a="$1" -v b="$2" 'BEGIN { printf "%.1f", b - a }'; }

cleanup() { docker rm -f "drill-src-$$" "drill-dst-$$" >/dev/null 2>&1 || true; docker network rm "$NET" >/dev/null 2>&1 || true; rm -f "${DUMP:-}"; }
trap cleanup EXIT

docker image inspect "$PHP_IMAGE" >/dev/null 2>&1 || docker compose build backend
docker network create "$NET" >/dev/null
for side in src dst; do
  docker run -d --name "drill-$side-$$" --network "$NET" --tmpfs /var/lib/postgresql/data \
    -e POSTGRES_DB=howler -e POSTGRES_USER=howler -e POSTGRES_PASSWORD=drill "$PG_IMAGE" >/dev/null
done
for side in src dst; do
  until docker exec "drill-$side-$$" pg_isready -U howler -d howler >/dev/null 2>&1; do sleep 1; done
done

artisan() { # artisan <side> <args...>
  local side="$1"; shift
  docker run --rm --network "$NET" -v "$PWD/backend:/app" -w /app \
    -e APP_ENV=local -e APP_KEY="$KEY" -e DB_CONNECTION=pgsql -e DB_HOST="drill-$side-$$" -e DB_PORT=5432 \
    -e DB_DATABASE=howler -e DB_USERNAME=howler -e DB_PASSWORD=drill -e DB_URL= -e CACHE_STORE=array \
    -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync "$PHP_IMAGE" php artisan "$@"
}
psql_in() { docker exec -i "drill-$1-$$" psql -U howler -d howler -v ON_ERROR_STOP=1 -At; }
counts() { # a stable fingerprint of the data: rows per table
  psql_in "$1" <<'SQL'
select 'howlers=' || count(*) from howlers
union all select 'howler_reports=' || count(*) from howler_reports
union all select 'daily_metrics=' || count(*) from daily_metrics
union all select 'idempotency_keys=' || count(*) from idempotency_keys
union all select 'migrations=' || count(*) from migrations
order by 1;
SQL
}

echo "== 1. source database: migrations + ${ROWS} fake howlers"
artisan src migrate --force --no-interaction >/dev/null
artisan src tinker --execute="
\App\Models\Howler::factory()->count(${ROWS}-200)->create();
\App\Models\Howler::factory()->count(100)->burned()->create();
\App\Models\Howler::factory()->count(100)->expired()->create();
foreach (range(0, 29) as \$d) { foreach (['created','opened','expired','voice_attempts'] as \$m) { \Illuminate\Support\Facades\DB::table('daily_metrics')->insert(['day' => now()->subDays(\$d)->toDateString(), 'metric' => \$m, 'value' => random_int(1, 90)]); } }
" >/dev/null
SRC="$(counts src)"; echo "$SRC" | sed 's/^/   source  /'

echo "== 2. dump (the command from deploy/backup.sh)"
DUMP="$(mktemp)"
t0="$(now)"
docker exec "drill-src-$$" pg_dump -U howler howler | gzip > "$DUMP"
echo "   $(du -h "$DUMP" | cut -f1) in $(secs "$t0" "$(now)") s"

echo "== 3. restore into an empty database (the command from DEPLOYMENT.md, section 8)"
t0="$(now)"
gunzip -c "$DUMP" | docker exec -i "drill-dst-$$" psql -U howler howler -v ON_ERROR_STOP=1 -q >/dev/null
T_RESTORE="$(secs "$t0" "$(now)")"; echo "   restored in ${T_RESTORE} s"

echo "== 4. smoke on the restored database (read-only)"
DST="$(counts dst)"; echo "$DST" | sed 's/^/   target  /'
[ "$SRC" = "$DST" ] || { echo "FAIL: the row counts differ" >&2; exit 1; }
echo "   row counts equal"
STATUS="$(artisan dst migrate:status --no-interaction)"
if echo "$STATUS" | grep -qi pending; then echo "FAIL: pending migrations after restore" >&2; echo "$STATUS" >&2; exit 1; fi
echo "   migrations: $(echo "$STATUS" | grep -c Ran) ran, 0 pending"
artisan dst howler:stats --days=30 --no-interaction | sed -n 1,4p | sed 's/^/   /'
LOOKUP="$(echo "select count(*) from howlers where token_hash = (select token_hash from howlers limit 1);" | psql_in dst)"
[ "$LOOKUP" = "1" ] || { echo "FAIL: lookup by token hash returned $LOOKUP" >&2; exit 1; }
echo "   lookup by token hash: ok"
echo "== OK: ${ROWS} howlers dumped and restored in ${T_RESTORE} s"
