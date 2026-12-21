#!/usr/bin/env bash
set -euo pipefail
gitroot=${1:?Pass extracted Debian Git package root}
root=$(mktemp -d)
trap 'rm -rf "$root"' EXIT
mkdir -p "$root"/{control,usr/bin,usr/lib/git-gui,usr/share/applications,usr/share/doc/git-gui} output
libs=()
for dir in $(pkg-config --libs-only-L gtk+-3.0); do libs+=("$dir"); done
zig build-exe -O ReleaseSafe -fstrip -target x86_64-linux-gnu.2.36 -lc -fno-each-lib-rpath \
  --dynamic-linker /lib64/ld-linux-x86-64.so.2 "${libs[@]}" -lgtk-3 -lgdk-3 -lgdk_pixbuf-2.0 -lgio-2.0 -lgobject-2.0 -lglib-2.0 \
  --dep desktop -Mroot=src/main.zig -Mdesktop=packaging/desktop.zig -femit-bin="$root/usr/lib/git-gui/git-gui"
cat > "$root/control/control" <<'CONTROL'
Package: git-gui-native
Version: 1.0.0
Section: devel
Priority: optional
Architecture: amd64
Maintainer: Git GUI <git-gui@localhost>
Depends: coreutils, libc6 (>= 2.36), libgtk-3-0 | libgtk-3-0t64, libgtk-3-common, libglib2.0-0 | libglib2.0-0t64, libgdk-pixbuf-2.0-0, gsettings-desktop-schemas, libcurl3-gnutls | libcurl4 | libcurl4t64, libexpat1, libpcre2-8-0, zlib1g
Description: Native GTK Git repository browser and commit editor
CONTROL
install -Dm755 "$gitroot/usr/bin/git" "$root/usr/lib/git-gui/git"
cp -a "$gitroot/usr/lib/git-core" "$root/usr/lib/git-gui/git-core"
cp -a "$gitroot/usr/share/git-core/templates" "$root/usr/lib/git-gui/templates"
cp "$gitroot/usr/share/doc/git/copyright" "$root/usr/share/doc/git-gui/copyright.git"
cp LICENSE "$root/usr/share/doc/git-gui/copyright.git-gui"
git_version=$(cat "$(dirname "$gitroot")/GIT-VERSION")
cat > "$root/usr/share/doc/git-gui/README.Debian" <<EOF
This package bundles Debian Git ${git_version} so a separate Git installation is not needed.
Git's GPL and third-party notices are in copyright.git; Git GUI is MIT-licensed in copyright.git-gui.
The corresponding Git source is available from https://sources.debian.org/src/git/${git_version#*:}/.
EOF
install -Dm755 /dev/stdin "$root/usr/bin/git-gui-native" <<'LAUNCHER'
#!/bin/sh
export GIT_GUI_GIT=/usr/lib/git-gui/git
export GIT_EXEC_PATH=/usr/lib/git-gui/git-core
export GIT_TEMPLATE_DIR=/usr/lib/git-gui/templates
export PATH=/usr/lib/git-gui:$PATH
exec /usr/lib/git-gui/git-gui "$@"
LAUNCHER
cat >"$root/usr/share/applications/git-gui-native.desktop" <<'DESKTOP'
[Desktop Entry]
Name=Git GUI
Type=Application
Exec=git-gui-native
Icon=folder-development
Categories=Development;RevisionControl;
Terminal=false
DESKTOP
echo 2.0 > "$root/debian-binary"
tar --owner=0 --group=0 -C "$root/control" -czf "$root/control.tar.gz" .
tar --owner=0 --group=0 -C "$root" -czf "$root/data.tar.gz" ./usr
ar rcs output/git-gui-native_1.0.0_amd64.deb "$root"/{debian-binary,control.tar.gz,data.tar.gz}
