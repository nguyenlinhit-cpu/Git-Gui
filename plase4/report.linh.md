# Báo cáo giai đoạn 4 — Đóng gói desktop Git GUI

**Người thực hiện** — Linh  
**Ngày thực hiện** — 24/12/2026

## Ứng dụng desktop Tauri

- Thêm ứng dụng Tauri 2 cho Linux x86_64. Cửa sổ WebView mở giao diện hiện có và sử dụng backend PHP của dự án.
- Khi mở ứng dụng, tiến trình desktop khởi động PHP trên một cổng riêng ở `127.0.0.1`, đợi backend sẵn sàng rồi mở giao diện.
- Bổ sung mã phiên cho các yêu cầu API desktop. WebView gắn mã phiên vào yêu cầu gửi tới API của chính ứng dụng. Backend từ chối yêu cầu thiếu mã hoặc sai mã, đồng thời tiếp tục kiểm tra Origin.
- Giới hạn điều hướng WebView trong địa chỉ của ứng dụng. Khi thoát, ứng dụng dừng nhóm tiến trình PHP cùng các lệnh đang chạy bên trong.

Mã khởi động nằm trong `src-tauri/`. Router desktop nằm trong `desktop/router.php`.

## Đóng gói PHP và Git

- Thêm `desktop/package-linux.sh` để build bản release hoặc debug, sao chép frontend, backend, PHP CLI và tạo Composer autoload dành cho production.
- Tạo gói `dist/git-gui-linux-x86_64.tar.gz`. Sau khi giải nén, chạy `git-gui-desktop` để mở ứng dụng.
- Đưa Git executable, các lệnh hỗ trợ và templates vào `runtime/git/` trong gói. Khi build, script lấy Git từ máy build.
- Ưu tiên Git chạy được trong PATH của máy người dùng. Khi không tìm thấy Git dùng được, ứng dụng chuyển sang Git đi kèm. Cơ chế này sử dụng trực tiếp bản đi kèm và không cài Git vào hệ thống.
- Cấu hình đường dẫn Git rõ ràng trong backend tiếp tục được ưu tiên. Nếu đường dẫn đó không hợp lệ, ứng dụng báo lỗi để người dùng sửa.
- Đóng kèm Zenity trong `runtime/bin/` và bổ sung thư mục này vào PATH backend. Nhờ đó ứng dụng tìm được công cụ hộp thoại khi chạy ngoài dev shell.

## Sửa runtime và build lại bản phát hành

- Xử lý lỗi History hiển thị `Call to undefined function App\Http\filter_var()`. Nguyên nhân là PHP desktop chạy với `-n` và chưa nạp extension filter.
- Tạo `runtime/php.ini` riêng, đóng kèm `filter.so` nếu executable PHP chưa có filter và đặt `extension_dir` theo thư mục runtime khi khởi động. Tắt quét cấu hình PHP bên ngoài để runtime dùng cấu hình đi kèm.
- Kiểm tra `filter_var()` trực tiếp bằng PHP được giải nén từ archive. Đã kiểm tra thành công tham số số nguyên của API bằng runtime tối giản có filter.
- Build lại gói sau khi thêm icon vscode-icons, Highlight.js và bảng màu Dracula, rồi build tiếp sau bản sửa filter và màu ô chọn ở chế độ tối.

## Môi trường NixOS

- Bổ sung Rust, Cargo, pkg-config, GTK 3, WebKitGTK 4.1, glib-networking và hook môi trường đồ họa vào `flake.nix`.
- Cập nhật `flake.lock` theo revision NixOS 26.11 từ cấu hình hệ thống hiện tại.
- Cấu hình PHP executable dành cho bước đóng gói và bổ sung hướng dẫn build, giải nén, chạy desktop trong README.

## Kết quả kiểm tra

| Nội dung | Kết quả |
|---|---|
| Build Rust/Tauri | Đã build thành công bản debug và release. |
| Gói release | Đã tạo gói, kiểm tra giải nén, chạy PHP đi kèm và gọi API qua router bằng PHP CLI. Kiểm tra archive có icon, Highlight.js, CSS Dracula, Git và Zenity. Bản mới nhất đã build sau sửa CSS chế độ tối. |
| Xác thực desktop | Đã kiểm tra từ chối yêu cầu thiếu mã phiên, chấp nhận mã hợp lệ và tiếp tục chặn Origin bên ngoài. |
| Chọn Git | Đã kiểm tra ưu tiên Git trong PATH và chuyển sang Git dự phòng khi PATH không có Git. |
| PHPUnit | Đạt 40 test và 281 assertion. |
| Cú pháp Nix | Kiểm tra qua. |

## Phần cần kiểm tra tiếp

- Chạy cửa sổ WebView và thử đầy đủ thao tác Git trong phiên đồ họa Linux. Phiên agent hiện tại không khởi tạo được GTK.
- Kiểm tra `nix develop` với flake mới trong môi trường truy cập được Nix daemon. Phiên agent bị chặn truy cập daemon.
- Thử hộp thoại chọn thư mục trên hệ điều hành và smoke test HTTP qua server thật.
- Gói build trên NixOS hiện tham chiếu thư viện Nix của môi trường build. Cần build và kiểm tra trên bản phân phối đích trước khi phát hành cho máy Linux khác.

## Chạy thử

Từ thư mục gốc dự án, trong terminal của phiên đồ họa NixOS, chạy các lệnh sau.

```bash
nix develop 'path:.'
bash desktop/package-linux.sh
tar -xzf dist/git-gui-linux-x86_64.tar.gz -C /tmp
/tmp/git-gui-linux-x86_64/git-gui-desktop
```

Người dùng đã mở được giao diện và gửi ảnh phản hồi. Các bước khắc phục được kiểm tra bằng build và kiểm tra runtime trong phiên agent. Cửa sổ WebView của bản cuối vẫn cần người dùng xác nhận.
