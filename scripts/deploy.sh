#!/usr/bin/env bash
set -euo pipefail

if [[ ! -f .env ]]; then
    echo "Refusing to deploy without a .env file." >&2
    exit 1
fi

if grep -Eq '^APP_DEBUG=true([[:space:]]|$)' .env; then
    echo "Refusing to deploy while APP_DEBUG=true." >&2
    exit 1
fi

composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build

php artisan migrate --force
php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan queue:restart

echo "Cron: * * * * * cd $(pwd) && php artisan schedule:run >> /dev/null 2>&1"
echo "Queue: see scripts/unitledger-queue.supervisor.conf and scripts/unitledger-queue.service"
