#!/usr/bin/env bash
set -euo pipefail
prefix=${1:?Pass MSYS2 ucrt64 root}
gitroot=${2:?Pass extracted MinGit root}
out=output/windows-x64
mkdir -p "$out/bin"
zig build-exe -target x86_64-windows-gnu -O ReleaseSafe -fstrip --subsystem windows -lc \
  "$prefix"/lib/lib{gtk-3,gdk-3,gdk_pixbuf-2.0,gio-2.0,gobject-2.0,glib-2.0}.dll.a \
  --dep desktop -Mroot=src/main.zig -Mdesktop=packaging/desktop.zig -femit-bin="$out/bin/git-gui.exe"
mkdir -p "$out/share" "$out/lib/gdk-pixbuf-2.0/2.10.0/loaders"
cp -r "$prefix"/share/{icons,licenses,glib-2.0} "$out/share/"
cp -r "$prefix/share/mime" "$out/share/"
update-mime-database "$out/share/mime"
glib-compile-schemas "$out/share/glib-2.0/schemas"
cp LICENSE "$out/"
mkdir -p "$out/git"
cp -r "$gitroot"/. "$out/git/"
loader="$out/lib/gdk-pixbuf-2.0/2.10.0"
cp "$prefix"/lib/gdk-pixbuf-2.0/2.10.0/loaders/{libpixbufloader-png,pixbufloader_svg}.dll "$loader/loaders/"
cat >"$loader/loaders.cache" <<'CACHE'
"lib/gdk-pixbuf-2.0/2.10.0/loaders/libpixbufloader-png.dll"
"png" 5 "gdk-pixbuf" "PNG" "LGPL"
"image/png" ""
"png" ""
"\211PNG\r\n\032\n" "" 100

"lib/gdk-pixbuf-2.0/2.10.0/loaders/pixbufloader_svg.dll"
"svg" 6 "gdk-pixbuf" "Scalable Vector Graphics" "LGPL"
"image/svg+xml" "image/svg" ""
"svg" "svgz" ""
" <svg" "*    " 100
" <!DOCTYPE svg" "*             " 100

CACHE
shopt -s nocaseglob
copy_imports() {
    local dep match
    while read -r dep; do
        match=("$prefix"/bin/$dep)
        if [[ -f ${match[0]} && ! -f "$out/bin/${match[0]##*/}" ]]; then
            cp "${match[0]}" "$out/bin/"
            copy_imports "${match[0]}"
        fi
    done < <(objdump -p "$1" | awk '/DLL Name:/{print $3}')
}
for file in "$out/bin/git-gui.exe" "$loader"/loaders/*.dll; do copy_imports "$file"; done
cat > "$out/Git GUI.bat" <<'BAT'
@echo off
set "GIT_GUI_GIT=%~dp0git\cmd\git.exe"
set "GIT_EXEC_PATH=%~dp0git\ucrt64\libexec\git-core"
set "GIT_TEMPLATE_DIR=%~dp0git\ucrt64\share\git-core\templates"
set "GIT_SSL_CAINFO=%~dp0git\ucrt64\etc\ssl\certs\ca-bundle.crt"
set "GTK_DATA_PREFIX=%~dp0"
set "GTK_EXE_PREFIX=%~dp0"
set "GSETTINGS_SCHEMA_DIR=%~dp0share\glib-2.0\schemas"
set "GDK_PIXBUF_MODULEDIR=%~dp0lib\gdk-pixbuf-2.0\2.10.0\loaders"
set "GDK_PIXBUF_MODULE_FILE=%~dp0lib\gdk-pixbuf-2.0\2.10.0\loaders.cache"
set "XDG_DATA_DIRS=%~dp0share;%~dp0git\ucrt64\share"
set "PATH=%~dp0bin;%~dp0git\cmd;%~dp0git\ucrt64\bin;%PATH%"
start "" "%~dp0bin\git-gui.exe" %*
BAT
cat > "$out/README.txt" <<'TXT'
Git GUI 1.0.0 — Windows x64
Giải nén toàn bộ thư mục, chạy Git GUI.bat. App sử dụng bản Git MinGit đi kèm trong git\.
Giữ nguyên các thư mục bin, git, lib và share.
Thư viện GTK 3 đi kèm lấy từ https://repo.msys2.org/mingw/ucrt64/
Git đi kèm là MinGit 2.56.1 x64. GPL-2.0 ở git\LICENSE.txt; giấy phép thư viện ở git\ucrt64\share\licenses và share\licenses.
Mã nguồn và thông tin phát hành MinGit: https://github.com/git-for-windows/git/releases/tag/v2.56.1.windows.1
TXT
7zz a -tzip -mx=5 output/git-gui-windows-x64.zip "$out"
