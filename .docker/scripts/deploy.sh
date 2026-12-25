#!/usr/bin/env bash

if [[ ! $1 == 'local' &&  ! $1 == 'dev' && ! $1 == 'prod' && ! $1 == '' ]]; then
    echo "Unexpected [$1] environment."
    exit 1
fi

if [[ $1 == 'local' || $1 == 'dev' || $1 == 'prod' ]]; then
    APP_ENV=$1

else
    APP_ENV='prod'
fi

echo "Deploying [$APP_ENV] ..."

echo
# CHECK DOCKER AND DOCKER-COMPOSE
# -----------------------------------------------------------------------------
if (command -v docker >/dev/null 2>&1); then
    echo -e " ✔  $(docker --version)"

else
    echo " ✘  Docker is not installed"
    exit 1
fi

if (command -v docker-compose >/dev/null 2>&1); then
    echo -e " ✔  $(docker-compose version)"
    DOCKER_COMPOSE_CMD="docker-compose"

elif (command -v docker compose >/dev/null 2>&1); then
    echo -e " ✔  $(docker compose version)"
    DOCKER_COMPOSE_CMD="docker compose"

else
    echo " ✘  Docker Compose is not installed"
    exit 1
fi

# CHECK IF DOCKER ENV EXISTS
# -----------------------------------------------------------------------------
if [ ! -f ./apps/api/.env ]; then
    cp ./apps/api/.env.example ./apps/api/.env
    sed -i 's/^DB_HOST=127.0.0.1/DB_HOST=postgres/' ./apps/api/.env
    sed -i "s/^APP_ENV=.*/APP_ENV=$APP_ENV/" ./apps/api/.env

    if [[ $APP_ENV == 'local' || $APP_ENV == 'dev' ]]; then
        sed -i 's/^APP_DEBUG=.*/APP_DEBUG=true/' ./apps/api/.env
    else
        sed -i 's/^APP_DEBUG=.*/APP_DEBUG=false/' ./apps/api/.env
    fi

    echo " ✔  API env created"

else
    echo " ✔  API env already exists"
fi

if [ ! -f .docker/postgres/.env ]; then
    cp .docker/postgres/.env.example .docker/postgres/.env
    echo " ✔  Database env created"

else
    echo " ✔  Database env already exists"
fi

if [ ! -f .docker/redis/.env ]; then
    cp .docker/redis/.env.example .docker/redis/.env
    echo " ✔  Redis env created"

else
    echo " ✔  Redis env already exists"
fi

if [ ! -f .docker/pgadmin/.env ]; then
    cp .docker/pgadmin/.env.example .docker/pgadmin/.env
    echo " ✔  PgAdmin env created"

else
    echo " ✔  PgAdmin env already exists"
fi

echo
# START DOCKER
# -----------------------------------------------------------------------------
echo -e "Mounting Gravel [$APP_ENV] containers."

if [[ $APP_ENV == 'local' || $APP_ENV == 'dev' ]]; then
    DOCKER_COMPOSE_FILE='docker-compose.dev.yml'

else
    DOCKER_COMPOSE_FILE='docker-compose.yml'
fi

APP_ENV=$APP_ENV $DOCKER_COMPOSE_CMD -p ${APP_NAME:-gravel} -f $DOCKER_COMPOSE_FILE --profile tools run --rm composer
APP_ENV=$APP_ENV $DOCKER_COMPOSE_CMD -p ${APP_NAME:-gravel} -f $DOCKER_COMPOSE_FILE up --build -d

# INITIATE GRAVEL API
# -----------------------------------------------------------------------------
docker exec -u root ${APP_NAME:-gravel} chown -R user:root storage bootstrap/cache
docker exec ${APP_NAME:-gravel} chmod -R 775 storage bootstrap/cache
KEY=$(docker exec ${APP_NAME:-gravel} ./artisan key:generate --env ${APP_ENV} --show)
sed -i "s|^APP_KEY=.*|APP_KEY=${KEY}|" ./apps/api/.env
grep -c '^APP_KEY=base64:'  ./apps/api/.env

if [[ $APP_ENV == 'local' || $APP_ENV == 'dev' ]]; then
    docker exec ${APP_NAME:-gravel} ./artisan migrate:fresh --seed --force

else
    docker exec ${APP_NAME:-gravel} ./artisan migrate --force
fi

echo -e "\nCompleted"
exit 0
