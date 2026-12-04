# !/bin/bash

echo "Undeploy ..."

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
if [ -f ./apps/api/.env ]; then
    rm ./apps/api/.env
    echo " ✔  API env deleted"
else
    echo " ✘  API env not found"
fi

if [ -f .docker/postgres/.env ]; then
    rm .docker/postgres/.env
    echo " ✔  Database env deleted"
else
    echo " ✘  Database env not found" 
fi

if [ -f .docker/redis/.env ]; then
    rm .docker/redis/.env
    echo " ✔  Redis env deleted"
else
    echo " ✘  Redis env not found" 
fi

if [ -f .docker/pgadmin/.env ]; then
    rm .docker/pgadmin/.env
    echo " ✔  PgAdmin env deleted"
else
    echo " ✘  PgAdmin env not found" 
fi

if [ -d ./apps/api/vendor ]; then
    docker exec -d ${APP_NAME:-gravel} rm -rf /var/www/vendor
    echo " ✔  API vendor deleted"
else
    echo " ✘  API vendor not found" 
fi

echo
# START DOCKER
# -----------------------------------------------------------------------------
$DOCKER_COMPOSE_CMD -p ${APP_NAME:-gravel} down

echo -e "\nCompleted"
exit 0