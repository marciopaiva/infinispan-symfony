#!/bin/sh
# Runs a fresh Symfony application in worker mode on one server
# (frankenphp or roadrunner) and checks that the app cache, the session
# and locks work across many requests served by long-lived workers, and
# that each worker connects to Infinispan once, however many times
# kernel.reset runs between its requests.
#
# Runs as root inside a container that has PHP and the infinispan
# extension, with this repository at /package and a server from
# ci/infinispan/setup.sh on the host network:
#
#   docker run --rm --network host -v "$PWD:/package" -e SERVER=roadrunner \
#     php:8.4-cli-bookworm sh /package/ci/worker/run.sh
#
# FrankenPHP must be the one in the dunglas/frankenphp image, whose PHP
# loads extensions.
set -eu

: "${SERVER:?set SERVER to frankenphp or roadrunner}"
REQUESTS=40

if command -v apk >/dev/null 2>&1; then
    apk add --no-cache curl git unzip >/dev/null
else
    apt-get update -qq
    apt-get install -y -qq --no-install-recommends curl ca-certificates git unzip >/dev/null
fi
# RoadRunner's PHP worker needs sockets, which the php images leave out.
if [ "$SERVER" = roadrunner ] && ! php -m | grep -qx sockets; then
    docker-php-ext-install sockets >/dev/null 2>&1
fi
php -m | grep -qx infinispan || { echo "the infinispan extension is not loaded" >&2; exit 1; }
curl -sSf https://getcomposer.org/installer | php -- --quiet --install-dir=/usr/local/bin --filename=composer
export COMPOSER_ALLOW_SUPERUSER=1

app=/tmp/worker-app
rm -rf "$app"
composer create-project symfony/skeleton "$app" --no-interaction --no-progress --quiet
cd "$app"
composer config extra.symfony.allow-contrib false
composer config repositories.package path /package
composer require symfony/lock marciopaiva/infinispan-symfony:@dev --no-interaction --no-progress --quiet
grep -q InfinispanBundle config/bundles.php \
    || sed -i 's/^];$/    Infinispan\\Symfony\\InfinispanBundle::class => ['"'"'all'"'"' => true],\n];/' config/bundles.php

cat > config/packages/infinispan.yaml <<'YAML'
infinispan:
    servers: '%env(INFINISPAN_SERVERS)%'
    username: '%env(INFINISPAN_USERNAME)%'
    password: '%env(INFINISPAN_PASSWORD)%'

framework:
    cache:
        app: cache.adapter.infinispan
    session:
        handler_id: infinispan.session.handler
YAML
cat >> .env.local <<'ENV'
APP_ENV=prod
APP_DEBUG=0
INFINISPAN_SERVERS=127.0.0.1:11222
INFINISPAN_USERNAME=testuser
INFINISPAN_PASSWORD=testpass
ENV
cp /package/ci/app/SmokeController.php src/Controller/SmokeController.php
cp /package/ci/worker/WorkerController.php src/Controller/WorkerController.php

case "$SERVER" in
    frankenphp)
        # symfony/runtime runs FrankenPHP's worker loop itself from 7.4.
        cat > Caddyfile <<'CADDY'
{
    auto_https off
    admin off
    frankenphp {
        worker {
            file ./public/index.php
            num 2
            env FRANKENPHP_WORKER 1
        }
    }
}
http://127.0.0.1:8124 {
    root ./public
    php_server
}
CADDY
        start() { frankenphp run --config Caddyfile; }
        ;;
    roadrunner)
        composer require runtime/roadrunner-symfony-nyholm spiral/roadrunner-cli --no-interaction --no-progress --quiet
        # The binary to match the spiral/roadrunner Composer installed:
        # get-binary looks for 3.* unless told otherwise. GITHUB_TOKEN,
        # when set, keeps its GitHub API calls out of the anonymous rate
        # limit.
        rr_version=$(composer show spiral/roadrunner | sed -n 's/^versions *: \* v\{0,1\}\([0-9]*\)\..*/\1/p')
        vendor/bin/rr get-binary --no-interaction --filter="$rr_version.*" >/dev/null
        cat > .rr.yaml <<'RR'
version: "3"
server:
  command: "php public/index.php"
  env:
    - APP_RUNTIME: Runtime\RoadRunnerSymfonyNyholm\Runtime
http:
  address: 127.0.0.1:8124
  pool:
    num_workers: 2
logs:
  mode: production
  level: warn
RR
        start() { ./rr serve -c .rr.yaml; }
        ;;
    *)
        echo "unknown server $SERVER" >&2
        exit 1
        ;;
esac

php bin/console cache:clear --quiet
php bin/console infinispan:caches >/dev/null
php bin/console cache:pool:clear cache.app --quiet
start > "$app/server.log" 2>&1 &
SERVER_PID=$!
up=
for _ in $(seq 1 60); do
    if curl -s -m 2 -o /dev/null http://127.0.0.1:8124/smoke; then up=1; break; fi
    sleep 1
done
[ -n "$up" ] || { echo "$SERVER did not start" >&2; cat "$app/server.log" >&2; exit 1; }

# One browser session, many requests: the session must carry its counter
# from worker to worker.
for _ in $(seq 1 "$REQUESTS"); do
    curl -sf -m 20 -b "$app/cookies" -c "$app/cookies" http://127.0.0.1:8124/smoke
    echo
done > "$app/smoke.jsonl" || { cat "$app/server.log" var/log/*.log >&2 2>/dev/null; exit 1; }
# Pairs of concurrent requests, so both workers serve some.
for n in $(seq 1 $((REQUESTS / 2))); do
    curl -sf -m 20 -o "$app/worker-$n-a.json" http://127.0.0.1:8124/worker &
    a=$!
    curl -sf -m 20 -o "$app/worker-$n-b.json" http://127.0.0.1:8124/worker &
    b=$!
    wait "$a" && wait "$b" || { cat "$app/server.log" >&2; exit 1; }
done
for f in "$app"/worker-*.json; do cat "$f"; echo; done > "$app/workers.jsonl"

kill -TERM "$SERVER_PID"
( sleep 30; kill -KILL "$SERVER_PID" 2>/dev/null ) &
WATCHDOG=$!
wait "$SERVER_PID" || true
kill "$WATCHDOG" 2>/dev/null || true

php -r '
[, $smoke, $workers, $requests, $server] = $argv;
$fail = 0;
$rows = array_map(fn ($l) => json_decode($l, true), file($smoke, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
$last = end($rows);
// The first request also probed the server before the session existed.
$expected = ["cache" => "Infinispan\\Symfony\\Cache\\InfinispanAdapter", "mine" => (int) $requests,
    "remembered" => "first 1", "lock" => true];
if (count($rows) !== (int) $requests || $last !== $expected) {
    echo "FAIL the last request answered ", json_encode($last), "\n";
    $fail++;
}
$seen = [];
$served = 0;
foreach (file($workers, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $info = json_decode($line, true);
    $seen[$info["pid"] . "/" . $info["thread"]][] = $info["connects"];
    $served = max($served, $info["served"]);
}
if ($served < 2) { echo "FAIL every request found a new kernel: not in worker mode\n"; $fail++; }
foreach ($seen as $worker => $connects) {
    printf("%s worker %s: %d requests, connects=%d\n", $server, $worker, count($connects), max($connects));
    if (max($connects) !== 1) { echo "FAIL worker $worker connected ", max($connects), " times\n"; $fail++; }
}
printf("%s: %d requests kept one session; one kernel served %d requests\n", $server, count($rows), $served);
exit($fail ? 1 : 0);
' "$app/smoke.jsonl" "$app/workers.jsonl" "$REQUESTS" "$SERVER" || { cat "$app/server.log" >&2; exit 1; }
