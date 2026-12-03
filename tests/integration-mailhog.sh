#!/usr/bin/env bash
# Joup MailDirector
# Copyright John Upchurch
# Licensed under MIT. Retain copyright and license notices.
# License: see ../plugin/LICENSE.
# Run the real WordPress/Settings API/WP Mail SMTP/MailHog integration test.
set -euo pipefail
repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
cd "$repo_root"
docker compose -f wordpress-docker/compose.yaml run --rm -T --no-deps wpcli \
    wp --skip-themes eval 'require "/var/www/plugin-tests/joup-email-redirect/tests/integration-mailhog.php";'
