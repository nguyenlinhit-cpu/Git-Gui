# Hướng dẫn frontend dựng giao diện Git GUI

Bản web gọi 13 đường dẫn API. Danh sách đầy đủ nằm trong [ApiController.php](backend/src/Http/ApiController.php).

## Tìm mã backend theo thao tác

Yêu cầu từ trình duyệt đi vào `backend/router.php`. Router tra đường dẫn trong `ApiController::ROUTES`. Controller đọc tham số, gọi phần xử lý tương ứng và trả dữ liệu JSON.

| Muốn tìm phần nào | Thư mục trong `backend/src/` | API |
|---|---|---|
| Duyệt thư mục trên máy và kiểm tra thư mục được phép truy cập | `Machine/Directories/` | `/api/browse`, phần kiểm tra thư mục của `/api/check` |
| Mở hộp thoại chọn thư mục của hệ điều hành | `Machine/FolderPicker/` | `/api/pick-folder` |
| Tìm Git và chạy lệnh Git | `Git/` | Phần kiểm tra Git của `/api/check` và các thao tác repo |
| Khởi tạo repo và cấu hình danh tính Git | `Git/Setup/`, `Git/Identity/` | `/api/init`, `/api/identity` |
| Xem trạng thái, stage và tạo commit | `Git/WorkingTree/`, `Git/Commit/` | `/api/status`, `/api/add`, `/api/commit` |
| Xem lịch sử commit, so sánh thay đổi và xem người sửa từng dòng | `Git/History/`, `Git/Diff/`, `Git/Blame/` | `/api/log`, `/api/diff`, `/api/blame` |
| Duyệt tệp trong repo và khôi phục | `Git/RepositoryFiles/` | `/api/explorer`, `/api/restore` |

## 1. Chạy và gọi thử

Từ thư mục gốc, với PHP 8.2+, Composer và Git đã cài, chạy

```bash
composer install
php -S localhost:8000 -t frontend/public backend/router.php
```

Mở http://localhost:8000. Giao diện hiện tại nằm ở [index.php](frontend/public/index.php) và [app.js](frontend/public/app.js). Dùng lại hàm `api(url, body)` nếu sửa trang này. Nếu dựng frontend riêng, phục vụ cùng host và cổng với API hoặc cấu hình proxy giữ cho `Origin` và `Host` khớp nhau. Gọi thẳng từ cổng khác có thể bị chặn với HTTP 403.

Đoạn sau chạy được trong Console của trang trên, chỉ đọc dữ liệu. Hàm nhận query cho GET và nhận đối số thứ ba là body JSON cho POST.

```js
async function gitApi(action, query = {}, body) {
  const url = new URL('/api/' + action, location.origin)
  for (const [key, value] of Object.entries(query)) {
    if (value != null && value !== '') url.searchParams.set(key, value)
  }
  const res = await fetch(url, body === undefined ? {} : {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body)
  })
  const data = await res.json()
  if (!res.ok || !data.ok) {
    throw Object.assign(new Error(data.error || res.statusText), {
      status: res.status, data
    })
  }
  return data
}

const repo = await gitApi('check')
console.log(repo)
if (repo.isRepository) {
  const { status } = await gitApi('status', { cwd: repo.cwd })
  console.table(status.files)
}
```

Gửi `cwd` là đường dẫn tuyệt đối của thư mục gốc repo trên máy chạy PHP. Bỏ qua `cwd` sẽ dùng thư mục chạy server cho các thao tác Git thông thường. Luôn truyền rõ khi ghi để tránh thao tác nhầm repo. Dùng đường dẫn tương đối như `src/main.js` cho `file`, `path` của Git và từng phần tử `paths`. Riêng `browse.path` là đường dẫn thư mục trên máy chủ.

## 2. Bố cục và trình tự mở repo

- **Thanh trên** gồm Chọn thư mục, ô đường dẫn, Kiểm tra, Cấu hình Repo và Light/Dark. Đổi theme và ẩn hiện các bảng ngay trên frontend.
- **Thanh bên** chuyển giữa Explorer và Git. Bảng Git chứa lịch sử, Chưa stage, Đã stage, Add tất cả, ô lời nhắn và Commit.
- **Vùng chính** có Code & Blame, Blame theo dòng, So sánh và nút Stage tệp. Khi chưa chọn tệp, hiện lời nhắc. Thanh dưới hiển thị trạng thái hoặc lỗi của thao tác vừa thực hiện.

| Thao tác | Gọi API | Cập nhật giao diện |
|---|---|---|
| Mở trang hoặc Kiểm tra | `GET /api/check`, query `cwd` nếu đã chọn | Đọc trực tiếp `cwd`, `isRepository`, `gitPath`, `version`, `allowedRoots` từ kết quả. |
| Chọn thư mục | `POST /api/pick-folder` với `{start: cwd}` hoặc `{}` | Nếu `folder` là `null`, giữ nguyên repo. Nếu có đường dẫn, gọi lại check với `cwd: folder`. Nếu HTTP 501 và `unsupported: true`, mở trình duyệt thư mục bên dưới. |
| Duyệt thư mục | `GET /api/browse` không tham số để lấy các gốc, sau đó truyền `path` | Đọc `browse.entries[]` gồm `name, path, isRepository`. Dùng `browse.parent` để đi lên, `browse.path` để chọn. Báo danh sách chưa đầy đủ nếu `truncated` bật. |
| Khởi tạo | `POST /api/init` với `{cwd, initialBranch: "main", addAll: false}` | Chỉ hiện khi check trả `isRepository: false`. Đọc `init.path` rồi kiểm tra lại. Nếu bật `addAll`, kiểm tra cả `add.error` dù `ok: true` vì repo có thể đã tạo nhưng stage thất bại. |

Sau khi xác nhận repo, lưu `cwd` từ check rồi tải status, identity và log. Khi đổi repo, xóa tệp đang chọn, hai mốc A/B, diff và lịch sử cũ. Bỏ qua phản hồi đến muộn của repo trước.

## 3. Stage và commit

Các ví dụ dùng `cwd` đã kiểm tra và `file` là đường dẫn tương đối đang chọn. Mỗi dòng trong bảng là một thao tác riêng.

| Nút / dữ liệu | Ví dụ gọi | Kết quả cần dùng |
|---|---|---|
| Trạng thái | `gitApi('status', {cwd})` | `status.branch`, `upstream`, `ahead`, `behind`, `files` và các nhóm đường dẫn bên dưới |
| Cấu hình Repo | `gitApi('identity', {cwd})` | `identity.name, email, configured` có hiệu lực trong repo. Bỏ `cwd` để đọc cấu hình toàn cục. |
| Lưu danh tính toàn cục | `gitApi('identity', {}, {name, email})` | Xin xác nhận vì thay đổi cấu hình Git toàn cục. Đọc lại identity với `cwd` vì repo có thể ghi đè. |
| Stage tệp | `gitApi('add', {}, {cwd, paths: [file]})` | `add.mode, paths, output`. Tải lại status. |
| Add tất cả | `gitApi('add', {}, {cwd, all: true})` | Tải lại status. Nếu chỉ muốn cập nhật tệp đã được Git theo dõi, dùng `update: true` thay cho `all`. |
| Commit | `gitApi('commit', {}, {cwd, message})` | Hiện `commit.shortHash` và `commit.output`. Giữ `commit.hash` để tra cứu. Xóa lời nhắn sau thành công, tải lại status và lịch sử từ đầu. |

`status.staged`, `unstaged`, `untracked`, `conflicted` là các mảng đường dẫn. Trong `status.files[]`, mỗi tệp có `path, oldPath, index, worktree` và bốn cờ cùng tên với bốn nhóm. Một tệp có thể vừa staged vừa unstaged nếu người dùng sửa tiếp sau khi stage. Hiển thị cả hai trạng thái. Đưa tệp mới vào nhóm Chưa stage và đánh dấu riêng xung đột.

Bật Commit thông thường khi `identity.configured`, có tệp staged, lời nhắn sau khi trim còn nội dung và không có xung đột. Giữ lời nhắn nếu lỗi. Khóa nút trong lúc gửi để tránh commit hai lần. API còn nhận `amend`, `allowEmpty`, `all`. Bỏ các cờ này cho nút Commit mặc định của desktop.

## 4. Lịch sử, so sánh và blame

| Thao tác | GET | Query ngoài `cwd` |
|---|---|---|
| Lịch sử / Làm mới | `/api/log` | `limit=50&skip=0` để hiện 50 dòng như desktop. API mặc định 20. Có thể lọc theo `revision` và `path`. |
| Tải thêm | `/api/log` | Giữ bộ lọc, đặt `skip` bằng số commit đã hiện. Nối kết quả, dừng khi nhận ít hơn `limit`. |
| Chưa stage / Đã stage | `/api/diff` | `mode=worktree` hoặc `mode=staged`. Tệp chưa được Git theo dõi có thể không có diff. |
| So sánh A → B | `/api/diff` | `{mode: "commits", from: A, to: B}`. Chỉ thêm `path: file` khi bật **Chỉ tệp này**. |
| Bấm một commit | `/api/diff` | `{mode: "commit", to: hash}`, dùng hash đầy đủ. |
| Code & Blame | `/api/blame` | `{file}` cho toàn tệp, thêm `revision` nếu xem bản cũ. |
| Blame theo dòng | `/api/blame` | `{file, lineStart: 10, lineEnd: 20}`. Đếm từ 1, gồm cả hai đầu. Chỉ gửi `lineStart` để xem một dòng. |

- **Lịch sử** lấy `commits[]` gồm `hash, shortHash, author, email, date, subject, body`. Hiển thị mã ngắn, dùng hash đầy đủ cho A/B. Repo mới có thể trả `[]`.
- **Diff** dùng `diff.raw` để dựng hai cột Trước → Sau. Trong từng đoạn `@@`, dòng bắt đầu bằng dấu cách hiện cả hai bên, `-` ở trái và `+` ở phải. Tách tiêu đề tệp khỏi nội dung. Dùng `diff.files[]` để hiện `path, oldPath, newPath, additions, deletions` và `hunks`. Khi không có thay đổi, xóa diff cũ.
- **Diff một commit** dùng được cả với commit đầu tiên. Với merge commit, kết quả so với cha đầu tiên.
- **Blame** đọc `lines[]`. Dùng `finalLine` làm số dòng, `content` làm mã nguồn, `shortHash, author, authorDate, summary` làm chú thích. Hash toàn số 0 nghĩa là dòng chưa commit. Đưa mã nguồn, tên tệp, lời nhắn và lỗi vào DOM bằng `textContent` để trình duyệt không thực thi HTML trong repo.

## 5. Explorer và Khôi phục

Cả hai API cần thư mục gốc của repo. Dùng `cwd` đã xác nhận qua check.

| Thao tác | Cách gọi | Kết quả |
|---|---|---|
| Mở Explorer | `gitApi('explorer', {cwd})` | GET /api/explorer trả `files` là mảng đường dẫn tương đối. Tách theo dấu / để dựng cây, ghép với status theo path để tô trạng thái. |
| Chọn tệp | `gitApi('explorer', {cwd, file})` | Đọc `code` từ thư mục làm việc. Gọi thêm blame để chú thích. Nếu blame lỗi với tệp mới, vẫn hiện code. |
| Khôi phục tệp | `gitApi('restore', {}, {cwd, scope: "file", file, hash: A})` | POST /api/restore yêu cầu tệp đang được Git theo dõi và tồn tại ở A. |
| Khôi phục repo | `gitApi('restore', {}, {cwd, scope: "repo", hash: A})` | Áp dụng cho toàn repo, kể cả xóa tệp được theo dõi chưa tồn tại ở A. |

Explorer liệt kê tệp thường được theo dõi và tệp mới chưa bị ignore. Bỏ qua liên kết tượng trưng. Chỉ đọc nội dung văn bản UTF-8 tối đa 512 KiB, không chứa byte NUL.

**Trước khi khôi phục**, hiển thị repo, phạm vi và mã commit A để người dùng xác nhận. Gửi hash đầy đủ 40 hoặc 64 ký tự hex. Backend từ chối khi phạm vi có thay đổi chưa commit hoặc gặp đường dẫn chưa được theo dõi có nguy cơ bị ghi đè.

Thành công trả `{"ok":true}`. Cả vùng stage và thư mục làm việc đều thay đổi, HEAD giữ nguyên. Tải lại status, Explorer, nội dung tệp và diff đã stage. Người dùng có thể kiểm tra rồi commit kết quả.

## 6. Kiểm tra trước khi bàn giao

Từ thư mục gốc, chạy các lệnh sau sau khi cài gói bằng Composer. Smoke test tự mở server trên cổng 8799 và dùng repo tạm.

```bash
composer dump-autoload --optimize --strict-psr
vendor/bin/phpunit
bash Phase1/LinhTest/api-smoke-test.sh
```

Dùng repo thử để tránh thay đổi dữ liệu thật. Với lỗi API, hiện `error` và chi tiết `stderr` nếu có. Với lỗi mạng, cho phép kiểm tra lại trạng thái trước khi gửi lại thao tác ghi.

- [ ] Hủy chọn thư mục giữ nguyên repo. Chọn thư mục ngoài `allowedRoots` hiện lỗi rõ ràng.
- [ ] Khởi tạo repo trống, lịch sử rỗng. Tạo tệp có dấu và khoảng trắng, stage rồi sửa tiếp. Kiểm tra hai diff riêng biệt.
- [ ] Commit thành công chỉ tạo một bản ghi. Commit lỗi giữ nguyên lời nhắn.
- [ ] Chọn hai commit, đổi A/B, bật lọc một tệp, kiểm tra chiều thêm/xóa. Blame dòng 10–20 trên tệp đủ dài trả 11 dòng.
- [ ] Đổi repo khi đang tải lịch sử. Kết quả cũ không ghi đè repo mới.
