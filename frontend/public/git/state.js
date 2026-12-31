/**
 * Làm gì: Ghi nhớ kho Git, tệp đang chọn và các lượt tải của những vùng làm việc.
 */
'use strict';

let repoCwd = null;          // Đường dẫn tuyệt đối của kho Git đang mở (null nếu chưa mở kho hợp lệ)
let stagedCount = 0;         // Số lượng tệp đã được đưa vào khu vực chờ commit (staged)
let identityReady = false;   // Đánh dấu người dùng đã cấu hình tên & email Git hay chưa
let changesScope = 'all';    // Bộ lọc đang chọn ở tab Thay đổi: 'all' | 'unstaged' | 'staged'
let dirtyMap = new Map();    // Bản đồ lưu trạng thái thay đổi của từng tệp (key: đường dẫn tệp)
let historyCommits = [];     // Danh sách các commit đã tải trong tab Lịch sử
let logLoaded = 0;           // Tổng số commit đã nạp từ server (dùng để tải thêm theo trang)
let logLoadedOnce = false;   // Đánh dấu đã từng tải lịch sử cho repo hiện tại hay chưa
let explorerFiles = [];      // Danh sách tất cả tệp trong cây thư mục Explorer
let explorerLoadedOnce = false; // Đánh dấu đã tải danh sách Explorer cho repo hiện tại hay chưa
const expandedDirs = new Set(); // Tập hợp các đường dẫn thư mục đang được mở rộng trong cây Explorer
let selectedFile = null;     // Đường dẫn tệp đang được chọn để xem mã nguồn / so sánh
let activeCommit = null;     // Mã hash của commit đang được chọn trong danh sách lịch sử
let pendingRestore = null;   // Thông tin đợt khôi phục đang chờ người dùng bấm xác nhận trong hộp thoại

/* --- Các bộ đếm số thứ tự (sequence) chống xung đột khi nhiều yêu cầu mạng trả về không đúng thứ tự --- */
let repoSeq = 0;
let statusSeq = 0;
let logSeq = 0;
let diffSeq = 0;
let codeSeq = 0;
let explorerSeq = 0;
