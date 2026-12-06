# LinhTest — các thao tác đã test và lệnh chạy test CLI

Đi kèm báo cáo [`../report.linh.md`](../report.linh.md). Mọi lệnh chạy từ **thư mục gốc dự án**.

## 1. Chuẩn bị (lần đầu)

```bash
cd ~/Downloads/Git-Gui-Logic-v-
composer install
```

Cần có `php` (8.2+), `git`, `curl`. Môi trường đã test: Linux (NixOS), PHP 8.5.13, git 2.56.1, PHPUnit 11.5.58.

## 2. Unit test (PHPUnit)

```bash
vendor/bin/phpunit                          # toàn bộ: OK (34 tests, 226 assertions)
vendor/bin/phpunit --testdox                # in tên từng test dễ đọc
vendor/bin/phpunit --filter Init            # chỉ test init
vendor/bin/phpunit --filter Status          # chỉ test status
vendor/bin/phpunit --filter Identity        # chỉ test danh tính git
vendor/bin/phpunit --filter Commit          # chỉ test commit
vendor/bin/phpunit backend/tests/HttpTest.php              # chỉ file test HTTP
vendor/bin/phpunit backend/tests/DirectoryBrowserTest.php  # chỉ file test chọn thư mục
```

Test tự tạo repo trong thư mục tạm và tự xoá; cấu hình git global trỏ vào file tạm nên **không ghi vào `~/.gitconfig`**.

| File test | Số test | Nội dung |
| --- | --- | --- |
| `GitLocatorTest.php`, `GitRunnerTest.php` | 4 | (có sẵn) tìm git, chạy lệnh, timeout |
| `GitCommandsTest.php` | 19 | 8 test có sẵn của Vy + 11 test mới: init, init + add (theo `.gitignore`), init repo lồng / tên nhánh sai, status repo chưa commit, upstream ahead/behind, detached HEAD, commit bị chặn khi thiếu tên/email, chỉ thiếu email, tên/email sai, commit khi không có gì, log repo rỗng |
| `DirectoryBrowserTest.php` | 6 | danh sách gốc, thư mục con (sắp xếp, ẩn thư mục ẩn, đánh dấu repo), từ chối ngoài vùng / `..`, gốc `/`, đọc config, ẩn symlink trỏ ra ngoài |
| `HttpTest.php` | 5 | cho phép request hợp lệ, chặn Host/Origin lạ, khác cổng, POST không phải JSON; đọc body/query; báo lỗi tham số sai; 405 kèm `Allow` |

## 3. Kiểm tra cú pháp

```bash
for f in backend/router.php backend/src/*/*.php backend/src/*/*/*.php; do php -l "$f"; done
node --check frontend/public/app.js
```

## 4. Test API tự động (script)

```bash
bash Phase1/LinhTest/api-smoke-test.sh
PORT=8800 bash Phase1/LinhTest/api-smoke-test.sh   # nếu cổng 8799 đang bận
```

Script tự bật server `php -S` ở cổng riêng, tạo repo trong thư mục tạm, chạy 39 kiểm tra, tắt server và xoá thư mục tạm. Không ghi vào `~/.gitconfig`, không đụng repo dự án. Kết quả lần chạy cuối: **39 PASS, 0 FAIL**. Thoát mã 0 khi tất cả PASS, 1 khi có FAIL.

## 5. Các thao tác đã test

### 5.1. Chọn thư mục / kiểm tra
| Thao tác | Kết quả mong đợi | Kết quả |
| --- | --- | --- |
| `/api/check` thư mục chưa phải repo | `isRepository: false` | ✓ |
| `/api/check` thư mục ngoài vùng (`/etc`) | báo "nằm ngoài danh sách cho phép" | ✓ |
| `/api/browse` không tham số | danh sách thư mục gốc được phép | ✓ |
| `/api/browse?path=…` | thư mục con, thư mục repo có `isRepository: true` | ✓ |
| Duyệt `~` với cấu hình mặc định | thấy `Downloads`, `Test02`, `Test03`… | ✓ |

### 5.2. Init
| Thao tác | Kết quả mong đợi | Kết quả |
| --- | --- | --- |
| Init + add tất cả (có `.gitignore` chứa `*.log`) | add `.gitignore`, `a.txt`; bỏ qua `debug.log` | ✓ |
| Init không add | chỉ tạo repo, file vẫn chưa theo dõi | ✓ |
| Init thư mục rỗng + add | tạo repo, danh sách add rỗng | ✓ |
| Init lần 2 / init thư mục con của repo | báo "đã nằm trong một repo" | ✓ |
| Init với tên nhánh `a..b`, `-x`, `bad name` | bị từ chối, không tạo repo | ✓ |
| Thử thật trên `~/Test03` | tạo repo nhánh `main`, add `hello.txt` | ✓ |

### 5.3. Danh tính git và commit
| Thao tác | Kết quả mong đợi | Kết quả |
| --- | --- | --- |
| Commit khi chưa có tên/email | chặn: "Chưa cấu hình user.name và user.email…" | ✓ |
| Lưu email `sai` | "Email không hợp lệ" | ✓ |
| Lưu tên/email đúng rồi commit | commit thành công, có `hash` | ✓ |
| Commit khi không có gì | "Không có gì để commit. Hãy add file trước." | ✓ |
| Commit nội dung rỗng / chỉ khoảng trắng | "không được để trống" | ✓ |
| Sửa file → add tất cả → commit lần 2 | thành công | ✓ |

### 5.4. Status, log, diff, blame
| Thao tác | Kết quả mong đợi | Kết quả |
| --- | --- | --- |
| Status repo mới chưa commit | `branch: "main"` | ✓ |
| Status repo clone ahead 1 / behind 2 | `branch`, `upstream: origin/…`, `ahead: 1`, `behind: 2` | ✓ |
| Status detached HEAD | `branch: null` | ✓ |
| Log | commit mới nhất ở đầu, tiếng Việt đúng | ✓ |
| Log phân trang (`limit=1&skip=1`) | trả commit thứ 2 | ✓ |
| Log repo chưa commit | danh sách rỗng, không lỗi | ✓ |
| Diff chưa add / đã add | đúng file, đúng dòng `+`/`-` | ✓ |
| Diff giữa 2 commit | đúng file thay đổi | ✓ |
| Diff commit đầu (`hash^` lỗi → so với cây rỗng) | hiện file của commit đầu | ✓ |
| Diff file bị xoá | `newPath: null` (nút Blame bị mờ) | ✓ |
| Blame | đúng commit từng dòng; dòng chưa commit `0000000` | ✓ |
| Blame giới hạn dòng | chỉ trả dòng trong khoảng | ✓ |
| Blame thiếu `file` / file không tồn tại | báo lỗi rõ ràng | ✓ |

### 5.5. Bảo mật và lỗi request
| Thao tác | Kết quả mong đợi | Kết quả |
| --- | --- | --- |
| POST với `Origin: https://evil.example` | 403 "Request từ trang khác bị chặn" | ✓ |
| POST `Content-Type: text/plain` | 415 | ✓ |
| `Host: evil.example` (DNS rebinding) | 403 "Host không được phép" | ✓ |
| Sai method (POST `/api/status`) | 405 kèm `Allow: GET` | ✓ |
| JSON hỏng / `paths` không phải mảng | 400 kèm thông báo | ✓ |
| Trang chính `/` và `/app.js` | 200 | ✓ |

### 5.6. Sau khi sắp xếp lại backend
Chạy lại toàn bộ 10 API + các trường hợp lỗi qua server thật: kết quả giống hệt trước khi tách.

## 6. Test thủ công bằng curl (từng lệnh)

Bật server ở một terminal (cho phép thư mục tạm `~/git-gui-demo`):

```bash
mkdir -p ~/git-gui-demo
GIT_GUI_ALLOWED_ROOTS=$HOME/git-gui-demo php -S localhost:8000 -t frontend/public backend/router.php
```

Terminal khác (repo thử phải nằm **ngoài** thư mục dự án):

```bash
B=localhost:8000; R=$HOME/git-gui-demo; J='Content-Type: application/json'
echo "xin chao" > $R/a.txt

curl -s "$B/api/check?cwd=$R"; echo
curl -s -X POST $B/api/init     -H "$J" -d "{\"cwd\":\"$R\",\"addAll\":true}"; echo
curl -s "$B/api/identity"; echo
curl -s -X POST $B/api/identity -H "$J" -d '{"name":"Tên của bạn","email":"email@cua-ban"}'; echo   # ghi ~/.gitconfig thật
curl -s -X POST $B/api/commit   -H "$J" -d "{\"cwd\":\"$R\",\"message\":\"first\"}"; echo
echo "dong 2" >> $R/a.txt
curl -s "$B/api/status?cwd=$R"; echo
curl -s "$B/api/diff?cwd=$R&mode=worktree"; echo      # mode: worktree | staged | commits
curl -s -X POST $B/api/add      -H "$J" -d "{\"cwd\":\"$R\",\"all\":true}"; echo
curl -s "$B/api/log?cwd=$R&limit=5"; echo
curl -s "$B/api/blame?cwd=$R&file=a.txt"; echo
curl -s "$B/api/browse?path=$R"; echo
```

Thêm `| jq` sau mỗi `curl` để JSON dễ đọc (nếu đã cài `jq`). Thử xong: `rm -rf ~/git-gui-demo`.

## 7. Test trên giao diện (chưa làm, cần bấm tay)

```bash
php -S localhost:8000 -t frontend/public backend/router.php
```

Mở `http://localhost:8000` (phải dùng `localhost`, không dùng IP LAN):
1. **Chọn thư mục…** → vào một thư mục trống → **Chọn thư mục này**.
2. **Khởi tạo repo** (để tick "Add tất cả") → thấy số file đã add.
3. Nhập tên/email ở **Danh tính git** → **Lưu**.
4. Nhập nội dung → **Commit** → thấy mã commit.
5. **Xem lịch sử** → bấm một commit → mục Diff hiện thay đổi → bấm **Blame** cạnh file.
