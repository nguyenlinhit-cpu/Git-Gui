#!/usr/bin/env bash
# ============================================================================
# CHỨC NĂNG CỦA FILE:
#   Kịch bản đóng gói ứng dụng Git GUI Desktop thành gói chạy độc lập (portable)
#   dạng nén `.tar.gz` dành cho máy tính Linux x86_64.
#   Thay vì bắt người dùng phải tự cài PHP, Git hay biên dịch Rust, script này gom
#   tất cả mọi thứ cần thiết (cửa sổ Tauri, PHP, tiện ích `filter.so` nếu cần,
#   Zenity, Git, mã nguồn backend/frontend và thư viện Composer) vào một tệp duy nhất.
#
# LIÊN KẾT / GỌI ĐẾN ĐÂU:
#   - Được người phát triển hoặc quy trình CI chạy trực tiếp qua lệnh:
#     `bash desktop/package-linux.sh` (bản chính thức) hoặc `bash desktop/package-linux.sh --debug`.
#   - Gọi tới:
#     + `cargo build` để biên dịch dự án Rust/Tauri trong `src-tauri/Cargo.toml`.
#     + `php` (hoặc biến môi trường `PHP_EXECUTABLE`) để kiểm tra phiên bản >= 8.2 và lấy các extension validation/HTTPS.
#     + `zenity` và `git` cài sẵn trên máy build để nhúng vào gói.
#     + `composer install` để cài thư viện PHP ở chế độ sản phẩm (`--no-dev`).
#     + `tar` để nén toàn bộ thành `dist/git-gui-linux-x86_64.tar.gz`.
#
# CÁCH HOẠT ĐỘNG TỔNG QUAN:
#   - Bước 1: Kiểm tra hệ điều hành (phải là Linux x86_64) và đọc tùy chọn `--debug`.
#   - Bước 2: Xác minh máy build có PHP 8.2+ và chạy `cargo build` để tạo file chạy `git-gui-desktop`.
#   - Bước 3: Tạo thư mục làm việc tạm (tự động dọn sạch khi thoát script nhờ `trap`).
#   - Bước 4: Sao chép `git-gui-desktop`, `zenity`, `php` (kèm extension `filter.so` nếu PHP chưa tích hợp sẵn).
#   - Bước 5: Sao chép trọn bộ `git` (binary, `git-core`, templates) vào `runtime/git`.
#   - Bước 6: Sao chép mã nguồn `backend`, `frontend`, `desktop/router.php`, chạy `composer install`,
#             nén thành `.tar.gz` rồi chuyển vào thư mục `dist/` và in đường dẫn kết quả.
# ============================================================================

# Bật chế độ an toàn nghiêm ngặt: gặp lỗi là dừng ngay (-e), báo lỗi nếu biến chưa khai báo (-u),
# và bắt lỗi cả trong chuỗi ống dẫn pipe (-o pipefail).
set -euo pipefail

# ----------------------------------------------------------------------------
# PHẦN 1: XÁC ĐỊNH THƯ MỤC DỰ ÁN, KIỂM TRA NỀN TẢNG & THAM SỐ DÒNG LỆNH
# - Chức năng: Đảm bảo script chỉ chạy trên Linux 64-bit (x86_64) và chọn chế độ build (release/debug).
# - Đầu vào / Đầu ra: Tham số dòng lệnh tùy chọn `--debug`; thiết lập biến `project`, `build_profile`, `target_profile`.
# - Gọi đến đâu: `uname`, `dirname`, `pwd`.
# - Cách hoạt động:
#   Bước 1: Lấy đường dẫn tuyệt đối của thư mục gốc dự án (cha của thư mục `desktop/`).
#   Bước 2: Kiểm tra `uname -s` (Linux) và `uname -m` (x86_64); nếu sai thì báo lỗi và thoát mã 1.
#   Bước 3: Mặc định build `release`; nếu truyền đúng 1 tham số `--debug` thì chuyển sang `dev`/`debug`;
#           nếu truyền tham số lạ thì in hướng dẫn sử dụng và thoát mã 2.
# ----------------------------------------------------------------------------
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

# ----------------------------------------------------------------------------
# PHẦN 2: KIỂM TRA PHIÊN BẢN PHP VÀ BIÊN DỊCH ỨNG DỤNG DESKTOP RUST/TAURI
# - Chức năng: Xác nhận PHP >= 8.2 tồn tại trên máy build và biên dịch tệp thực thi `git-gui-desktop`.
# - Đầu vào / Đầu ra: Biến môi trường tùy chọn `PHP_EXECUTABLE`; sinh ra binary tại
#                     `src-tauri/target/<target_profile>/git-gui-desktop`.
# - Gọi đến đâu: `php` (với `-n` để bỏ qua cấu hình ini bên ngoài), `cargo build --locked`.
# - Cách hoạt động:
#   Bước 1: Tìm đường dẫn đầy đủ của `php` (ưu tiên `PHP_EXECUTABLE` nếu được đặt).
#   Bước 2: Chạy đoạn lệnh PHP kiểm tra `PHP_VERSION_ID >= 80200` (tức PHP 8.2.0 trở lên).
#   Bước 3: Gọi `cargo build --locked` để biên dịch vỏ Desktop đúng theo `Cargo.lock`.
# ----------------------------------------------------------------------------
php_binary=$(command -v -- "${PHP_EXECUTABLE:-php}")
"$php_binary" -n -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'
cargo build --locked --profile "$build_profile" \
    --manifest-path "$project/src-tauri/Cargo.toml" --target-dir "$project/src-tauri/target"

# ----------------------------------------------------------------------------
# PHẦN 3: TẠO THƯ MỤC TẠM ĐÓNG GÓI & NHÚNG BINARY DESKTOP, ZENITY, PHP
# - Chức năng: Dựng cây thư mục sạch trong vùng tạm và đưa các thành phần chạy cốt lõi vào.
# - Đầu vào / Đầu ra: Tạo thư mục tạm `$stage`, cấu trúc `$root/{app,runtime}`; tự động xóa `$stage` khi thoát.
# - Gọi đến đâu: `mktemp`, `trap`, `command -v zenity`, `install`, `php`.
# - Cách hoạt động:
#   Bước 1: Tạo thư mục tạm `dist/.desktop.XXXXXXXX` và đăng ký `trap` xóa sạch khi script kết thúc (kể cả khi lỗi).
#   Bước 2: Chép `zenity` (dùng để mở hộp thoại chọn thư mục trên Linux), `git-gui-desktop` và `php`.
#   Bước 3: Kiểm tra lại `runtime/php` đủ phiên bản 8.2+, tạo tệp `runtime/php.ini` mặc định.
#   Bước 4: Đóng gói các extension filter/ctype/curl/openssl còn thiếu và kiểm tra runtime với ini riêng.
# ----------------------------------------------------------------------------
output="$project/dist"
mkdir -p "$output"
stage=$(mktemp -d "$output/.desktop.XXXXXXXX")
# Đảm bảo thư mục tạm luôn được dọn dẹp khi script thoát (dù thành công hay bị ngắt giữa chừng).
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
# PHP chạy với ini riêng nên phải mang theo các extension cho validation và HTTPS.
for extension in filter ctype curl openssl; do
    if "$root/runtime/php" -n -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$extension"; then
        continue
    fi
    extension_source=$(php -r '
        $name = $argv[1] . ".so";
        $candidate = rtrim(ini_get("extension_dir"), "/") . "/" . $name;
        if (is_file($candidate)) {
            echo $candidate;
            exit;
        }
        $files = array_filter(array_merge([php_ini_loaded_file()], explode(",", php_ini_scanned_files() ?: "")));
        foreach ($files as $file) {
            $contents = file_get_contents(trim($file));
            preg_match_all("~^extension\\s*=\\s*\"?(/[^\"\\r\\n]+)\"?\\s*$~m", $contents, $matches);
            foreach ($matches[1] as $path) {
                $path = trim($path);
                if (basename($path) === $name && is_file($path)) {
                    echo $path;
                    exit;
                }
            }
        }
    ' "$extension")
    if [[ ! -f "$extension_source" ]]; then
        printf 'Không tìm thấy PHP extension cần đóng gói: %s\n' "$extension" >&2
        exit 1
    fi
    cp "$extension_source" "$root/runtime/$extension.so"
    printf 'extension=%s.so\n' "$extension" >> "$root/runtime/php.ini"
done
printf '%s\n' 'post_max_size = 40M' 'upload_max_filesize = 40M' 'memory_limit = 256M' >> "$root/runtime/php.ini"
PHP_INI_SCAN_DIR= "$root/runtime/php" -d "extension_dir=$root/runtime" -c "$root/runtime/php.ini" \
    -r 'exit(function_exists("filter_var") && function_exists("ctype_digit") && extension_loaded("curl") && extension_loaded("openssl") ? 0 : 1);'

# ----------------------------------------------------------------------------
# PHẦN 4: NHÚNG PORTABLE GIT VÀO THƯ MỤC `runtime/git`
# - Chức năng: Chép tệp thực thi Git cùng thư mục lệnh phụ (`git-core`) và template để ứng dụng
#              vẫn chạy được ngay cả trên máy Linux chưa cài Git.
# - Đầu vào / Đầu ra: Lấy từ Git của hệ thống build; xuất sang `$root/runtime/git/`.
# - Gọi đến đâu: `command -v git`, `git --exec-path`, `cp -L` / `cp -RL` (giải tham chiếu symlink).
# - Cách hoạt động:
#   Bước 1: Tìm binary `git`, đường dẫn `libexec/git-core` và thư mục gốc cài đặt `git_prefix`.
#   Bước 2: Sao chép file thật (dùng `-L` để không tạo symlink gãy khi sang máy khác) và mở quyền ghi cho chủ sở hữu.
# ----------------------------------------------------------------------------
git_binary=$(command -v git)
git_exec_path=$(git --exec-path)
git_prefix=$(dirname "$(dirname "$git_exec_path")")
mkdir -p "$root/runtime/git/libexec" "$root/runtime/git/share"
cp -L "$git_binary" "$root/runtime/git/git"
cp -RL "$git_exec_path" "$root/runtime/git/libexec/git-core"
cp -RL "$git_prefix/share/git-core" "$root/runtime/git/share/git-core"
chmod -R u+w "$root/runtime/git"

# ----------------------------------------------------------------------------
# PHẦN 5: CHÉP MÃ NGUỒN ỨNG DỤNG, CÀI COMPOSER & NÉN FILE `.tar.gz`
# - Chức năng: Đưa mã nguồn backend/frontend/router vào `app/`, cài thư viện PHP bản sản phẩm,
#              nén toàn bộ thành `dist/git-gui-linux-x86_64.tar.gz`.
# - Đầu vào / Đầu ra: Đọc từ `$project/{backend,frontend,desktop,composer.*,LICENSE}`;
#                     tạo ra `$output/git-gui-linux-x86_64.tar.gz` và in đường dẫn ra màn hình.
# - Gọi đến đâu: `cp`, `composer install`, `tar`, `mv`.
# - Cách hoạt động:
#   Bước 1: Chép mã nguồn PHP, giao diện web, router desktop, file composer và LICENSE vào đúng vị trí.
#   Bước 2: Chạy `composer install --no-dev --optimize-autoloader` để sinh `vendor/` gọn nhẹ và tải class nhanh.
#   Bước 3: Nén toàn bộ thư mục gói vào file tạm trong `$stage`, rồi di chuyển nguyên khối (`mv`) sang `dist/`
#           để tránh để lại file `.tar.gz` lỗi/nửa vời nếu quá trình nén bị gián đoạn.
# ----------------------------------------------------------------------------
cp -R "$project/backend/src" "$project/backend/config" "$project/backend/router.php" "$root/app/backend/"
cp -R "$project/frontend" "$root/app/"
cp "$project/desktop/router.php" "$root/app/desktop/"
cp "$project/composer.json" "$project/composer.lock" "$root/app/"
cp "$project/LICENSE" "$root/"
composer install --working-dir="$root/app" --no-dev --no-interaction --no-progress --optimize-autoloader
tar -C "$stage" -czf "$stage/$package.tar.gz" "$package"
mv -- "$stage/$package.tar.gz" "$output/$package.tar.gz"
printf '%s\n' "$output/$package.tar.gz"
