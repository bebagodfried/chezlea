#!/usr/bin/env bash
# Usage: bash .docker/scripts/init-api-tls.sh [local-domain] [server-ipv4] [output-dir]
set -euo pipefail
umask 077

repo_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
domain="${1:-api.chezlea.test}"
server_ip="${2:-127.0.0.1}"
output_dir="${3:-$repo_dir/.docker/traefik}"

command -v openssl >/dev/null || { echo 'OpenSSL is required.' >&2; exit 1; }
if [[ ! "$domain" =~ ^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$ ]] || [[ "$domain" == *..* ]]; then
    echo 'Use a DNS name without scheme, port or path.' >&2
    exit 1
fi
if [[ ! "$server_ip" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]; then
    echo 'Use the fixed IPv4 address of the server.' >&2
    exit 1
fi
IFS=. read -r -a octets <<< "$server_ip"
for octet in "${octets[@]}"; do
    if (( 10#$octet > 255 )) || [[ ${#octet} -gt 1 && "$octet" == 0* ]]; then
        echo 'Invalid IPv4 address.' >&2
        exit 1
    fi
done

mkdir -p "$output_dir/pki" "$output_dir/certs"
temp_dir="$(mktemp -d "$output_dir/.tls-XXXXXX")"
trap 'rm -rf -- "$temp_dir"' EXIT
ca_key="$output_dir/pki/ca.key"
ca_cert="$output_dir/pki/ca.crt"
if [[ -e "$ca_key" || -e "$ca_cert" ]]; then
    if [[ ! -f "$ca_key" || ! -f "$ca_cert" ]]; then
        echo 'Incomplete local CA. Restore its original key/certificate pair; it will not be replaced.' >&2
        exit 1
    fi
    openssl x509 -in "$ca_cert" -checkend 86400 -noout >/dev/null
    openssl x509 -in "$ca_cert" -pubkey -noout > "$temp_dir/cert.pub"
    openssl pkey -in "$ca_key" -pubout > "$temp_dir/key.pub"
    cmp -s "$temp_dir/cert.pub" "$temp_dir/key.pub" || { echo 'Local CA key does not match its certificate.' >&2; exit 1; }
else
    openssl req -x509 -newkey rsa:3072 -sha256 -nodes -days 3650 \
        -subj '/CN=Chez Lea Local CA' \
        -addext 'basicConstraints=critical,CA:TRUE,pathlen:0' \
        -addext 'keyUsage=critical,keyCertSign,cRLSign' \
        -keyout "$temp_dir/ca.key" -out "$temp_dir/ca.crt" 2>/dev/null
    mv "$temp_dir/ca.key" "$ca_key"
    mv "$temp_dir/ca.crt" "$ca_cert"
fi

openssl req -new -newkey rsa:2048 -sha256 -nodes -subj "/CN=$domain" \
    -keyout "$temp_dir/api.key" -out "$temp_dir/api.csr" 2>/dev/null
cat > "$temp_dir/extensions.cnf" <<EXT
basicConstraints=critical,CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=DNS:$domain,DNS:localhost,IP:$server_ip,IP:127.0.0.1
EXT
serial="$(openssl rand -hex 16)"
openssl x509 -req -in "$temp_dir/api.csr" -CA "$ca_cert" -CAkey "$ca_key" \
    -set_serial "0x$serial" -days 365 -sha256 -extfile "$temp_dir/extensions.cnf" \
    -out "$temp_dir/api.crt" 2>/dev/null
openssl verify -CAfile "$ca_cert" "$temp_dir/api.crt"
mv "$temp_dir/api.key" "$output_dir/certs/api.key"
mv "$temp_dir/api.crt" "$output_dir/certs/api.crt"
chmod 600 "$ca_key" "$output_dir/certs/api.key"
chmod 644 "$ca_cert" "$output_dir/certs/api.crt"
printf 'Certificate ready for https://%s and https://%s\n' "$domain" "$server_ip"
printf 'Install only this CA certificate on authorized devices: %s\n' "$ca_cert"
printf 'Keep pki/ca.key private. Restart Traefik after certificate renewal.\n'
