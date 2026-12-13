#!/usr/bin/env bash
# Creates a fresh Symfony application, installs this bundle from the
# checkout, wires the cache, session and lock as the README says, warms
# the prod cache, and makes requests that use them. Needs the extension
# loaded and a server from ci/infinispan/setup.sh.

set -euo pipefail

package="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
app="${RUNNER_TEMP:-/tmp}/smoke-app"

rm -rf "$app"
composer create-project symfony/skeleton "$app" --no-interaction --no-progress --quiet
cd "$app"
composer config extra.symfony.allow-contrib false
composer config repositories.package path "$package"
composer require symfony/lock marciopaiva/infinispan-symfony:@dev --no-interaction --no-progress --quiet
# Flex registers a bundle without a recipe only when its server knows the
# package, which a path repository is not, so register it here.
grep -q InfinispanBundle config/bundles.php \
  || sed -i 's/^];$/    Infinispan\\Symfony\\InfinispanBundle::class => ['"'"'all'"'"' => true],\n];/' config/bundles.php
grep -q 'Infinispan\\Symfony\\InfinispanBundle::class' config/bundles.php

cat > config/packages/infinispan.yaml <<'YAML'
infinispan:
    servers: '%env(INFINISPAN_SERVERS)%'
    username: '%env(INFINISPAN_USERNAME)%'
    password: '%env(INFINISPAN_PASSWORD)%'
    intelligence: basic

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
cp "$package/ci/app/SmokeController.php" src/Controller/SmokeController.php

php bin/console cache:clear --quiet
php bin/console infinispan:caches
php bin/console cache:pool:clear cache.app
php -S 127.0.0.1:8124 -t public >"$app/serve.log" 2>&1 &
trap 'kill %1 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do curl -s -o /dev/null http://127.0.0.1:8124/ && break; sleep 1; done

for _ in 1 2 3; do
  last="$(curl -sf -b "$app/cookies" -c "$app/cookies" http://127.0.0.1:8124/smoke)"
  echo "$last"
done

expected='{"cache":"Infinispan\\Symfony\\Cache\\InfinispanAdapter","mine":3,"remembered":"first 1","lock":true}'
if [ "$last" != "$expected" ]; then
  echo "expected $expected" >&2
  cat "$app/serve.log" var/log/*.log 2>/dev/null >&2 || true
  exit 1
fi
echo "a fresh Symfony $(php bin/console --version | grep -oE '[0-9]+\.[0-9.]+' | head -1) app works with the bundle"
