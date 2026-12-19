#!/bin/sh
# Runs the integration tests inside the shop container (docker compose up -d first).
set -e
cd "$(dirname "$0")/.."
docker compose exec -T -u www-data shop php /tests/integration.php
