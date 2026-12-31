/**
 * Làm gì: Ghi nhớ tài khoản, danh sách kho và lượt mở kho GitHub đang có hiệu lực.
 */
'use strict';

// Bộ hẹn giờ gọi lại /api/github/device/poll trong lúc chờ người dùng xác nhận đăng nhập trên trình duyệt.
let ghPollTimer = null;
// Bộ đếm mỗi 1 giây để cập nhật đồng hồ đếm ngược thời hạn mã Device Flow.
let ghCountdownTimer = null;
// Mốc thời gian (mili-giây) mà mã đăng nhập Device Flow sẽ hết hạn.
let ghPendingExpiresAt = 0;
// Khoảng nghỉ (giây) tối thiểu giữa hai lần hỏi server khi chờ đăng nhập Device Flow.
let ghPollIntervalSec = 5;
// Cờ báo người dùng đang mở ô chỉnh sửa OAuth Client ID thủ công.
let ghEditingClientId = false;
// Trạng thái toàn cục cho biết hiện đã đăng nhập tài khoản GitHub hay chưa.
let ghAuthenticated = false;
// Danh sách các repository đã tải về (của tài khoản hiện tại hoặc của hồ sơ đang xem).
let ghRepos = [];
// Cờ đánh dấu đã tải xong danh sách repository của chính tài khoản để tránh tải lặp không cần thiết.
let ghReposLoaded = false;
// Số thứ tự phiên tải danh sách repo, dùng để bỏ qua phản hồi mạng đến muộn (chống race condition).
let ghReposSeq = 0;
// Thông tin hồ sơ người dùng GitHub khác đang xem (nếu khác null, đang duyệt repo công khai của người đó).
let ghProfile = null;
// Thông tin chi tiết của repository đang mở trong màn hình chi tiết.
let ghActiveRepo = null; // { owner, repo, branch, path, cloneUrl, htmlUrl, entries }
// Số thứ tự phiên tải màn hình chi tiết repo/tệp để loại bỏ kết quả cũ khi bấm chuyển nhanh.
let ghDetailSeq = 0;

// Bảng màu mặc định của các ngôn ngữ lập trình phổ biến (dùng làm màu dự phòng cho thanh tỷ lệ ngôn ngữ).
const GH_LANG_COLORS = {
    PHP: '#4F5D95',
    JavaScript: '#f1e05a',
    TypeScript: '#3178c6',
    HTML: '#e34c26',
    CSS: '#563d7c',
    SCSS: '#c6538c',
    Nix: '#7e7eff',
    Dockerfile: '#384d54',
    Shell: '#89e051',
    Python: '#3572A5',
    Rust: '#dea584',
    Go: '#00ADD8',
    Java: '#b07219',
    'C#': '#178600',
    'C++': '#f34b7d',
    C: '#555555',
    Ruby: '#701516',
    Vue: '#41b883',
    Svelte: '#ff3e00',
    SQL: '#e38c00',
    PowerShell: '#012456',
};
