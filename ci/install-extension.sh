#!/usr/bin/env bash
# Downloads the prebuilt infinispan extension for the given PHP version
# from marciopaiva/infinispan-php and enables it. EXTENSION_VERSION
# names the release; GH_TOKEN authenticates the download.

set -euo pipefail

php_version="$1"
dir="${RUNNER_TEMP:-/tmp}/infinispan-ext"
asset="php_infinispan-${EXTENSION_VERSION}_php${php_version}-x86_64-linux-glibc-nts.zip"

gh release download "$EXTENSION_VERSION" -R marciopaiva/infinispan-php -p "$asset" -D "$dir" --clobber
unzip -o -q "$dir/$asset" -d "$dir"
echo "extension=$dir/infinispan.so" | sudo tee "$(php -r 'echo PHP_CONFIG_FILE_SCAN_DIR;')/99-infinispan.ini" >/dev/null
php -r 'echo "infinispan ", phpversion("infinispan"), "\n";'
