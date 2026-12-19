# Báo cáo giai đoạn 2 — Logic backend Git GUI

**Người thực hiện** — Vy  
**Phạm vi** — Xử lý kho Git cục bộ bằng PHP 8.2+, cung cấp API trả dữ liệu JSON và kiểm tra điều kiện trước khi khôi phục mã nguồn.

## 1. Công việc đã thực hiện

Giai đoạn 2 kế thừa các lệnh Git đã xây dựng ở giai đoạn 1. Phần phát triển thêm tập trung vào xác định thư mục gốc của repo, đọc tệp, truy xuất thay đổi của một commit và khôi phục mã nguồn mà vẫn giữ nguyên lịch sử nhánh.

| Tệp backend | Nội dung đã triển khai trên bản `Git-Gui-UX-UI-tr-_1` |
| --- | --- |
| `backend/src/Http/ApiController.php` | Chuẩn hóa đường dẫn repo và bổ sung hai API `/api/explorer`, `/api/restore`. |
| `backend/src/Git/Workspace.php` | Liệt kê và đọc tệp, kiểm tra phạm vi khôi phục, phát hiện nguy cơ ghi đè dữ liệu và thực thi `git restore`. |
| `backend/src/Git/Commands/DiffCommand.php` | Bổ sung chế độ `commit` để lấy thay đổi do một commit tạo ra, kể cả commit đầu tiên. |

## 2. Xử lý repo và đọc mã nguồn

- **Kiểm tra repo** — `GET /api/check` xác định thư mục có thuộc vùng làm việc Git hay không. Khi nhận đường dẫn thư mục con, backend dùng `git rev-parse --show-toplevel` để tìm thư mục gốc rồi kiểm tra lại bằng `PathGuard`.
- **Liệt kê tệp** — `GET /api/explorer?cwd=...` dùng `git ls-files -z --cached --others --exclude-standard` để lấy các tệp Git đang theo dõi và tệp mới chưa bị bỏ qua. Kết quả loại bỏ đường dẫn trùng, tệp đã mất và liên kết tượng trưng.
- **Đọc nội dung** — Khi có tham số `file`, backend chỉ đọc đường dẫn thuộc danh sách tệp hợp lệ của repo. Giới hạn mỗi tệp là 512 KiB. Backend từ chối nội dung chứa byte NUL hoặc không phải UTF-8 hợp lệ.

## 3. Lịch sử và thay đổi mã nguồn

Các API có sẵn được sử dụng để xác định trạng thái và nguồn gốc thay đổi.

| API | Dữ liệu trả về |
| --- | --- |
| `GET /api/status` | Nhánh hiện tại, tệp đã stage, chưa stage, chưa được theo dõi và đang xung đột. |
| `GET /api/log` | Lịch sử commit phân trang bằng `limit` và `skip`. Repo chưa có commit trả về danh sách rỗng. |
| `GET /api/blame` | Mã commit, tác giả, email, thời gian, tiêu đề commit và nội dung từng dòng. |
| `GET /api/diff?mode=commits&from=...&to=...` | Chênh lệch giữa hai commit, tên tệp, số dòng thêm và xóa, vị trí từng đoạn thay đổi. |

**Phần bổ sung** — Với `GET /api/diff?mode=commit&to=...`, backend kiểm tra mã commit đầy đủ gồm 40 hoặc 64 ký tự hệ thập lục phân. Lệnh `git show` dùng `--root` để xử lý commit đầu tiên và `--diff-merges=first-parent` để so sánh commit hợp nhất với commit cha thứ nhất. Kết quả được phân tích bằng bộ xử lý diff hiện có.

## 4. Khôi phục mã nguồn

API `POST /api/restore` nhận `cwd`, `hash`, `scope` và tham số `file` khi khôi phục một tệp.

| Phạm vi | Điều kiện và kết quả |
| --- | --- |
| `scope=file` | Tệp phải đang được Git theo dõi và tồn tại trong commit đích. Chỉ tệp được chỉ định được khôi phục. |
| `scope=repo` | Khôi phục các tệp Git quản lý về trạng thái của commit đích. Tệp được theo dõi nhưng không tồn tại ở commit đích có thể bị xóa. |

Trước khi ghi dữ liệu, backend kiểm tra loại đối tượng Git bằng `git cat-file -t`, kiểm tra thay đổi chưa commit trong phạm vi đã chọn và đối chiếu danh sách đường dẫn đích để tránh ghi đè tệp chưa được theo dõi hoặc bị bỏ qua. Tham số `--literal-pathspecs` giúp Git xử lý tên tệp theo nghĩa đen.

Khi đủ điều kiện, backend thực thi lệnh sau.

```sh
git restore --source=<hash> --staged --worktree -- <phạm_vi>
```

Lệnh cập nhật cả thư mục làm việc và vùng chờ commit. Con trỏ `HEAD` vẫn giữ nguyên. Người dùng có thể kiểm tra các thay đổi đã stage trước khi tạo commit mới.

## 5. Kết quả kiểm tra

| Tình huống đã kiểm tra | Kết quả ghi nhận |
| --- | --- |
| Gọi trực tiếp API log bằng PHP trên repo chưa có commit | Trả về `ok=true` và `commits=[]`. |
| Tạo, thêm vào vùng chờ, sửa tiếp và xóa tệp trong repo tạm | Kết quả status phản ánh đúng từng trạng thái, kể cả tệp vừa có thay đổi đã stage vừa có thay đổi chưa stage. |
| Đọc tệp, chạy blame và so sánh hai commit | Đọc đúng nội dung và số dòng blame của tệp mẫu. Diff trả về đúng hai tệp thay đổi. |
| Truy xuất commit đầu tiên và commit kế tiếp | Commit đầu có một dòng thêm. Commit kế tiếp có một dòng thêm và một dòng xóa. |
| Khôi phục riêng một tệp | Nội dung tệp trở về phiên bản đã chọn, các tệp khác giữ nguyên. |
| Khôi phục khi còn thay đổi chưa commit hoặc có tệp chưa được theo dõi trùng đường dẫn | Backend từ chối thao tác và giữ nguyên dữ liệu cục bộ. |
| Khôi phục toàn repo | Cây Git của vùng chờ trùng với cây của commit đích. Mã `HEAD` trước và sau thao tác giống nhau. |

Các kiểm tra trên được thực hiện bằng PHP CLI và Git trên repo cục bộ hoặc repo tạm. Chưa xác nhận toàn bộ luồng qua máy chủ HTTP.

## 6. Ghi chú phiên bản

Các bổ sung ở giai đoạn 2 được triển khai và kiểm tra trên bản `Git-Gui-UX-UI-tr-_1`. Tại thời điểm lập báo cáo, thư mục dự án hiện tại có các API Git của giai đoạn 1 nhưng chưa có `Workspace.php`, hai API `explorer` và `restore`, hoặc chế độ diff cho một commit. Cần đối chiếu đúng phiên bản khi nghiệm thu các chức năng này.
