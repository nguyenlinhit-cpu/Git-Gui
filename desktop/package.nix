{ pkgs }:
let
  inherit (pkgs) lib;
  version = "0.1.0";
  php = pkgs.php83;
  native = pkgs.rustPlatform.buildRustPackage {
    pname = "git-gui-desktop";
    inherit version;
    src = lib.fileset.toSource {
      root = ../src-tauri;
      fileset = lib.fileset.unions [
        ../src-tauri/Cargo.toml
        ../src-tauri/Cargo.lock
        ../src-tauri/build.rs
        ../src-tauri/tauri.conf.json
        ../src-tauri/src
        ../src-tauri/icons
      ];
    };
    cargoLock.lockFile = ../src-tauri/Cargo.lock;
    nativeBuildInputs = [ pkgs.pkg-config ];
    buildInputs = [ pkgs.gtk3 pkgs.webkitgtk_4_1 ];
  };
  appSource = lib.fileset.toSource {
    root = ../.;
    fileset = lib.fileset.unions [
      ../backend/src
      ../backend/config
      ../backend/router.php
      ../frontend/public
      ../frontend/views
      ../desktop/router.php
      ../composer.json
      ../composer.lock
      ../LICENSE
    ];
  };
in
pkgs.stdenvNoCC.mkDerivation {
  pname = "git-gui";
  inherit version;
  src = appSource;
  nativeBuildInputs = [ pkgs.php83Packages.composer pkgs.makeWrapper pkgs.wrapGAppsHook3 pkgs.copyDesktopItems ];
  buildInputs = [ pkgs.gtk3 pkgs.glib-networking pkgs.gsettings-desktop-schemas ];
  dontWrapGApps = true;
  dontConfigure = true;
  dontBuild = true;
  desktopItems = [ (pkgs.makeDesktopItem {
    name = "git-gui";
    desktopName = "Git GUI";
    exec = "git-gui";
    icon = "git-gui";
    categories = [ "Development" "RevisionControl" ];
    comment = "Git repositories and GitHub in a desktop window";
  }) ];
  installPhase = ''
    runHook preInstall
    root="$out/libexec/git-gui"
    mkdir -p "$out/bin" "$root/app" "$root/runtime/bin" "$root/runtime/git"
    cp -r backend frontend desktop composer.json composer.lock "$root/app/"
    chmod -R u+w "$root/app"
    export COMPOSER_HOME="$TMPDIR/composer"
    composer install --working-dir="$root/app" --no-dev --no-plugins --no-scripts --no-interaction --no-progress --optimize-autoloader
    cp ${native}/bin/git-gui-desktop "$root/git-gui-desktop"
    ln -s ${php}/bin/php "$root/runtime/php"
    install -m 644 ${php}/lib/php.ini "$root/runtime/php.ini"
    cat >> "$root/runtime/php.ini" <<'INI'
    post_max_size = 40M
    upload_max_filesize = 40M
    memory_limit = 256M
    INI
    ln -s ${pkgs.git}/bin/git "$root/runtime/git/git"
    ln -s ${pkgs.gh}/bin/gh "$root/runtime/bin/gh"
    ln -s ${pkgs.zenity}/bin/zenity "$root/runtime/bin/zenity"
    install -Dm644 ${../src-tauri/icons/icon.png} "$out/share/icons/hicolor/32x32/apps/git-gui.png"
    install -Dm644 LICENSE "$out/share/licenses/git-gui/LICENSE"
    runHook postInstall
  '';
  postFixup = ''
    makeWrapper "$out/libexec/git-gui/git-gui-desktop" "$out/bin/git-gui" \
      "''${gappsWrapperArgs[@]}" \
      --suffix PATH : ${lib.makeBinPath [ pkgs.git pkgs.gh pkgs.zenity pkgs.glib ]} \
      --set-default SSL_CERT_FILE ${pkgs.cacert}/etc/ssl/certs/ca-bundle.crt
  '';
  doInstallCheck = true;
  installCheckPhase = ''
    runHook preInstallCheck
    "$out/libexec/git-gui/runtime/git/git" --version
    "$out/libexec/git-gui/runtime/bin/gh" --version
    PHP_INI_SCAN_DIR= "$out/libexec/git-gui/runtime/php" \
      -d extension_dir="$out/libexec/git-gui/runtime" \
      -c "$out/libexec/git-gui/runtime/php.ini" \
      -r '
        require $argv[1];
        if (!class_exists(\App\GitHub\Forks\CreateFork::class) || !function_exists("filter_var") || !extension_loaded("curl")) exit(1);
        $bundledGit = $argv[2];
        $bundledGh = $argv[3];
        $fakeDir = sys_get_temp_dir() . "/git-gui-nix-check-" . bin2hex(random_bytes(4));
        mkdir($fakeDir, 0700, true);
        file_put_contents($fakeDir . "/git", "#!/bin/sh\necho \"git version 2.99.0\"\n");
        file_put_contents($fakeDir . "/gh", "#!/bin/sh\necho \"gh version 2.99.0\"\n");
        chmod($fakeDir . "/git", 0700);
        chmod($fakeDir . "/gh", 0700);
        try {
            // 1. Máy người dùng có sẵn git & gh -> ưu tiên bản của người dùng.
            putenv("PATH=" . $fakeDir . ":" . dirname($bundledGit) . ":" . dirname($bundledGh));
            putenv("GIT_GUI_BUNDLED_GIT=" . $bundledGit);
            putenv("GIT_GUI_BUNDLED_GH=" . $bundledGh);
            $locator = new \App\Git\GitLocator(["bundled_git_path" => $bundledGit]);
            if ($locator->locate() !== "git" || $locator->version() !== "2.99.0") {
                fwrite(STDERR, "Expected user git in PATH to take precedence.\n");
                exit(1);
            }
            $cli = new \App\GitHub\GitHubCliClient();
            if ($cli->binaryPath() !== $fakeDir . "/gh") {
                fwrite(STDERR, "Expected user gh in PATH to take precedence, got: " . var_export($cli->binaryPath(), true) . "\n");
                exit(1);
            }

            // 2. Máy người dùng chưa có git & gh -> dùng bản nhúng bên trong gói Nix.
            putenv("PATH=/nonexistent");
            if ($locator->locate() !== $bundledGit) {
                fwrite(STDERR, "Expected fallback to bundled git.\n");
                exit(1);
            }
            $cliFallback = new \App\GitHub\GitHubCliClient();
            if ($cliFallback->binaryPath() !== $bundledGh) {
                fwrite(STDERR, "Expected fallback to bundled gh, got: " . var_export($cliFallback->binaryPath(), true) . "\n");
                exit(1);
            }
        } finally {
            @unlink($fakeDir . "/git");
            @unlink($fakeDir . "/gh");
            @rmdir($fakeDir);
        }
      ' \
      "$out/libexec/git-gui/app/vendor/autoload.php" \
      "$out/libexec/git-gui/runtime/git/git" \
      "$out/libexec/git-gui/runtime/bin/gh"
    test -f "$out/libexec/git-gui/app/frontend/public/github/forks/create-fork.js"
    test -f "$out/libexec/git-gui/app/frontend/public/github/discovery/find-github.js"
    test -f "$out/share/applications/git-gui.desktop"
    test -x "$out/bin/git-gui"
    runHook postInstallCheck
  '';
  meta = {
    description = "Desktop Git and GitHub GUI with a local PHP backend";
    license = lib.licenses.mit;
    platforms = lib.platforms.linux;
    mainProgram = "git-gui";
  };
}
