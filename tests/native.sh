#!/usr/bin/env bash
set -euo pipefail
app="${GIT_GUI_BINARY:-$PWD/zig-out/bin/git-gui}"
repo=$(mktemp -d)
trap 'rm -rf "$repo"' EXIT
cd "$repo"
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1
git init -q -b main
git config user.name Test
git config user.email test@example.test
echo first > demo.txt
git add demo.txt
git commit -qm first
echo second >> demo.txt
git commit -qam second
git init -q -b main "repo khác"
echo "/repo khác/" >> .git/info/exclude
export GIT_GUI_TEST_FOLDER="$repo/repo khác"
GSETTINGS_BACKEND=memory GIT_GUI_SMOKE=1 timeout -k 1 8 "$app"
test -z "$(git status --porcelain)"
