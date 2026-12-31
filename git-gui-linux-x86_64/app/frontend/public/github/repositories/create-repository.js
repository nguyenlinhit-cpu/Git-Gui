'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (create-repository.js)
 * ============================================================================
 * - Điều khiển màn hình "Tạo repository mới" trực tiếp trên tài khoản GitHub
 *   của người dùng (nhập tên repo, mô tả, chọn công khai/riêng tư, thêm tệp
 *   README, chọn mẫu `.gitignore`, giấy phép License và chuẩn hàm băm).
 * - Hình dung đơn giản: Giống như bấm nút "New repository" trên trang web
 *   GitHub, nhưng thực hiện ngay bên trong ứng dụng Git GUI.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Gắn sự kiện lên nút `#github-create-repo` và biểu mẫu `#gh-create-form`
 *   trong giao diện GitHub.
 * - Gọi API backend:
 *   + `GET /api/github/repo-options` để tải danh sách mẫu `.gitignore` và giấy phép (license).
 *   + `POST /api/github/create` để gửi yêu cầu tạo kho lưu trữ mới lên GitHub.
 * - Gọi các hàm điều hướng/trạng thái từ `manage-github.js` và dùng chung:
 *   `showGitHubReposList()`, `loadGitHubRepos()`, `openGitHubRepo()`, `api()`,
 *   `$()`, `showMsg()`, `hideMsg()`, `setStatus()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Người dùng bấm nút "Tạo repository" -> mở bảng tạo repo, hiển thị tên tài
 *    khoản chủ sở hữu + ảnh đại diện, đồng thời tải sẵn danh sách mẫu `.gitignore`
 *    và giấy phép (chỉ tải 1 lần và nhớ lại để lần sau mở nhanh hơn).
 * 2. Khi gõ mô tả, bộ đếm ký tự tự cập nhật theo chuẩn Unicode (`Array.from`).
 * 3. Khi bấm nút tạo, gửi dữ liệu lên `/api/github/create`, xóa trắng form, tải
 *    lại danh sách repo và mở thẳng vào chi tiết repository vừa tạo.
 * ============================================================================
 */

// Cờ đánh dấu danh sách mẫu .gitignore/license đã tải xong hay chưa (tránh gọi API lặp lại).
let ghCreateOptionsLoaded = false;
// Cờ tránh gửi hai yêu cầu tải mẫu song song cùng lúc.
let ghCreateOptionsLoading = false;
// Cờ khóa chống bấm gửi form tạo repo nhiều lần liên tiếp.
let ghCreateSubmitting = false;

/**
 * Chức năng: Tải danh sách mẫu tệp `.gitignore` và mẫu giấy phép (License) từ GitHub để điền vào hai ô chọn trong form tạo repository.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: Không có tham số.
 *   - Đầu ra: Promise hoàn tất sau khi điền xong `<option>` vào `#gh-create-gitignore` và `#gh-create-license` (hoặc hiện thông báo lỗi kèm nút thử lại).
 * Gọi đến đâu: Gọi API `GET /api/github/repo-options` thông qua `api()`, thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu đã tải xong hoặc đang tải thì dừng ngay để tránh gọi thừa.
 *   - Bước 2: Bật cờ đang tải, hiển thị dòng trạng thái "Đang tải mẫu…", ẩn nút thử lại và tạm khóa hai ô chọn.
 *   - Bước 3: Gọi `/api/github/repo-options`, thêm từng mẫu `.gitignore` và từng giấy phép vào hai thẻ `<select>`, đánh dấu đã tải thành công.
 *   - Bước 4: Nếu lỗi mạng/API, hiển thị thông báo vẫn cho phép tạo repo không cần mẫu và hiện nút "Thử lại".
 *   - Bước 5: Ở khối `finally`, tắt cờ đang tải và chỉ mở khóa hai ô chọn nếu đã tải thành công.
 */
async function loadGitHubCreateOptions() {
    if (ghCreateOptionsLoaded || ghCreateOptionsLoading) return;
    ghCreateOptionsLoading = true;
    $('gh-create-options-status').textContent = 'Đang tải mẫu .gitignore và license…';
    $('gh-create-options-retry').hidden = true;
    $('gh-create-gitignore').disabled = true;
    $('gh-create-license').disabled = true;
    try {
        const data = await api('/api/github/repo-options');
        for (const name of data.gitignores) {
            $('gh-create-gitignore').add(new Option(name, name));
        }
        for (const license of data.licenses) {
            $('gh-create-license').add(new Option(license.name, license.key));
        }
        ghCreateOptionsLoaded = true;
        $('gh-create-options-status').textContent = '';
    } catch (error) {
        $('gh-create-options-status').textContent = 'Không tải được mẫu: ' + error.message + ' Bạn vẫn có thể tạo repo không có mẫu.';
        $('gh-create-options-retry').hidden = false;
    } finally {
        ghCreateOptionsLoading = false;
        $('gh-create-gitignore').disabled = !ghCreateOptionsLoaded;
        $('gh-create-license').disabled = !ghCreateOptionsLoaded;
    }
}

/**
 * Chức năng: Mở màn hình tạo repository mới khi người dùng bấm nút "Tạo repository" ở cột bên trái.
 * Đầu vào / Đầu ra: Lắng nghe sự kiện `click` trên `#github-create-repo`; chuyển giao diện sang bảng `#gh-create-panel`.
 * Gọi đến đâu: Kiểm tra biến toàn cục `ghAuthenticated`, gọi `showGitHubReposList()` (từ `manage-github.js`) và `loadGitHubCreateOptions()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu chưa đăng nhập GitHub thì bỏ qua.
 *   - Bước 2: Đưa các bảng con khác về trạng thái gọn bằng `showGitHubReposList()`, sau đó ẩn danh sách repo và hiện bảng tạo repo.
 *   - Bước 3: Điền tên chủ sở hữu (bỏ ký tự `@` ở đầu) và sao chép ảnh đại diện từ thông tin tài khoản hiện tại.
 *   - Bước 4: Đưa con trỏ vào ô nhập tên repository và kích hoạt tải các mẫu `.gitignore`/license.
 */
$('github-create-repo').addEventListener('click', () => {
    if (!ghAuthenticated) return;
    showGitHubReposList();
    $('gh-repos-panel').hidden = true;
    $('gh-create-panel').hidden = false;
    $('gh-create-owner').textContent = $('github-login').textContent.replace(/^@/, '');
    const avatar = $('gh-create-avatar');
    avatar.hidden = $('github-avatar').hidden;
    if (!avatar.hidden) avatar.src = $('github-avatar').src;
    $('gh-create-name').focus();
    loadGitHubCreateOptions();
});

// Nút "Quay lại" đóng bảng tạo repo và trở về danh sách repository.
$('gh-create-back').addEventListener('click', showGitHubReposList);
// Nút "Thử lại" gọi lại hàm tải danh sách mẫu .gitignore và license khi lần trước bị lỗi.
$('gh-create-options-retry').addEventListener('click', loadGitHubCreateOptions);

/**
 * Chức năng: Cập nhật bộ đếm số ký tự đã nhập cho ô mô tả repository (tối đa 350 ký tự).
 * Đầu vào / Đầu ra: Lắng nghe sự kiện `input` trên `#gh-create-description`; cập nhật chữ hiển thị ở `#gh-create-description-count`.
 * Gọi đến đâu: Dùng `Array.from()` để đếm đúng số ký tự Unicode (kể cả emoji) và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Tách nội dung ô mô tả thành mảng ký tự Unicode bằng `Array.from(...)`.
 *   - Bước 2: Ghi số lượng ký tự hiện tại theo định dạng `X / 350 characters`.
 */
$('gh-create-description').addEventListener('input', () => {
    $('gh-create-description-count').textContent = `${Array.from($('gh-create-description').value).length} / 350 characters`;
});

/**
 * Chức năng: Xử lý gửi biểu mẫu tạo repository mới lên GitHub và mở ngay repository vừa tạo.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `event` (sự kiện `submit` của biểu mẫu `#gh-create-form`).
 *   - Đầu ra: Tạo repository trên GitHub, làm mới danh sách repo và điều hướng sang màn hình chi tiết repo mới; hiển thị lỗi nếu thất bại.
 * Gọi đến đâu: Gọi API `POST /api/github/create` qua `api()`, gọi `hideMsg()`, `showMsg()`, `setStatus()`, `loadGitHubRepos(true)` và `openGitHubRepo()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn tải lại trang mặc định; bỏ qua nếu đang trong quá trình gửi hoặc người dùng đã đăng xuất.
 *   - Bước 2: Khóa nút gửi, đổi chữ thành "Đang tạo repository…" và ẩn thông báo lỗi cũ.
 *   - Bước 3: Thu thập toàn bộ giá trị người dùng chọn (tên, mô tả, chế độ riêng tư, README, gitignore, license, thuật toán hash) và gửi tới `/api/github/create`.
 *   - Bước 4: Đánh dấu cần tải lại danh sách repo (`ghReposLoaded = false`), đặt lại form về trống.
 *   - Bước 5: Kiểm tra lại người dùng vẫn còn đăng nhập, báo thành công trên thanh trạng thái, tải lại danh sách repo rồi mở chi tiết repository vừa tạo.
 *   - Bước 6: Nếu xảy ra lỗi thì hiện thông báo lỗi; cuối cùng mở khóa lại nút bấm ở khối `finally`.
 */
$('gh-create-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    if (ghCreateSubmitting || !ghAuthenticated) return;
    ghCreateSubmitting = true;
    const button = $('gh-create-submit');
    button.disabled = true;
    button.textContent = 'Đang tạo repository…';
    hideMsg($('gh-create-error'));
    try {
        const { repository } = await api('/api/github/create', {
            name: $('gh-create-name').value.trim(),
            description: $('gh-create-description').value,
            private: $('gh-create-visibility').value === 'private',
            readme: $('gh-create-readme').checked,
            gitignore: $('gh-create-gitignore').value,
            license: $('gh-create-license').value,
            hash: $('gh-create-hash').value,
        });
        ghReposLoaded = false;
        $('gh-create-form').reset();
        $('gh-create-description-count').textContent = '0 / 350 characters';
        // Phòng trường hợp người dùng đăng xuất trong lúc API đang chạy.
        if (!ghAuthenticated) return;
        setStatus('ok', `Đã tạo repository ${repository.owner}/${repository.name}.`);
        await loadGitHubRepos(true);
        await openGitHubRepo(repository.owner, repository.name);
    } catch (error) {
        showMsg($('gh-create-error'), error.message, true);
    } finally {
        ghCreateSubmitting = false;
        button.disabled = false;
        button.textContent = 'Create repository';
    }
});
