# !/bin/bash

echo "Deploying ..."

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
if [ ! -f ../../apps/api/.env ]; then
    cp ../../apps/api/.env.example ../../apps/api/.env
    sed -i 's/^DB_HOST=127.0.0.1/DB_HOST=postgres/' ../../apps/api/.env
    echo " ✔  API env created"
else
    echo " ✔  API env already exists" 
fi

if [ ! -f .docker/postgres/.env ]; then
    cp ../docker/postgres/.env.example ../docker/postgres/.env
    echo " ✔  Database env created"
else
    echo " ✔  Database env already exists"
fi  

if [ -f ../docker/pgadmin/.env ]; then
    cp ../docker/pgadmin/.env.example ../docker/pgadmin/.env
    echo " ✔  PgAdmin env deleted"
else
    echo " ✔  PgAdmin env already exists" 
fi

echo
# START DOCKER
# -----------------------------------------------------------------------------
$DOCKER_COMPOSE_CMD -p gravel -f docker-compose.yml up --build -d

# INITIATE GRAVEL API
# -----------------------------------------------------------------------------
# echo "To complete the deployment, run the following commands:"

# echo "
docker exec -d gravel chmod -R 777 storage bootstrap/cache
docker exec -d gravel ./artisan key:generate --env $1
docker exec -d gravel ./artisan migrate
# "

echo -e "\nCompleted"