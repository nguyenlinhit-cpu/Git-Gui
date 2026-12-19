#!/usr/bin/env bash
set -eu
cd -- "$(dirname -- "$0")"
php_bin=$(command -v php || true)
if [[ -z "$php_bin" ]]; then
  for candidate in /nix/store/*-php-with-extensions-*/bin/php; do
    if [[ -x "$candidate" ]]; then php_bin=$candidate; break; fi
  done
fi
if [[ -z "$php_bin" ]]; then
  echo 'Không tìm thấy PHP. Hãy chạy nix develop rồi thử lại.' >&2
  exit 1
fi
exec "$php_bin" -S 127.0.0.1:8000 -t frontend/public backend/router.php
