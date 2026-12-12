cd "$(dirname "$(readlink -f "$0")")"
docker compose exec -T php-fpm-praxis bash -c "php $1 $2 $3 $4"
