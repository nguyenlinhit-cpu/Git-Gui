# Cấu trúc Git GUI Desktop

| Đường dẫn | Vai trò |
| --- | --- |
| `build.zig` | Biên dịch chương trình và liên kết GTK 3 bằng pkg-config |
| `src/main.zig` | Điểm vào cho bản build và các gói phân phối |
| `src/frontend/` | Cửa sổ, sự kiện, khai báo GTK, giao diện CSS và biểu tượng |
| `src/frontend/diff.zig` | Hiển thị diff hai cột và tô cú pháp mã nguồn |
| `src/backend/system/host.zig` | Đọc biến môi trường, tìm chương trình, kiểm tra đường dẫn và đọc tệp |
| `src/backend/git/api.zig` | Xử lý các thao tác Git từ giao diện |
| `src/backend/git/command.zig` | Tìm Git, dựng tham số và thực thi lệnh Git |
| `src/backend/git/parse.zig` | Phân tích kết quả status, log, diff và blame |
| `src/common.zig` | Hàm hỗ trợ đọc JSON dùng chung |
| `tests/native.sh` | Kiểm thử cửa sổ GTK với repo tạm |
| `flake.nix`, `flake.lock` | Môi trường phát triển Nix |
