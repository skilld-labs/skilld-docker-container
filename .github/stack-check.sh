#!/bin/sh
# Usage: stack-check.sh <url> <title> [host]
# Fail unless the page answers 200, is Drupal and has <title> in it.
set -eu
url=$1 title=$2 host=${3:-}
out=$(mktemp)
code=$(curl -sS -o "$out" -D "$out.h" -w '%{http_code}' ${host:+-H "Host: $host"} "$url")
echo "$url ${host:+(Host: $host)} -> $code, $(grep -i '^server:' "$out.h" | tr -d '\r' || echo 'no Server header')"
[ "$code" = 200 ] || { cat "$out.h"; head -c 2000 "$out"; exit 1; }
grep -qi 'drupal' "$out.h" "$out" || { echo "No Drupal marker"; exit 1; }
grep -q "<title>.*$title" "$out" || { echo "Title has no '$title':"; grep -o '<title>[^<]*' "$out"; exit 1; }
grep -o '<title>[^<]*' "$out"
