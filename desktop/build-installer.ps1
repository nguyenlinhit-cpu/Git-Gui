# ============================================================================
# CHỨC NĂNG CỦA FILE:
#   Kịch bản PowerShell tự động tạo bộ cài đặt Windows quen thuộc dạng `Next -> Next -> Finish`
#   (`output\Git-GUI-Setup-x86_64.exe`) bằng công cụ Inno Setup 6.
#   Nếu chưa có thư mục ứng dụng đã đóng gói (hoặc người dùng muốn build lại từ đầu với `-Rebuild`),
#   script này sẽ tự gọi `desktop\package-windows.ps1` trước rồi mới đóng gói thành file Setup `.exe`.
#
# LIÊN KẾT / GỌI ĐẾN ĐÂU:
#   - Được chạy trực tiếp từ PowerShell trên Windows, ví dụ:
#     `.\desktop\build-installer.ps1` hoặc `.\desktop\build-installer.ps1 -Rebuild`.
#   - Gọi tới:
#     + `desktop\package-windows.ps1` (khi cần tạo mới hoặc build lại thư mục nguồn).
#     + Trình biên dịch `ISCC.exe` của Inno Setup 6.
#     + Kịch bản cấu hình cài đặt `desktop\installer.iss`.
#
# CÁCH HOẠT ĐỘNG TỔNG QUAN:
#   - Bước 1: Xác định đường dẫn tuyệt đối của thư mục nguồn `$SourceDir` (mặc định `output\git-gui-windows-x86_64`).
#   - Bước 2: Nếu bật `-Rebuild` hoặc thư mục nguồn chưa tồn tại -> chạy `package-windows.ps1` để đóng gói trước.
#   - Bước 3: Kiểm tra đủ 3 tệp xương sống (`git-gui-desktop.exe`, `runtime\php\php.exe`, `runtime\git\cmd\git.exe`).
#   - Bước 4: Tự động dò tìm trình biên dịch `ISCC.exe` ở PATH và các vị trí cài đặt mặc định của Inno Setup 6.
#   - Bước 5: Chạy `ISCC.exe` truyền vào `/DSourceDir=...` cùng tệp `installer.iss` để sinh ra
#             `output\Git-GUI-Setup-x86_64.exe` và in dung lượng file kết quả.
# ============================================================================
param(
  [string]$SourceDir = "",
  [switch]$Rebuild
)

# Dừng script ngay lập tức nếu có bất kỳ lỗi nào xảy ra.
$ErrorActionPreference = "Stop"

# ----------------------------------------------------------------------------
# PHẦN 1: CHUẨN HÓA ĐƯỜNG DẪN THƯ MỤC NGUỒN & TỰ ĐỘNG BUILD LẠI KHI CẦN
# - Chức năng: Xác định nơi chứa bản portable Windows đầu vào; nếu chưa có hoặc có cờ `-Rebuild`
#              thì tự động chạy `package-windows.ps1` để tạo mới.
# - Đầu vào / Đầu ra: Tham số tùy chọn `-SourceDir`, `-Rebuild`; chuẩn hóa `$SourceDir` (bỏ dấu `\` cuối).
# - Gọi đến đâu: `powershell.exe` -> `desktop\package-windows.ps1`.
# - Cách hoạt động:
#   Bước 1: Nếu người dùng không truyền `-SourceDir`, dùng đường dẫn mặc định `output\git-gui-windows-x86_64`.
#   Bước 2: Chuyển thành đường dẫn đầy đủ (`GetFullPath`) và cắt bỏ dấu `\` ở cuối để tránh lỗi cú pháp khi truyền vào ISCC.
#   Bước 3: Nếu cần build lại hoặc thư mục chưa có -> chạy `package-windows.ps1` và kiểm tra `$LASTEXITCODE`.
# ----------------------------------------------------------------------------
$repoRoot = Split-Path -Parent $PSScriptRoot
if ([string]::IsNullOrWhiteSpace($SourceDir)) {
  $SourceDir = Join-Path $repoRoot "output\git-gui-windows-x86_64"
}
$SourceDir = [System.IO.Path]::GetFullPath($SourceDir).TrimEnd('\')

if ($Rebuild -or -not (Test-Path $SourceDir)) {
  Write-Host "Dang dong goi thu muc nguon bang package-windows.ps1..." -ForegroundColor Cyan
  & powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot "package-windows.ps1")
  if ($LASTEXITCODE -ne 0) { throw "package-windows.ps1 that bai (exit code $LASTEXITCODE)." }
  $SourceDir = [System.IO.Path]::GetFullPath((Join-Path $repoRoot "output\git-gui-windows-x86_64")).TrimEnd('\')
}

# ----------------------------------------------------------------------------
# PHẦN 2: KIỂM TRA CÁC TỆP BẮT BUỘC TRONG GÓI NGUỒN
# - Chức năng: Đảm bảo thư mục nguồn thực sự chứa đủ các tệp chạy cốt lõi trước khi mất công nén bộ cài.
# - Đầu vào / Đầu ra: Kiểm tra 3 đường dẫn tương đối trong `$SourceDir`; ném lỗi ngay nếu thiếu file nào.
# - Gọi đến đâu: `Join-Path`, `Test-Path`.
# - Cách hoạt động: Duyệt danh sách 3 tệp bắt buộc (ứng dụng Desktop, PHP nhúng, Git nhúng) và kiểm tra tồn tại.
# ----------------------------------------------------------------------------
$required = @(
  "git-gui-desktop.exe",
  "runtime\php\php.exe",
  "runtime\git\cmd\git.exe"
)
foreach ($rel in $required) {
  $full = Join-Path $SourceDir $rel
  if (-not (Test-Path $full)) {
    throw "Thieu file bat buoc trong goi nguon: $full"
  }
}

# ----------------------------------------------------------------------------
# PHẦN 3: DÒ TÌM TRÌNH BIÊN DỊCH INNO SETUP 6 (`ISCC.exe`)
# - Chức năng: Tự động tìm `ISCC.exe` ở nhiều nơi phổ biến trên Windows mà không bắt người dùng tự khai báo PATH.
# - Đầu vào / Đầu ra: Trả về đường dẫn `$iscc`; nếu không tìm thấy thì báo lỗi kèm lệnh `winget` để cài nhanh.
# - Gọi đến đâu: `Get-Command`, biến môi trường `ProgramFiles(x86)`, `ProgramFiles`, `LOCALAPPDATA`.
# - Cách hoạt động: Thử lần lượt 4 ứng viên (PATH hệ thống -> Program Files x86 -> Program Files -> LocalAppData),
#                   lọc các đường dẫn có thật và lấy kết quả đầu tiên.
# ----------------------------------------------------------------------------
$isccCandidates = @(
  (Get-Command ISCC.exe -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source),
  (Join-Path ${env:ProgramFiles(x86)} "Inno Setup 6\ISCC.exe"),
  (Join-Path $env:ProgramFiles "Inno Setup 6\ISCC.exe"),
  (Join-Path $env:LOCALAPPDATA "Programs\Inno Setup 6\ISCC.exe")
) | Where-Object { $_ -and (Test-Path $_) }

$iscc = $isccCandidates | Select-Object -First 1
if (-not $iscc) {
  throw "Chua cai Inno Setup 6. Chay: winget install --id JRSoftware.InnoSetup -e"
}

# ----------------------------------------------------------------------------
# PHẦN 4: BIÊN DỊCH BỘ CÀI ĐẶT VÀ BÁO CÁO KẾT QUẢ
# - Chức năng: Gọi `ISCC.exe` biên dịch `installer.iss` thành `output\Git-GUI-Setup-x86_64.exe`.
# - Đầu vào / Đầu ra: Truyền định nghĩa `/DSourceDir=$SourceDir` vào `installer.iss`;
#                     xuất file bộ cài `.exe` và in kích thước (MB) ra màn hình.
# - Gọi đến đâu: `$iscc` (`ISCC.exe`), `desktop\installer.iss`.
# - Cách hoạt động: Chạy biên dịch -> kiểm tra `$LASTEXITCODE` -> nếu thấy file đầu ra thì tính dung lượng MB và hiển thị.
# ----------------------------------------------------------------------------
Write-Host "SourceDir: $SourceDir" -ForegroundColor Gray
Write-Host "ISCC     : $iscc" -ForegroundColor Gray
& $iscc "/DSourceDir=$SourceDir" (Join-Path $PSScriptRoot "installer.iss")
if ($LASTEXITCODE -ne 0) { throw "Bien dich Inno Setup that bai (exit code $LASTEXITCODE)." }

$outFile = Join-Path $repoRoot "output\Git-GUI-Setup-x86_64.exe"
if (Test-Path $outFile) {
  $mb = [math]::Round((Get-Item $outFile).Length / 1MB, 2)
  Write-Host "`nXong! Da tao bo cai: $outFile ($mb MB)" -ForegroundColor Green
}
