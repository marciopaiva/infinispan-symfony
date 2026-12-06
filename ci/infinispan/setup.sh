#!/usr/bin/env bash
# Starts a single-node Infinispan server with the caches the live tests
# use. CI runs it before them; run it the same way by hand, then
# teardown.sh.
#
# Usage:
#   ci/infinispan/setup.sh
#   INFINISPAN_LIVE=1 vendor/bin/phpunit --testsuite live
#   ci/infinispan/teardown.sh

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

NAME=symfony-infinispan-test

# INFINISPAN_VERSION picks the server image. The configuration declares
# the 15.1 schema, and a server rejects a schema newer than itself, so the
# server reads a copy that declares its own version.
VERSION="${INFINISPAN_VERSION:-15.1}"
mkdir -p generated
sed "s/15\.1/$VERSION/g" infinispan.xml > generated/infinispan.xml

docker rm -f "$NAME" >/dev/null 2>&1 || true
docker run -d --name "$NAME" \
  -p 11222:11222 \
  -e USER=unused \
  -e PASS=unused-but-required \
  -v "$PWD/generated/infinispan.xml:/opt/infinispan/server/conf/infinispan.xml:ro" \
  -v "$PWD/users.properties:/opt/infinispan/server/conf/users.properties:ro" \
  -v "$PWD/groups.properties:/opt/infinispan/server/conf/groups.properties:ro" \
  "infinispan/server:$VERSION"

# The port accepts connections before the server has finished starting,
# so wait for its startup-complete line (ISPN080001) instead.
for _ in $(seq 1 30); do
  if docker logs "$NAME" 2>&1 | grep -q "ISPN080001"; then
    echo "Infinispan $VERSION is up on 127.0.0.1:11222"
    exit 0
  fi
  sleep 2
done

echo "Infinispan did not come up in time"
docker logs "$NAME" 2>&1
exit 1
