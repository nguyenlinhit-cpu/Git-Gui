# Sơ đồ Use Case — Dự án Git GUI (draw.io & Mermaid)

Thư mục này chứa bộ sơ đồ Use Case mô tả đầy đủ các nhóm chức năng hiện có của hệ thống **Git GUI** (đối chiếu theo mã nguồn tại `backend/src/Http/ApiController.php`, `frontend/views/` và `frontend/public/code-analysis/`).

## Mở trực tiếp bằng draw.io (Khuyến nghị)

Mở tệp **[git-gui-use-case.drawio](./git-gui-use-case.drawio)** (chứa đủ **11 trang / tab** — 5 sơ đồ tổng quan theo phân hệ + 6 sơ đồ đi sâu chi tiết nghiệp vụ, với ký hiệu UML chuẩn: tác nhân hình người `umlActor`, hình bầu dục Use Case, khung biên giới hệ thống, mũi tên kế thừa, `«include»` và `«extend»`):

- **Trên web**: Truy cập [app.diagrams.net](https://app.diagrams.net) → **File → Open from → Device…** → chọn `mermaid/git-gui-use-case.drawio`.
- **Bản Desktop (draw.io)**: Mở trực tiếp hoặc kéo-thả `mermaid/git-gui-use-case.drawio` vào cửa sổ ứng dụng.
- **Trên VS Code**: Cài extension **Draw.io Integration** (`hediet.vscode-drawio`) rồi bấm trực tiếp vào tệp `mermaid/git-gui-use-case.drawio`.

### 11 tab bên trong `git-gui-use-case.drawio`

| Tab | Tên trang | Phạm vi mô tả |
|---|---|---|
| 1 | `1. Tổng quan` | Tổng quan 3 phân hệ chính & tác nhân ngoài |
| 2 | `2. Git Local` | Mở/init repo, danh tính, stage/commit, code/edit/blame, log/diff, khôi phục |
| 3 | `3. GitHub - Repo, Nhánh, Push` | Đăng nhập, khám phá/tạo/xem repo, clone/ZIP, lịch sử commit, fork, nhánh, push tệp đã chọn |
| 4 | `4. GitHub - Issue & Cộng tác` | Issue, bình luận Markdown, trạng thái/sidebar chủ repo, Labels và Collaborators |
| 5 | `5. Phân tích Mã nguồn` | Quét/mẫu, đồ thị liên kết, Inspector, chỉnh sửa mô phỏng và xuất HTML/PNG |
| 6 | `6. Chi tiết - Commit, Diff & Khôi phục` | Đi sâu phân nhóm thay đổi, IME/commit, sửa tệp `LOCK_EX`, Blame theo khoảng dòng, phân trang Diff lớn và kiểm tra an toàn Restore |
| 7 | `7. Chi tiết - Push tệp chọn lọc` | Đi sâu chọn nguồn độc lập, fetch ref tạm, chọn 1/Nhiều/Toàn bộ tệp, đối chiếu SHA snapshot đích và xử lý scope `workflow` / hook |
| 8 | `8. Chi tiết - Lịch sử & Diff GitHub` | Đi sâu trang Commits, ghim SHA merge, tải Checks tối đa 3 luồng, cây tệp commit, tìm trong patch và xem tệp đã xóa từ parent |
| 9 | `9. Chi tiết - Issue & Quyền Owner` | Phân tách 4 vai trò (Người dùng GitHub / Tác giả / Cộng tác viên / Owner), Write/Preview sandbox, trạng thái planning, đóng Duplicate & Sidebar |
| 10 | `10. Chi tiết - Phân tích & Xuất` | Pipeline phân tích tĩnh PHP/JS/HTML/CSS/SQL, tối ưu đồ thị >500 node, cuộn cục bộ Inspector, sửa mô phỏng và xuất offline |
| 11 | `11. Chi tiết - Desktop & Bảo mật` | Vận hành đa nền tảng (Web/XAMPP/Docker/Tauri/Electron), fallback runtime `git`/`gh`, 2 PHP worker + khóa ghi 409, `RequestGuard` & `X-Git-Gui-Desktop` |

## Bản văn bản Mermaid (Markdown)

Các tệp `.md` đi kèm đã chỉnh cú pháp `-.->|include|` / `-.->|extend|` tương thích cả Markdown Preview (GitHub / VS Code) lẫn tính năng nhập Mermaid của draw.io (**Arrange → Insert → Advanced → Mermaid…**):

- [01-tong-quan.md](./01-tong-quan.md)
- [02-git-local.md](./02-git-local.md)
- [03-github-repo-push-branch.md](./03-github-repo-push-branch.md)
- [04-github-issue-collaborator.md](./04-github-issue-collaborator.md)
- [05-phan-tich-ma-nguon.md](./05-phan-tich-ma-nguon.md)

## Danh sách tác nhân

| Tác nhân | Loại | Mô tả |
|---|---|---|
| **Người dùng** | Tác nhân chính | Lập trình viên sử dụng ứng dụng Git GUI (web local hoặc ứng dụng desktop Tauri/Electron). |
| **Người dùng GitHub** | Tác nhân chính (kế thừa Người dùng) | Người dùng đã đăng nhập GitHub bằng OAuth Device Flow hoặc Personal Access Token (PAT). |
| **Cộng tác viên (Write)** | Tác nhân chính (kế thừa Người dùng GitHub) | Tài khoản có quyền ghi (`push`/`write`) trên repository GitHub. |
| **Chủ sở hữu / Admin** | Tác nhân chính (kế thừa Cộng tác viên) | Chủ sở hữu hoặc quản trị viên repository GitHub (quản lý cộng tác viên, nhánh mặc định/bảo vệ, sidebar & trạng thái đóng Issue). |
| **Git CLI cục bộ** | Tác nhân ngoài (`«system»`) | Công cụ dòng lệnh `git` thực thi thao tác trên repository cục bộ và đẩy commit. |
| **Hệ điều hành** | Tác nhân ngoài (`«system»`) | Hệ thống tệp cục bộ, hộp thoại chọn thư mục gốc (Zenity/KDialog/Explorer/Finder) và trình duyệt mặc định. |
| **GitHub API / CLI** | Tác nhân ngoài (`«system»`) | GitHub REST API và GitHub CLI (`gh`) xử lý xác thực, dữ liệu repository, nhánh, fork, issue, label và cộng tác viên. |
