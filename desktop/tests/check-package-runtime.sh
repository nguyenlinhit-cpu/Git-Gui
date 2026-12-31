#!/usr/bin/env bash
set -euo pipefail

package=${1:?Usage: bash desktop/tests/check-package-runtime.sh /path/to/extracted/package}
PHP_INI_SCAN_DIR= "$package/runtime/php" -d "extension_dir=$package/runtime" -c "$package/runtime/php.ini" -r '
    require $argv[1] . "/app/vendor/autoload.php";
    foreach (["filter", "ctype", "curl", "openssl"] as $extension) {
        if (!extension_loaded($extension)) {
            fwrite(STDERR, "Packaged PHP is missing extension: $extension\n");
            exit(1);
        }
    }
    if (!in_array("https", stream_get_wrappers(), true) || empty(curl_version()["ssl_version"])) {
        fwrite(STDERR, "Packaged PHP cannot use HTTPS.\n");
        exit(1);
    }
    if (count(App\Http\ApiController::ROUTES) !== 65) {
        fwrite(STDERR, "Packaged API route table is incomplete.\n");
        exit(1);
    }
    echo "PASS: packaged PHP validation, cURL, OpenSSL, HTTPS and 65 API routes\n";
' "$package"
