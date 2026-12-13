#!/usr/bin/env bash
# Install the SDK into an empty temp project the way a customer would, then run scripts/smoke.php.
#
#   scripts/smoke.sh source     # this checkout (via a Composer path repository)
#   scripts/smoke.sh latest     # latest stable release from Packagist
#   scripts/smoke.sh 1.1.0      # exact release from Packagist; retries ~10 min until Packagist has indexed it
#
# Uses guzzlehttp/guzzle as the PSR-18 client, as the README tells customers to install.
set -euo pipefail

target="${1:-source}"
repo_root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
cd "$work"

composer init --no-interaction --name smoke/project --stability stable >/dev/null
composer config allow-plugins.php-http/discovery true

case "$target" in
  source)
    composer config repositories.sdk '{"type": "path", "url": "'"$repo_root"'", "options": {"symlink": false}}'
    composer config minimum-stability dev
    composer config prefer-stable true
    composer require --no-interaction --no-progress gosms-ge/sms-sdk:'*@dev' guzzlehttp/guzzle
    ;;
  latest)
    composer require --no-interaction --no-progress gosms-ge/sms-sdk guzzlehttp/guzzle
    ;;
  *)
    version="${target#v}"
    deadline=$(( $(date +%s) + 600 ))
    until composer require --no-interaction --no-progress "gosms-ge/sms-sdk:$version" guzzlehttp/guzzle; do
      if [ "$(date +%s)" -ge "$deadline" ]; then
        echo "FAIL: gosms-ge/sms-sdk $version not installable from Packagist after 10 minutes" >&2
        exit 1
      fi
      echo "gosms-ge/sms-sdk $version not available yet, retrying in 30s..." >&2
      composer clear-cache >/dev/null
      sleep 30
    done
    ;;
esac

composer show gosms-ge/sms-sdk | grep -E '^(name|versions|source|dist) '
php "$repo_root/scripts/smoke.php" "$work/vendor/autoload.php"
