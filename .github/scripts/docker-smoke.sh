#!/usr/bin/env bash
#
# Boots the Compose environment from a clean checkout with the steps of the
# README and checks the API, the worker, the scheduler and the image storage.
# It creates .env, so it is only meant for a disposable checkout.
set -euo pipefail

if [ -e .env ]; then
    echo 'This script needs a clean checkout: .env already exists.' >&2
    exit 1
fi

api=http://localhost:8000/api/v1
photo="${RUNNER_TEMP:-/tmp}/car.png"
password=$(openssl rand -hex 16)

setting() {
    sed -i "s|^$1=.*|$1=$2|" .env
    grep -q "^$1=$2\$" .env
}

retry() {
    for _ in $(seq 30); do
        if "$@"; then return 0; fi
        sleep 2
    done
    echo "Timed out: $*" >&2
    return 1
}

echo '== Install'
cp .env.example .env
setting DB_PASSWORD "$(openssl rand -hex 16)"
setting DEMO_PASSWORD "$password"
setting VEHICLE_IMAGES_DISK s3
setting AWS_ACCESS_KEY_ID rustfsadmin
setting AWS_SECRET_ACCESS_KEY rustfsadmin
setting AWS_BUCKET enmanuel-auto
setting AWS_ENDPOINT http://storage:9000
setting AWS_URL http://localhost:9000/enmanuel-auto
setting AWS_USE_PATH_STYLE_ENDPOINT true

docker compose build
docker compose run --rm --no-deps app composer install --no-interaction
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d db
docker compose run --rm app php artisan migrate
docker compose run --rm app php artisan db:seed
docker compose run --rm app php artisan db:seed --class=DemoSeeder
docker compose up -d

echo '== API'
retry curl -fsS -o /dev/null "$api/vehicles"
curl -fsS "$api/brands" | jq -e '.data | length > 0'
token=$(curl -fsS "$api/auth/login" --json "{\"email\":\"admin@example.test\",\"password\":\"$password\",\"token_name\":\"smoke\"}" | jq -er '.data.token')
vehicle=$(curl -fsS "$api/admin/vehicles" -H "Authorization: Bearer $token" | jq -er '.data[0].id')
seller=$(curl -fsS "$api/admin/sellers" -H "Authorization: Bearer $token" | jq -er '.data[0].id')

echo '== Images in S3 storage'
echo 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC' | base64 -d > "$photo"
bucket_ready() {
    [ "$(docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$(docker compose ps -aq storage-init)")" = 'exited 0' ]
}
retry bucket_ready
url=$(curl -fsS "$api/admin/vehicles/$vehicle/images" -H "Authorization: Bearer $token" -H 'Accept: application/json' -F "image=@$photo" | jq -er '.data.image_url')
echo "$url"
curl -fsS "$url" | cmp - "$photo"

echo '== Worker'
curl -fsS "$api/leads" --json "{\"seller_id\":\"$seller\",\"first_name\":\"Smoke\",\"last_name\":\"Test\",\"email\":\"smoke@example.test\"}" | jq -e '.data'
worker_done() {
    docker compose logs worker | grep 'NewLeadNotification.*DONE'
}
retry worker_done

echo '== Scheduler'
# The most frequent task runs every five minutes.
for _ in $(seq 66); do
    if docker compose logs scheduler | grep 'appointments:expire-pending.*DONE'; then
        echo 'Docker environment verified.'
        exit 0
    fi
    sleep 5
done
echo 'The scheduler did not run its five minute task.' >&2
exit 1
