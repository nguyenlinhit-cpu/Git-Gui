#!/usr/bin/env bash
set -euo pipefail

project=$(cd -- "$(dirname -- "$0")/.." && pwd)
if [[ $(uname -s) != Linux || $(uname -m) != x86_64 ]]; then
    echo 'Gói này cần build trên Linux x86_64.' >&2
    exit 1
fi

build_profile=release
target_profile=release
if [[ $# == 1 && $1 == --debug ]]; then
    build_profile=dev
    target_profile=debug
elif [[ $# != 0 ]]; then
    echo 'Dùng: bash desktop/package-linux.sh [--debug]' >&2
    exit 2
fi

php_binary=$(command -v -- "${PHP_EXECUTABLE:-php}")
"$php_binary" -n -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'
cargo build --locked --profile "$build_profile" \
    --manifest-path "$project/src-tauri/Cargo.toml" --target-dir "$project/src-tauri/target"

output="$project/dist"
mkdir -p "$output"
stage=$(mktemp -d "$output/.desktop.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT
package=git-gui-linux-x86_64
root="$stage/$package"
mkdir -p "$root/app/backend" "$root/app/desktop" "$root/runtime"
mkdir -p "$root/runtime/bin"
dialog_binary=$(command -v zenity)
install -m 755 "$dialog_binary" "$root/runtime/bin/zenity"

install -m 755 "$project/src-tauri/target/$target_profile/git-gui-desktop" "$root/git-gui-desktop"
install -m 755 "$php_binary" "$root/runtime/php"
"$root/runtime/php" -n -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'
printf '%s\n' '; Runtime PHP của Git GUI' > "$root/runtime/php.ini"
if ! "$root/runtime/php" -n -r 'exit(function_exists("filter_var") ? 0 : 1);'; then
    filter_extension=$(php -r '
        $files = array_filter(array_merge([php_ini_loaded_file()], explode(",", php_ini_scanned_files() ?: "")));
        foreach ($files as $file) {
            $contents = file_get_contents(trim($file));
            if (preg_match("~^extension\\s*=\\s*(/[^\\r\\n]*filter\\.so)\\s*$~m", $contents, $match)) {
                echo trim($match[1]);
                exit;
            }
        }
    ')
    test -f "$filter_extension"
    cp "$filter_extension" "$root/runtime/filter.so"
    printf 'extension="%s/runtime/filter.so"\n' "$root" > "$root/runtime/php.ini"
    PHP_INI_SCAN_DIR= "$root/runtime/php" -c "$root/runtime/php.ini" -r 'exit(function_exists("filter_var") ? 0 : 1);'
    printf '%s\n' 'extension=filter.so' > "$root/runtime/php.ini"
fi
git_binary=$(command -v git)
git_exec_path=$(git --exec-path)
git_prefix=$(dirname "$(dirname "$git_exec_path")")
mkdir -p "$root/runtime/git/libexec" "$root/runtime/git/share"
cp -L "$git_binary" "$root/runtime/git/git"
cp -RL "$git_exec_path" "$root/runtime/git/libexec/git-core"
cp -RL "$git_prefix/share/git-core" "$root/runtime/git/share/git-core"
chmod -R u+w "$root/runtime/git"
cp -R "$project/backend/src" "$project/backend/config" "$project/backend/router.php" "$root/app/backend/"
cp -R "$project/frontend" "$root/app/"
cp "$project/desktop/router.php" "$root/app/desktop/"
cp "$project/composer.json" "$project/composer.lock" "$root/app/"
cp "$project/LICENSE" "$root/"
composer install --working-dir="$root/app" --no-dev --no-interaction --no-progress --optimize-autoloader
tar -C "$stage" -czf "$stage/$package.tar.gz" "$package"
mv -- "$stage/$package.tar.gz" "$output/$package.tar.gz"
printf '%s\n' "$output/$package.tar.gz"
