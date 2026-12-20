# Cấu trúc Git GUI Desktop

| Tệp | Vai trò |
| --- | --- |
| `build.zig` | Biên dịch chương trình và liên kết GTK 3 bằng pkg-config |
| `src/main.zig` | Cửa sổ, sự kiện, hiển thị và kiểm thử Zig |
| `src/gtk.zig` | Khai báo các hàm GTK, GLib và GObject dùng trong Zig |
| `src/api.zig` | Xử lý thao tác Git trong cùng tiến trình |
| `src/host.zig` | Thực thi Git, kiểm tra đường dẫn và bảo vệ tệp |
| `src/parse.zig` | Phân tích status, log, diff và blame |
| `src/common.zig` | Đọc dữ liệu JSON nội bộ |
| `tests/native.sh` | Kiểm thử cửa sổ GTK với repo tạm |
| `flake.nix`, `flake.lock` | Môi trường phát triển Nix |
