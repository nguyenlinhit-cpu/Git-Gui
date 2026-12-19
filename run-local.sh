#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "$0")"
zig build
exec zig-out/bin/git-gui
