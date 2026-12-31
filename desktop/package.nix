# ============================================================================
# CHỨC NĂNG CỦA FILE:
#   Công thức đóng gói ứng dụng Git GUI Desktop bằng hệ thống Nix trên Linux.
#   Hãy hình dung file này giống như một "công thức nấu ăn tự động và chuẩn xác tuyệt đối":
#   nó chỉ rõ cần những nguyên liệu nào (mã nguồn Rust/Tauri, PHP 8.3, Git, GitHub CLI `gh`,
#   Zenity, mã nguồn backend/frontend), cách lắp ráp chúng thành một gói ứng dụng hoàn chỉnh,
#   tạo biểu tượng ngoài menu ứng dụng Linux, và tự chạy kiểm tra chất lượng sau khi đóng gói.
#
# LIÊN KẾT / GỌI ĐẾN ĐÂU:
#   - Thường được gọi từ `flake.nix` hoặc lệnh `nix build` với tham số `{ pkgs }`.
#   - Biên dịch phần vỏ Desktop từ thư mục `../src-tauri` (Rust + Tauri + GTK3 + WebKitGTK).
#   - Đóng gói mã nguồn từ `../backend`, `../frontend`, `../desktop/router.php`, `../composer.json`.
#   - Khi kiểm tra sau cài đặt (`installCheckPhase`), gọi trực tiếp các class PHP thật:
#     `\App\GitHub\Forks\CreateFork`, `\App\Git\GitLocator`, `\App\GitHub\Api\GitHubCliClient`.
#
# CÁCH HOẠT ĐỘNG TỔNG QUAN:
#   - Bước 1 (`native`): Biên dịch mã Rust trong `src-tauri` ra file thực thi `git-gui-desktop`.
#   - Bước 2 (`appSource`): Lọc lấy đúng các thư mục/file mã nguồn cần thiết của ứng dụng web/PHP.
#   - Bước 3 (`installPhase`): Xếp toàn bộ mã nguồn, cài thư viện Composer, chép `git-gui-desktop`,
#             tạo liên kết tới PHP/Git/gh/Zenity, cấu hình `php.ini`, cài icon và giấy phép.
#   - Bước 4 (`postFixup`): Tạo lệnh khởi chạy `$out/bin/git-gui` được bọc môi trường GTK/SSL/PATH chuẩn.
#   - Bước 5 (`installCheckPhase`): Tự động kiểm thử gói vừa tạo (ưu tiên git/gh của máy người dùng,
#             rơi về bản nhúng khi máy chưa cài, kiểm tra đủ file frontend và file `.desktop`).
# ============================================================================
{ pkgs }:
let
  inherit (pkgs) lib;
  version = "0.1.0";
  php = pkgs.php83;

  # --------------------------------------------------------------------------
  # KHỐI `native`: Biên dịch phần ứng dụng cửa sổ Desktop viết bằng Rust/Tauri
  # - Chức năng: Xây dựng tệp chạy gốc `git-gui-desktop` dùng GTK3 và WebKitGTK 4.1.
  # - Đầu vào / Đầu ra: Đọc `../src-tauri` (Cargo.toml, Cargo.lock, src, icons...);
  #                     trả về gói derivation chứa `$out/bin/git-gui-desktop`.
  # - Gọi đến đâu: `pkgs.rustPlatform.buildRustPackage`, `pkgs.pkg-config`, `pkgs.gtk3`, `pkgs.webkitgtk_4_1`.
  # - Cách hoạt động: Dùng `lib.fileset.toSource` để chỉ đưa đúng các file cần thiết vào vùng build
  #                   (tránh build lại khi file không liên quan thay đổi), khóa phiên bản crate theo `Cargo.lock`.
  # --------------------------------------------------------------------------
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

  # --------------------------------------------------------------------------
  # KHỐI `appSource`: Chọn lọc mã nguồn PHP/Frontend sạch sẽ để đóng gói
  # - Chức năng: Chỉ gom đúng các file cần chạy ứng dụng (loại bỏ test, git metadata, thư mục build tạm).
  # - Đầu vào / Đầu ra: Lấy từ thư mục gốc dự án (`../.`); trả về nguồn đã lọc cho `mkDerivation`.
  # - Gọi đến đâu: `lib.fileset.toSource`, `lib.fileset.unions`.
  # - Cách hoạt động: Gộp rõ từng thư mục/file: `backend/src`, `backend/config`, `backend/router.php`,
  #                   `frontend/public`, `frontend/views`, `desktop/router.php`, `composer.json`, `composer.lock`, `LICENSE`.
  # --------------------------------------------------------------------------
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
# ----------------------------------------------------------------------------
# KHỐI CHÍNH `pkgs.stdenvNoCC.mkDerivation`: Đóng gói hoàn chỉnh ứng dụng `git-gui`
# - Chức năng: Kết hợp tệp chạy Rust (`native`), mã nguồn PHP/Frontend (`appSource`),
#              môi trường chạy (PHP 8.3, Git, gh, Zenity) và mục menu Desktop thành gói cuối cùng.
# - Đầu vào / Đầu ra: Nhận `appSource`, `native`, các gói phụ thuộc từ `pkgs`;
#                     xuất ra thư mục `$out` gồm `bin/git-gui`, `libexec/git-gui/...`, `share/...`.
# - Gọi đến đâu: `composer`, `makeWrapper`, `wrapGAppsHook3`, `copyDesktopItems`, `makeDesktopItem`.
# - Cách hoạt động: Bỏ qua bước configure/build C truyền thống (`dontConfigure`, `dontBuild`),
#                   tắt tự động wrap GTK mặc định (`dontWrapGApps`) để tự chủ động bọc ở `postFixup`,
#                   rồi thực thi lần lượt `installPhase` -> `postFixup` -> `installCheckPhase`.
# ----------------------------------------------------------------------------
pkgs.stdenvNoCC.mkDerivation {
  pname = "git-gui";
  inherit version;
  src = appSource;
  nativeBuildInputs = [ pkgs.php83Packages.composer pkgs.makeWrapper pkgs.wrapGAppsHook3 pkgs.copyDesktopItems ];
  buildInputs = [ pkgs.gtk3 pkgs.glib-networking pkgs.gsettings-desktop-schemas ];
  # Tự tay gọi `makeWrapper` ở `postFixup` kèm `gappsWrapperArgs` để kiểm soát chính xác PATH và SSL.
  dontWrapGApps = true;
  dontConfigure = true;
  dontBuild = true;

  # Tạo file `.desktop` chuẩn Linux để Git GUI xuất hiện trong trình khởi chạy ứng dụng (Application Launcher).
  desktopItems = [ (pkgs.makeDesktopItem {
    name = "git-gui";
    desktopName = "Git GUI";
    exec = "git-gui";
    icon = "git-gui";
    categories = [ "Development" "RevisionControl" ];
    comment = "Git repositories and GitHub in a desktop window";
  }) ];

  # --------------------------------------------------------------------------
  # GIAI ĐOẠN `installPhase`: Sắp xếp cấu trúc thư mục cài đặt trong `$out`
  # - Chức năng: Copy mã nguồn, cài autoload Composer tối ưu, đặt file chạy Desktop,
  #              tạo symlink tới PHP/Git/gh/Zenity, tăng giới hạn bộ nhớ/upload trong `php.ini`,
  #              và cài biểu tượng + giấy phép sử dụng.
  # - Đầu vào / Đầu ra: Tạo cây thư mục `$out/libexec/git-gui/{app,runtime,...}`, `$out/bin`, `$out/share`.
  # - Gọi đến đâu: `composer install`, `cp`, `ln -s`, `install`.
  # - Cách hoạt động:
  #   Bước 1: Tạo các thư mục đích và chép mã nguồn app; mở quyền ghi (`chmod u+w`) để Composer tạo `vendor/`.
  #   Bước 2: Chạy `composer install --no-dev --optimize-autoloader` để tạo bản sản phẩm gọn nhẹ, không có gói test.
  #   Bước 3: Chép binary `git-gui-desktop` và gắn symlink tới `php`, `git`, `gh`, `zenity` trong Nix store.
  #   Bước 4: Tạo bản `php.ini` riêng và nối thêm cấu hình `post_max_size`, `upload_max_filesize`, `memory_limit`.
  #   Bước 5: Cài icon ứng dụng vào `hicolor/32x32/apps` và file `LICENSE`.
  # --------------------------------------------------------------------------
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

  # --------------------------------------------------------------------------
  # GIAI ĐOẠN `postFixup`: Tạo script bọc (wrapper) khởi chạy ứng dụng `$out/bin/git-gui`
  # - Chức năng: Khi người dùng gõ `git-gui` hoặc bấm icon, wrapper sẽ nạp đủ biến môi trường GTK/WebKit,
  #              thêm công cụ dự phòng vào cuối PATH (`--suffix`), và thiết lập chứng chỉ SSL mặc định.
  # - Đầu vào / Đầu ra: Tạo file thực thi `$out/bin/git-gui` trỏ vào `$out/libexec/git-gui/git-gui-desktop`.
  # - Gọi đến đâu: `makeWrapper`, `gappsWrapperArgs`, `pkgs.cacert`, `pkgs.git`, `pkgs.gh`, `pkgs.zenity`, `pkgs.glib`.
  # - Cách hoạt động: Dùng `--suffix PATH` (không dùng `--prefix`) để nếu máy người dùng đã cài sẵn `git`/`gh`,
  #                   bản của người dùng vẫn được ưu tiên; chỉ rơi về bản Nix khi máy chưa cài.
  # --------------------------------------------------------------------------
  postFixup = ''
    makeWrapper "$out/libexec/git-gui/git-gui-desktop" "$out/bin/git-gui" \
      "''${gappsWrapperArgs[@]}" \
      --suffix PATH : ${lib.makeBinPath [ pkgs.git pkgs.gh pkgs.zenity pkgs.glib ]} \
      --set-default SSL_CERT_FILE ${pkgs.cacert}/etc/ssl/certs/ca-bundle.crt
  '';

  # --------------------------------------------------------------------------
  # GIAI ĐOẠN `installCheckPhase`: Tự động kiểm thử gói sau khi lắp ráp xong
  # - Chức năng: Xác minh gói tạo ra không bị thiếu thành phần nào và logic chọn `git`/`gh` hoạt động đúng.
  # - Đầu vào / Đầu ra: Chạy trực tiếp các file trong `$out`; nếu bất kỳ bước nào thất bại thì hủy bản build.
  # - Gọi đến đâu: `runtime/git/git`, `runtime/bin/gh`, `runtime/php`, `\App\GitHub\Forks\CreateFork`,
  #                `\App\Git\GitLocator`, `\App\GitHub\Api\GitHubCliClient`.
  # - Cách hoạt động:
  #   Bước 1: Chạy `--version` với `git` và `gh` nhúng để đảm bảo chúng chạy được.
  #   Bước 2: Chạy đoạn PHP kiểm tra autoload Composer, hàm `filter_var`, extension `curl`,
  #           và mô phỏng 2 tình huống: (1) máy có sẵn `git`/`gh` giả lập -> phải ưu tiên bản người dùng;
  #           (2) PATH trống không có `git`/`gh` -> phải tự động chuyển sang bản nhúng trong gói Nix.
  #   Bước 3: Kiểm tra sự tồn tại của các file JS frontend mẫu, file `.desktop` và lệnh `$out/bin/git-gui`.
  # --------------------------------------------------------------------------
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
        if (count(\App\Http\ApiController::ROUTES) !== 65
            || !class_exists(\App\CodeAnalysis\Export\BuildWebExportService::class)
            || !class_exists(\App\GitHub\Repository\ReadGitHubRepository::class)) exit(1);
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
            $cli = new \App\GitHub\Api\GitHubCliClient();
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
            $cliFallback = new \App\GitHub\Api\GitHubCliClient();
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
    test -f "$out/libexec/git-gui/app/frontend/public/git/state.js"
    test -f "$out/libexec/git-gui/app/frontend/public/github/auth/session.js"
    test -f "$out/libexec/git-gui/app/frontend/public/code-analysis/workspace/main.js"
    test -f "$out/libexec/git-gui/app/frontend/public/shared/icons/default_file.svg"
    test -f "$out/libexec/git-gui/app/frontend/views/machine/directories/browser.php"
    test -f "$out/share/applications/git-gui.desktop"
    test -x "$out/bin/git-gui"
    runHook postInstallCheck
  '';

  # Siêu dữ liệu mô tả gói cho hệ sinh thái Nix (mô tả, giấy phép MIT, chỉ hỗ trợ Linux, lệnh chính `git-gui`).
  meta = {
    description = "Desktop Git and GitHub GUI with a local PHP backend";
    license = lib.licenses.mit;
    platforms = lib.platforms.linux;
    mainProgram = "git-gui";
  };
}
