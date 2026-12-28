# ============================================================================
# CHỨC NĂNG CỦA FILE:
#   Kịch bản PowerShell đóng gói ứng dụng Git GUI Desktop cho hệ điều hành Windows (64-bit).
#   Nó tạo ra một thư mục chạy độc lập (portable) và một tệp nén `.zip` chứa đầy đủ:
#   file chạy cửa sổ `git-gui-desktop.exe`, bộ chạy PHP (kèm DLL/extension),
#   bộ chạy Portable Git (không cần máy người dùng cài sẵn Git), cùng mã nguồn ứng dụng.
#
# LIÊN KẾT / GỌI ĐẾN ĐÂU:
#   - Được chạy trực tiếp từ PowerShell hoặc được gọi tự động từ `desktop/build-installer.ps1`
#     khi cần dựng thư mục nguồn trước khi tạo bộ cài đặt `.exe`.
#   - Gọi tới:
#     + `robocopy` (công cụ sao chép thư mục tốc độ cao của Windows) trong hàm `Copy-Tree`.
#     + `php` (hoặc `PHP_EXECUTABLE`) để kiểm tra phiên bản >= 8.2.
#     + `git --exec-path` để tìm thư mục cài đặt Git for Windows làm nguồn nhúng.
#     + `cargo build` để biên dịch dự án Rust/Tauri trong `src-tauri\Cargo.toml`.
#     + `composer install` để cài thư viện PHP bản sản phẩm (`--no-dev`).
#     + `Compress-Archive` để nén thư mục kết quả thành `output\git-gui-windows-x86_64.zip`.
#
# CÁCH HOẠT ĐỘNG TỔNG QUAN:
#   - Bước 1: Kiểm tra đang chạy trên Windows và không có cửa sổ `git-gui-desktop` nào đang mở (tránh khóa file).
#   - Bước 2: Kiểm tra PHP 8.2+ và xác định cấu trúc thư mục cài đặt Git for Windows trên máy build.
#   - Bước 3: Biên dịch tệp `git-gui-desktop.exe` bằng `cargo build` (release hoặc debug nếu bật `-DebugBuild`).
#   - Bước 4: Dọn sạch thư mục đích `output\git-gui-windows-x86_64`, rồi sao chép file `.exe`, toàn bộ thư mục PHP
#             và các thành phần cần thiết của Portable Git (bỏ tài liệu/man/gitk cho nhẹ).
#   - Bước 5: Chạy thử `runtime\git\cmd\git.exe --version` trong môi trường giả lập KHÔNG có Git trong PATH
#             để chắc chắn Git nhúng tự chạy độc lập được.
#   - Bước 6: Chép mã nguồn `backend`, `frontend`, `desktop/router.php`, chạy `composer install` và nén `.zip`.
# ============================================================================
param(
    [switch]$DebugBuild
)

# Dừng ngay toàn bộ script nếu bất kỳ lệnh PowerShell nào gặp lỗi.
$ErrorActionPreference = "Stop"

# ----------------------------------------------------------------------------
# PHẦN 1: KIỂM TRA MÔI TRƯỜNG WINDOWS VÀ TIẾN TRÌNH ĐANG CHẠY
# - Chức năng: Chặn chạy nhầm trên hệ điều hành khác và cảnh báo nếu ứng dụng đang mở
#              (vì Windows không cho ghi đè file `.exe` đang chạy).
# - Đầu vào / Đầu ra: Tham số `-DebugBuild` (tùy chọn); thiết lập `$project` (thư mục gốc dự án).
# - Gọi đến đâu: `Split-Path`, `Get-Process`.
# - Cách hoạt động: Kiểm tra `$env:OS` phải là `Windows_NT` và đảm bảo không có tiến trình `git-gui-desktop`.
# ----------------------------------------------------------------------------
$project = Split-Path -Parent $PSScriptRoot
if ($env:OS -ne "Windows_NT") {
    throw "Goi nay can build tren Windows."
}
if (Get-Process git-gui-desktop -ErrorAction SilentlyContinue) {
    throw "Hay dong cua so Git GUI dang mo truoc khi dong goi lai."
}

# ----------------------------------------------------------------------------
# HÀM `Copy-Tree`: Sao chép nguyên cây thư mục bằng công cụ `robocopy` của Windows
# - Chức năng: Sao chép nhanh, ổn định toàn bộ thư mục con và tệp tin (kể cả đường dẫn dài),
#              hỗ trợ loại trừ một số thư mục không cần thiết để giảm dung lượng gói.
# - Đầu vào / Đầu ra:
#     + `$Source`: Đường dẫn thư mục nguồn.
#     + `$Dest`: Đường dẫn thư mục đích (tự tạo nếu chưa tồn tại).
#     + `$ExcludeDirs`: Mảng tên thư mục cần bỏ qua (mặc định rỗng).
#     + Đầu ra: Không trả giá trị; ném ngoại lệ nếu `robocopy` báo lỗi nghiêm trọng (exit code >= 8).
# - Gọi đến đâu: `New-Item`, lệnh hệ thống `robocopy`.
# - Cách hoạt động:
#   Bước 1: Tạo sẵn thư mục đích `$Dest`.
#   Bước 2: Lắp danh sách cờ `robocopy`: `/E` (chép cả thư mục rỗng), tắt bớt log dài dòng (`/NFL /NDL /NJH /NJS /NP`),
#           thử lại tối đa 1 lần cách nhau 1 giây (`/R:1 /W:1`); nếu có `$ExcludeDirs` thì thêm `/XD`.
#   Bước 3: Chạy `robocopy`. Lưu ý quy ước đặc biệt của `robocopy`: mã thoát 0..7 đều là thành công,
#           từ 8 trở lên mới là lỗi thật sự -> kiểm tra `>= 8`, sau đó đặt lại `$global:LASTEXITCODE = 0`.
# ----------------------------------------------------------------------------
function Copy-Tree {
    param(
        [string]$Source,
        [string]$Dest,
        [string[]]$ExcludeDirs = @()
    )
    New-Item -ItemType Directory -Force -Path $Dest | Out-Null
    $roboArgs = @($Source, $Dest, "/E", "/NFL", "/NDL", "/NJH", "/NJS", "/NP", "/R:1", "/W:1")
    if ($ExcludeDirs.Count -gt 0) {
        $roboArgs += "/XD"
        $roboArgs += $ExcludeDirs
    }
    & robocopy @roboArgs | Out-Null
    # Theo tài liệu Microsoft, robocopy chỉ thực sự lỗi khi mã thoát >= 8 (0..7 là các mức sao chép thành công).
    if ($LASTEXITCODE -ge 8) {
        throw "robocopy that bai ($LASTEXITCODE): $Source -> $Dest"
    }
    $global:LASTEXITCODE = 0
}

# ----------------------------------------------------------------------------
# PHẦN 2: CHỌN CHẾ ĐỘ BUILD, KIỂM TRA PHP 8.2+ VÀ XÁC ĐỊNH NGUỒN GIT FOR WINDOWS
# - Chức năng: Xác định cấu hình Cargo (`release`/`dev`), kiểm tra bộ PHP và dò ra thư mục gốc
#              của Git for Windows (cùng biến thể kiến trúc `ucrt64` hoặc `mingw64`) để chép vào gói.
# - Đầu vào / Đầu ra: Biến môi trường tùy chọn `$env:PHP_EXECUTABLE`; sinh ra `$phpDir`, `$gitRoot`, `$gitVariantDir`.
# - Gọi đến đâu: `Get-Command`, `php`, `git --exec-path`.
# - Cách hoạt động:
#   Bước 1: Nếu bật `-DebugBuild` thì dùng profile `dev`/`debug`, ngược lại dùng `release`.
#   Bước 2: Tìm `php.exe` và chạy kiểm tra `PHP_VERSION_ID >= 80200`.
#   Bước 3: Gọi `git --exec-path` (thường có dạng `...\mingw64\libexec\git-core`), lần ngược lên 2 cấp
#           để lấy thư mục biến thể (`mingw64`/`ucrt64`) và lên thêm 1 cấp để lấy thư mục gốc Git (`$gitRoot`),
#           rồi xác nhận có file `cmd\git.exe`.
# ----------------------------------------------------------------------------
$buildProfile = if ($DebugBuild) { "dev" } else { "release" }
$targetProfile = if ($DebugBuild) { "debug" } else { "release" }

$phpCmd = if ($env:PHP_EXECUTABLE) { $env:PHP_EXECUTABLE } else { "php" }
$phpBinary = (Get-Command $phpCmd -ErrorAction Stop).Source
& $phpBinary -n -r "exit(PHP_VERSION_ID >= 80200 ? 0 : 1);"
if ($LASTEXITCODE -ne 0) {
    throw "Can PHP 8.2 tro len. Hien tai: $phpBinary"
}
$phpDir = Split-Path -Parent $phpBinary

# Tim Git for Windows de nhung Portable Git
$gitExe = (Get-Command git -ErrorAction Stop | Select-Object -First 1).Source
$gitExecPath = (& $gitExe --exec-path).Trim().Replace("/", "\")
if ($LASTEXITCODE -ne 0 -or -not (Test-Path $gitExecPath)) {
    throw "Khong xac dinh duoc git --exec-path tu: $gitExe"
}
# Lần ngược từ `<gitRoot>\<variant>\libexec\git-core` lên thư mục biến thể và thư mục gốc cài Git.
$gitVariantDir = Split-Path -Parent (Split-Path -Parent $gitExecPath)
$gitVariantName = Split-Path -Leaf $gitVariantDir
$gitRoot = Split-Path -Parent $gitVariantDir
if (-not (Test-Path (Join-Path $gitRoot "cmd\git.exe"))) {
    throw "Khong tim thay cmd\git.exe trong $gitRoot"
}

# ----------------------------------------------------------------------------
# PHẦN 3: BIÊN DỊCH FILE CHẠY DESKTOP `git-gui-desktop.exe` BẰNG CARGO
# - Chức năng: Biên dịch phần ứng dụng cửa sổ viết bằng Rust/Tauri.
# - Đầu vào / Đầu ra: Đọc `src-tauri\Cargo.toml`; xuất file `src-tauri\target\<targetProfile>\git-gui-desktop.exe`.
# - Gọi đến đâu: `cargo build`.
# - Cách hoạt động: Gọi `cargo build` theo profile đã chọn; nếu mã thoát khác 0 thì dừng script ngay.
# ----------------------------------------------------------------------------
Write-Host "Building git-gui-desktop.exe ($buildProfile)..."
cargo build --profile $buildProfile `
    --manifest-path "$project\src-tauri\Cargo.toml" `
    --target-dir "$project\src-tauri\target"
if ($LASTEXITCODE -ne 0) {
    throw "cargo build that bai."
}

# ----------------------------------------------------------------------------
# PHẦN 4: DỌN THƯ MỤC ĐÍCH, CHÉP FILE CHẠY, PHP VÀ PORTABLE GIT
# - Chức năng: Xây dựng thư mục đóng gói sạch `output\git-gui-windows-x86_64` gồm đầy đủ runtime.
# - Đầu vào / Đầu ra: Xóa bản cũ (nếu có), tạo cây thư mục mới chứa `git-gui-desktop.exe`,
#                     `runtime\php` và `runtime\git`.
# - Gọi đến đâu: `Remove-Item`, `New-Item`, `Copy-Item`, `Copy-Tree`.
# - Cách hoạt động:
#   Bước 1: Xóa thư mục gói cũ và file `.zip` cũ để tránh sót tệp thừa từ lần build trước.
#   Bước 2: Chép `git-gui-desktop.exe` và toàn bộ thư mục PHP (để giữ nguyên mọi file `.dll` và thư mục `ext`).
#   Bước 3: Tạo `runtime\php\php.ini` cơ bản nếu máy build chưa có sẵn file `php.ini`.
#   Bước 4: Chép các thành phần cốt lõi của Git for Windows (`cmd`, `etc`, thư mục `mingw64`/`ucrt64`
#           nhưng loại trừ tài liệu, bản dịch, `tcl/tk`, `gitk` cho nhẹ, cùng `usr\bin`, `usr\ssl`, `LICENSE.txt`).
# ----------------------------------------------------------------------------
$output = Join-Path $project "output"
$packageName = "git-gui-windows-x86_64"
$root = Join-Path $output $packageName
$zipPath = Join-Path $output "$packageName.zip"

if (Test-Path $root) { Remove-Item -Recurse -Force $root }
if (Test-Path $zipPath) { Remove-Item -Force $zipPath }

New-Item -ItemType Directory -Force -Path `
    (Join-Path $root "app\backend"), `
    (Join-Path $root "app\desktop"), `
    (Join-Path $root "runtime\php"), `
    (Join-Path $root "runtime\git") | Out-Null

$exeSource = Join-Path $project "src-tauri\target\$targetProfile\git-gui-desktop.exe"
Copy-Item -Force $exeSource (Join-Path $root "git-gui-desktop.exe")

# Copy full PHP directory so DLLs and extensions work standalone on Windows.
Copy-Tree -Source $phpDir -Dest (Join-Path $root "runtime\php")
$phpIni = Join-Path $root "runtime\php\php.ini"
if (-not (Test-Path $phpIni)) {
    "; Runtime PHP cua Git GUI" | Set-Content -Encoding UTF8 $phpIni
}

# Copy Portable Git (cmd, etc, ucrt64/mingw64, usr\bin, usr\ssl)
Write-Host "Dang nhung Portable Git ($gitVariantName) tu $gitRoot..."
$bundledGitRoot = Join-Path $root "runtime\git"
Copy-Tree -Source (Join-Path $gitRoot "cmd") -Dest (Join-Path $bundledGitRoot "cmd")
if (Test-Path (Join-Path $gitRoot "etc")) {
    Copy-Tree -Source (Join-Path $gitRoot "etc") -Dest (Join-Path $bundledGitRoot "etc")
}
Copy-Tree -Source $gitVariantDir -Dest (Join-Path $bundledGitRoot $gitVariantName) `
    -ExcludeDirs @("doc", "man", "info", "gtk-doc", "locale", "tcl8.6", "tk8.6", "git-gui", "gitk")
if (Test-Path (Join-Path $gitRoot "usr\bin")) {
    Copy-Tree -Source (Join-Path $gitRoot "usr\bin") -Dest (Join-Path $bundledGitRoot "usr\bin")
}
if (Test-Path (Join-Path $gitRoot "usr\ssl")) {
    Copy-Tree -Source (Join-Path $gitRoot "usr\ssl") -Dest (Join-Path $bundledGitRoot "usr\ssl")
}
if (Test-Path (Join-Path $gitRoot "LICENSE.txt")) {
    Copy-Item -Force (Join-Path $gitRoot "LICENSE.txt") (Join-Path $bundledGitRoot "LICENSE.txt")
}

# ----------------------------------------------------------------------------
# PHẦN 5: KIỂM TRA CHẠY THỬ PORTABLE GIT KHI KHÔNG CÓ GIT TRONG PATH
# - Chức năng: Mô phỏng máy tính người dùng chưa hề cài Git để kiểm chứng bản Git nhúng hoạt động tốt.
# - Đầu vào / Đầu ra: Tạm thay đổi `$env:PATH`, `$env:GIT_EXEC_PATH`, `$env:GIT_TEMPLATE_DIR`, chạy `git --version`,
#                     rồi khôi phục nguyên trạng các biến môi trường trong khối `finally`.
# - Gọi đến đâu: `runtime\git\cmd\git.exe --version`.
# - Cách hoạt động: Lưu giá trị môi trường cũ -> thu gọn `PATH` chỉ còn thư mục hệ thống Windows ->
#                   chạy Git nhúng -> báo lỗi nếu thất bại -> luôn khôi phục môi trường cũ dù thành công hay lỗi.
# ----------------------------------------------------------------------------
# Kiem tra nhanh Git nhung hoat dong khi PATH khong co Git
$bundledGitExe = Join-Path $bundledGitRoot "cmd\git.exe"
$oldPath = $env:PATH
$oldExec = $env:GIT_EXEC_PATH
$oldTpl = $env:GIT_TEMPLATE_DIR
try {
    $env:PATH = "$env:SystemRoot\System32;$env:SystemRoot"
    $env:GIT_EXEC_PATH = (Join-Path $bundledGitRoot "$gitVariantName\libexec\git-core").Replace("\", "/")
    $env:GIT_TEMPLATE_DIR = (Join-Path $bundledGitRoot "$gitVariantName\share\git-core\templates").Replace("\", "/")
    $ver = (& $bundledGitExe --version)
    if ($LASTEXITCODE -ne 0) {
        throw "Git nhung khong chay duoc."
    }
    Write-Host "Kiem tra Git nhung (khong co Git trong PATH): $ver" -ForegroundColor Green
} finally {
    # Luôn trả lại PATH và biến môi trường Git ban đầu để không làm hỏng các bước Composer/nén phía sau.
    $env:PATH = $oldPath
    if ($null -eq $oldExec) { Remove-Item Env:GIT_EXEC_PATH -ErrorAction SilentlyContinue } else { $env:GIT_EXEC_PATH = $oldExec }
    if ($null -eq $oldTpl) { Remove-Item Env:GIT_TEMPLATE_DIR -ErrorAction SilentlyContinue } else { $env:GIT_TEMPLATE_DIR = $oldTpl }
}

# ----------------------------------------------------------------------------
# PHẦN 6: CHÉP MÃ NGUỒN ỨNG DỤNG, CÀI COMPOSER & NÉN TỆP `.zip`
# - Chức năng: Hoàn thiện thư mục `app/` với mã nguồn và autoload Composer tối ưu, sau đó nén thành file `.zip`.
# - Đầu vào / Đầu ra: Đọc mã nguồn từ `$project`; tạo ra thư mục `$root` và tệp nén `$zipPath`, in dung lượng (MB).
# - Gọi đến đâu: `Copy-Item`, `composer install`, `Compress-Archive`.
# - Cách hoạt động:
#   Bước 1: Chép `backend`, `frontend`, `desktop\router.php`, `composer.json`, `composer.lock`, `LICENSE`.
#   Bước 2: Chạy `composer install --no-dev --optimize-autoloader` trong `$root\app`.
#   Bước 3: Nén thư mục `$root` thành `output\git-gui-windows-x86_64.zip` và thông báo hoàn tất.
# ----------------------------------------------------------------------------
Copy-Item -Recurse -Force (Join-Path $project "backend\src") (Join-Path $root "app\backend\src")
Copy-Item -Recurse -Force (Join-Path $project "backend\config") (Join-Path $root "app\backend\config")
Copy-Item -Force (Join-Path $project "backend\router.php") (Join-Path $root "app\backend\router.php")
Copy-Item -Recurse -Force (Join-Path $project "frontend") (Join-Path $root "app\frontend")
Copy-Item -Force (Join-Path $project "desktop\router.php") (Join-Path $root "app\desktop\router.php")
Copy-Item -Force (Join-Path $project "composer.json") (Join-Path $root "app\composer.json")
Copy-Item -Force (Join-Path $project "composer.lock") (Join-Path $root "app\composer.lock")
Copy-Item -Force (Join-Path $project "LICENSE") (Join-Path $root "LICENSE")

Write-Host "Installing production Composer autoload..."
composer install --working-dir="$root\app" --no-dev --no-interaction --no-progress --optimize-autoloader
if ($LASTEXITCODE -ne 0) {
    throw "composer install that bai."
}

Write-Host "Dang nen file zip (co the mat vai chuc giay)..."
Compress-Archive -Path $root -DestinationPath $zipPath -Force
$sizeMb = [math]::Round((Get-Item $zipPath).Length / 1MB, 1)
Write-Host "Da dong goi xong:" -ForegroundColor Green
Write-Host "  Folder: $root"
Write-Host "  Zip:    $zipPath ($sizeMb MB)"
