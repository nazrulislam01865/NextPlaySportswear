#!/usr/bin/env bash
# Optional reproduction in two NEW disposable local Docker containers. No external hosts accepted.
set -euo pipefail
if [ "$#" -ne 2 ]; then echo "Usage: bash run-local.sh PATH_TO_EXTRACTED_PROJECT mysql|mariadb" >&2; exit 2; fi
case "$2" in mysql) sql_image=mysql:8.4;; mariadb) sql_image=mariadb:11.8;; *) echo "Unsupported local test engine" >&2; exit 2;; esac
case "${DOCKER_HOST:-}" in ''|unix://*) ;; *) echo "Remote Docker daemon not permitted" >&2; exit 2;; esac
context=$(docker context show)
endpoint=$(docker context inspect "$context" --format '{{(index .Endpoints "docker").Host}}')
case "$endpoint" in unix://*) ;; *) echo "Only a local Unix-socket Docker daemon is permitted" >&2; exit 2;; esac
for tool in php rsync openssl; do command -v "$tool" >/dev/null || { echo "$tool is required"; exit 2; }; done
php -r 'foreach (["pdo_mysql","redis"] as $ext) if(!extension_loaded($ext)) exit(2);' || { echo "Local PHP requires pdo_mysql and phpredis"; exit 2; }
source_root=$(cd "$1" && pwd); suite=$(cd "$(dirname "$0")" && pwd)
[ -f "$source_root/artisan" ] && [ -f "$source_root/vendor/autoload.php" ] || { echo "Use a local extracted project with lock-file dependencies installed"; exit 2; }
docker image inspect "$sql_image" redis:8 >/dev/null || { echo "Provision the official SQL image and redis:8 locally first. This runner does not pull images."; exit 2; }
tmp=$(mktemp -d "${TMPDIR:-/tmp}/nextplay-qa.XXXXXXXX"); umask 077
sql_id=; redis_id=; net_id=
cleanup() {
 [ -z "$redis_id" ] || docker stop "$redis_id" >/dev/null 2>&1 || :
 [ -z "$sql_id" ] || docker stop "$sql_id" >/dev/null 2>&1 || :
 [ -z "$net_id" ] || docker network rm "$net_id" >/dev/null 2>&1 || :
 case "$tmp" in "${TMPDIR:-/tmp}"/nextplay-qa.*) [ ! -d "$tmp" ] || rm -rf -- "$tmp";; esac
}
trap cleanup EXIT
trap 'exit 130' INT; trap 'exit 143' TERM
mkdir -p "$tmp/work" "$tmp/home"; rsync -a --safe-links --exclude='/.git' --exclude='.env*' --exclude='/storage' --exclude='/bootstrap/cache/*.php' --exclude='*.sqlite' --exclude='/node_modules' --exclude='/public/storage' "$source_root/" "$tmp/work/"
mkdir -p "$tmp/work/bootstrap/cache" "$tmp/work/storage/app/private" "$tmp/work/storage/app/public" "$tmp/work/storage/framework/cache/data" "$tmp/work/storage/framework/sessions" "$tmp/work/storage/framework/views" "$tmp/work/storage/logs"
token=$(openssl rand -hex 10); rootpass=$(openssl rand -hex 28); dbpass=$(openssl rand -hex 28); redispass=$(openssl rand -hex 28)
net_id=$(docker network create "nextplay-local-qa-$token")
sql_id=$(docker run --pull=never --rm -d --network "$net_id" --name "nextplay-qa-db-$token" --tmpfs /var/lib/mysql:rw --publish 127.0.0.1::3306 -e "MYSQL_ROOT_PASSWORD=$rootpass" -e MYSQL_DATABASE=nps_cache_qa -e MYSQL_USER=nps_qa -e "MYSQL_PASSWORD=$dbpass" "$sql_image")
redis_id=$(docker run --pull=never --rm -d --network "$net_id" --name "nextplay-qa-redis-$token" --tmpfs /data:rw --publish 127.0.0.1::6379 redis:8 redis-server --save '' --appendonly no --requirepass "$redispass")
sql_endpoint=$(docker port "$sql_id" 3306/tcp); redis_endpoint=$(docker port "$redis_id" 6379/tcp)
[[ $sql_endpoint =~ ^127\.0\.0\.1:([0-9]+)$ ]] || exit 4; dbport=${BASH_REMATCH[1]}
[[ $redis_endpoint =~ ^127\.0\.0\.1:([0-9]+)$ ]] || exit 4; redisport=${BASH_REMATCH[1]}
run=(env -i "PATH=$PATH" "HOME=$tmp/home" APP_ENV=testing APP_DEBUG=false APP_URL=http://localhost "APP_KEY=base64:$(openssl rand -base64 32)" DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=nps_cache_qa DB_USERNAME=nps_qa "DB_PORT=$dbport" "DB_PASSWORD=$dbpass" NPS_TEST_MYSQL_DATABASE=nps_cache_qa NEXTPLAY_TEST_REDIS=1 CACHE_STORE=redis REDIS_HOST=127.0.0.1 REDIS_CLIENT=phpredis "REDIS_PORT=$redisport" "REDIS_PASSWORD=$redispass" REDIS_DB=0 REDIS_CACHE_DB=1 "REDIS_PREFIX=nps_qa_${token}_" QUEUE_CONNECTION=sync SESSION_DRIVER=array MAIL_MAILER=array TRANSACTIONAL_EMAIL_MAILER=array)
cd "$tmp/work"
ready=false
for ((i=0;i<120;i++)); do
 if "${run[@]}" php -r 'try{$pdo=new PDO("mysql:host=127.0.0.1;port=".getenv("DB_PORT").";dbname=nps_cache_qa","nps_qa",getenv("DB_PASSWORD")); $r=new Redis();$r->connect("127.0.0.1",(int)getenv("REDIS_PORT"),1.0);$r->auth(getenv("REDIS_PASSWORD"));$r->ping();}catch(Throwable $e){exit(1);}' >/dev/null 2>&1; then ready=true; break; fi
 sleep 1
done
[ "$ready" == true ] || { echo "The new private SQL or Redis service did not become ready"; exit 5; }
"${run[@]}" php artisan migrate --force --no-interaction
for check in native-price-commit-qa native-simultaneous-revalidation-qa native-simultaneous-fabric-qa native-simultaneous-current-fabric-qa native-import-overlap-qa; do
 "${run[@]}" php "$suite/$check.php"
 printf '\n'
done
