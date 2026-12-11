#!/usr/bin/env bash
# Isolated TLS integration test. Requires Docker, OpenSSL and curl; no live DB.
set -euo pipefail
repo_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../../.." && pwd)"
work_dir="$(mktemp -d)"
suffix="chezlea-tls-test-$$"
subnet="${TLS_TEST_SUBNET:-172.30.251.0/29}"
proxy_ip="${TLS_TEST_PROXY_IP:-172.30.251.2}"
cleanup() {
    docker rm -f "$suffix-proxy" "$suffix-nginx" "$suffix-php" >/dev/null 2>&1 || true
    docker network rm "$suffix" >/dev/null 2>&1 || true
    rm -rf -- "$work_dir"
}
trap cleanup EXIT
bash "$repo_dir/.docker/scripts/init-api-tls.sh" api.chezlea.test 127.0.0.1 "$work_dir/tls"
cp "$work_dir/tls/pki/ca.crt" "$work_dir/original-ca.crt"
bash "$repo_dir/.docker/scripts/init-api-tls.sh" api.chezlea.test 127.0.0.1 "$work_dir/tls"
cmp "$work_dir/original-ca.crt" "$work_dir/tls/pki/ca.crt"
openssl x509 -in "$work_dir/tls/certs/api.crt" -noout -checkhost api.chezlea.test
openssl x509 -in "$work_dir/tls/certs/api.crt" -noout -checkip 127.0.0.1
for invalid in 999.1.1.1 127.0.0.01 '127.0.0.1/24'; do
    if bash "$repo_dir/.docker/scripts/init-api-tls.sh" api.chezlea.test "$invalid" "$work_dir/bad" >/dev/null 2>&1; then
        echo "Invalid IP accepted: $invalid" >&2; exit 1
    fi
done
mkdir -p "$work_dir/partial/pki"
printf invalid > "$work_dir/partial/pki/ca.key"
if bash "$repo_dir/.docker/scripts/init-api-tls.sh" api.chezlea.test 127.0.0.1 "$work_dir/partial" >/dev/null 2>&1; then
    echo 'An incomplete CA was overwritten.' >&2; exit 1
fi
mkdir "$work_dir/public"
chmod 755 "$work_dir/public"
cat > "$work_dir/public/index.php" <<'PHP'
<?php
header('Content-Type: application/json');
echo json_encode([
    'https' => $_SERVER['HTTPS'] ?? '',
    'scheme' => $_SERVER['REQUEST_SCHEME'] ?? '',
    'port' => $_SERVER['SERVER_PORT'],
    'host' => $_SERVER['HTTP_HOST'],
    'remote' => $_SERVER['REMOTE_ADDR'],
]);
PHP
chmod 644 "$work_dir/public/index.php"
docker network create --subnet "$subnet" "$suffix" >/dev/null
docker run -d --name "$suffix-proxy" --network "$suffix" --ip "$proxy_ip" \
    -e API_DOMAIN=api.chezlea.test -e API_IP=127.0.0.1 \
    -p 127.0.0.1::80 -p 127.0.0.1::443 \
    -v "$repo_dir/.docker/traefik/dynamic:/etc/traefik/dynamic:ro,z" \
    -v "$work_dir/tls/certs:/etc/traefik/certs:ro,z" traefik:v3.8.1 \
    --providers.file.directory=/etc/traefik/dynamic --entrypoints.http.address=:80 \
    --entrypoints.https.address=:443 --entrypoints.http.http.redirections.entrypoint.to=https \
    --entrypoints.http.http.redirections.entrypoint.scheme=https \
    --entrypoints.http.http.redirections.entrypoint.permanent=true >/dev/null
docker run -d --name "$suffix-php" --network "$suffix" --network-alias api \
    -v "$work_dir/public:/var/www/public:ro,z" php:8.4-fpm-alpine >/dev/null
docker run -d --name "$suffix-nginx" --network "$suffix" --network-alias api-tls \
    -e "TRAEFIK_PROXY_IP=$proxy_ip" -e 'NGINX_ENVSUBST_FILTER=^TRAEFIK_PROXY_IP$' \
    -p 127.0.0.1::80 \
    -v "$repo_dir/.docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro,z" \
    -v "$repo_dir/.docker/nginx/api-tls.conf.template:/etc/nginx/templates/api-tls.conf.template:ro,z" \
    -v "$work_dir/public:/var/www/public:ro,z" nginx:alpine >/dev/null
https_port="$(docker port "$suffix-proxy" 443/tcp | sed 's/.*://')"
http_port="$(docker port "$suffix-proxy" 80/tcp | sed 's/.*://')"
nginx_port="$(docker port "$suffix-nginx" 80/tcp | sed 's/.*://')"
for attempt in {1..30}; do
    if curl --noproxy '*' -fsS --cacert "$work_dir/tls/pki/ca.crt" \
        --resolve "api.chezlea.test:$https_port:127.0.0.1" \
        "https://api.chezlea.test:$https_port/" > "$work_dir/result.json" 2>/dev/null; then break; fi
    sleep 1
done
cat "$work_dir/result.json"
grep -q '"https":"on"' "$work_dir/result.json"
grep -q '"scheme":"https"' "$work_dir/result.json"
grep -q '"port":"443"' "$work_dir/result.json"
curl --noproxy '*' -fsS --tlsv1.2 --tls-max 1.2 --cacert "$work_dir/tls/pki/ca.crt" \
    "https://127.0.0.1:$https_port/" >/dev/null
curl --noproxy '*' -sSI -H 'Host: api.chezlea.test' "http://127.0.0.1:$http_port/path?q=1" > "$work_dir/redirect.txt"
grep -q '308' "$work_dir/redirect.txt"
grep -Eq 'Location: https://api.chezlea.test(:443)?/path\?q=1' "$work_dir/redirect.txt"
curl --noproxy '*' -fsS --cacert "$work_dir/tls/pki/ca.crt" \
    -H 'X-Forwarded-For: 203.0.113.123' -H 'X-Forwarded-Proto: http' \
    "https://127.0.0.1:$https_port/" > "$work_dir/spoof.json"
grep -q '"https":"on"' "$work_dir/spoof.json"
if grep -q '"remote":"203.0.113.123"' "$work_dir/spoof.json"; then echo 'Spoofed client IP accepted.' >&2; exit 1; fi
curl --noproxy '*' -fsS -H 'X-Forwarded-Proto: https' "http://127.0.0.1:$nginx_port/" > "$work_dir/plain.json"
grep -q '"https":""' "$work_dir/plain.json"
if curl --noproxy '*' -fsS --cacert "$work_dir/tls/pki/ca.crt" \
    --resolve "wrong.test:$https_port:127.0.0.1" "https://wrong.test:$https_port/" >/dev/null 2>&1; then
    echo 'A mismatched TLS hostname was accepted.' >&2; exit 1
fi
docker exec "$suffix-nginx" nginx -t
printf '\nPASS: local CA reuse, SANs, invalid inputs, HTTPS + IP, redirect, forwarded scheme/IP, hostname verification.\n'
