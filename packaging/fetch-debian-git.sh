#!/usr/bin/env bash
set -euo pipefail
out=${1:-/tmp/gg-debian-git}
mkdir -p "$out"
docker run --rm -v "$out:/bundle" debian:bookworm-slim sh -ec '
  apt-get update -qq
  cd /tmp
  apt-get download git
  mkdir -p /bundle/root
  dpkg-deb -f git_*.deb Version > /bundle/GIT-VERSION
  dpkg-deb -x git_*.deb /bundle/root
'
