//! ============================================================================
//! CHỨC NĂNG CỦA FILE:
//!   Quản lý trọn vòng đời của máy chủ web PHP cục bộ (`php -S`) chạy ngầm bên trong
//!   ứng dụng Git GUI Desktop.
//!   Hãy tưởng tượng file này như "bộ máy phát điện mini" gắn sau lưng cửa sổ ứng dụng:
//!   - Tự tìm một cổng mạng trống trên `127.0.0.1` (chỉ máy hiện tại truy cập được).
//!   - Tạo một "mật khẩu phiên ngẫu nhiên" dài 64 ký tự hex chuẩn mật mã học (`GIT_GUI_DESKTOP_TOKEN`).
//!   - Khởi động tiến trình PHP đi kèm ứng dụng (ẩn cửa sổ dòng lệnh đen trên Windows, cô lập nhóm tiến trình trên Linux).
//!   - Liên tục kiểm tra `/desktop-ready` tối đa 5 giây cho tới khi PHP thực sự sẵn sàng nhận yêu cầu.
//!   - Tự động dọn sạch tiến trình PHP và mọi tiến trình con (Git, hộp thoại chọn thư mục...) khi đóng ứng dụng.
//!
//! LIÊN KẾT / GỌI ĐẾN ĐÂU:
//!   - Được gọi từ: `src-tauri/src/main.rs` (`PhpServer::start` lúc khởi động và `Drop` lúc `RunEvent::Exit`).
//!   - Khởi chạy tệp thực thi PHP nhúng với router `desktop/router.php` và thư mục tĩnh `frontend/public`.
//!   - Truyền các biến môi trường cho backend PHP:
//!     + `GIT_GUI_DESKTOP_TOKEN` (kiểm tra trong `desktop/router.php`).
//!     + `GIT_GUI_BUNDLED_GIT` (dùng bởi `\App\Git\GitLocator`).
//!     + `GIT_GUI_BUNDLED_GH` (dùng bởi `\App\GitHub\GitHubCliClient`).
//!     + `PHP_INI_SCAN_DIR=""` (ngăn PHP nạp nhầm cấu hình `.ini` của máy người dùng).
//!   - Gọi HTTP `GET /desktop-ready` tới chính `desktop/router.php` để kiểm tra sẵn sàng.
//!
//! CÁCH HOẠT ĐỘNG TỔNG QUAN:
//!   - Bước 1: Xin hệ điều hành cấp 1 cổng TCP rảnh trên `127.0.0.1:0` và sinh token bí mật bằng `random_token()`.
//!   - Bước 2: Cấu hình lệnh `php -S` tùy biến cho Unix (đặt `extension_dir`, `PHP_CLI_SERVER_WORKERS=2`,
//!             `process_group(0)`) hoặc Windows (đặt `ext/`, `CREATE_NO_WINDOW`, đường dẫn `git.exe`/`gh.exe`).
//!   - Bước 3: Chờ trong vòng lặp tối đa 5 giây (mỗi 40ms kiểm tra 1 lần): nếu PHP chết sớm thì báo lỗi ngay,
//!             nếu `ready()` nhận mã HTTP 204 thì trả về `PhpServer` đã sẵn sàng.
//!   - Bước 4: Khi `PhpServer` bị hủy (`Drop`), gửi `SIGKILL` cho cả nhóm tiến trình (`-pid`) trên Unix
//!             hoặc gọi `taskkill /PID <pid> /T /F` trên Windows để không bao giờ bỏ sót tiến trình chạy ngầm.
//! ============================================================================

use std::{
    io::{self, BufRead, BufReader, Write},
    net::{SocketAddr, TcpListener, TcpStream},
    path::Path,
    process::{Child, Command, Stdio},
    thread,
    time::{Duration, Instant},
};

#[cfg(unix)]
use std::{fs::File, io::Read, os::unix::process::CommandExt};

#[cfg(windows)]
use std::os::windows::process::CommandExt;

/// Cờ Windows API ngăn hiển thị cửa sổ màn hình đen (console window) khi khởi chạy `php.exe` hay `taskkill`.
#[cfg(windows)]
const CREATE_NO_WINDOW: u32 = 0x0800_0000;

// Khai báo liên kết FFI tới thư viện hệ thống `bcrypt.dll` của Windows.
#[cfg(windows)]
#[link(name = "bcrypt")]
extern "system" {
    /// Gọi hàm `BCryptGenRandom` của Windows CNG để sinh chuỗi byte ngẫu nhiên an toàn mật mã học
    /// mà không cần thêm crate bên ngoài.
    fn BCryptGenRandom(
        h_algorithm: *mut std::ffi::c_void,
        pb_buffer: *mut u8,
        cb_buffer: u32,
        dw_flags: u32,
    ) -> i32;
}

/// Tạo mã token bí mật ngẫu nhiên dài 64 ký tự thập lục phân (từ 32 byte = 256 bit ngẫu nhiên).
///
/// - Chức năng: Sinh "chìa khóa xác thực" duy nhất cho mỗi lần mở ứng dụng Desktop,
///   dùng chung giữa WebView (`session.js`) và backend (`desktop/router.php`).
/// - Đầu vào / Đầu ra: Không nhận tham số; trả về `Ok(String)` gồm 64 ký tự hex viết thường,
///   hoặc `Err(io::Error)` nếu hệ điều hành không cấp được dữ liệu ngẫu nhiên.
/// - Gọi đến đâu: Đọc `/dev/urandom` trên Unix/Linux/macOS; gọi `BCryptGenRandom` trên Windows.
/// - Cách hoạt động:
///   Bước 1: Cấp phát mảng 32 byte bằng 0.
///   Bước 2: Điền đầy 32 byte bằng nguồn ngẫu nhiên chuẩn bảo mật của hệ điều hành.
///   Bước 3: Chuyển từng byte sang 2 ký tự hex (`{:02x}`) và ghép thành chuỗi 64 ký tự.
fn random_token() -> io::Result<String> {
    let mut bytes = [0u8; 32];
    #[cfg(unix)]
    {
        // Đọc trực tiếp 32 byte ngẫu nhiên an toàn mật mã từ thiết bị `/dev/urandom` của nhân Unix.
        File::open("/dev/urandom")?.read_exact(&mut bytes)?;
    }
    #[cfg(windows)]
    {
        // Dùng bộ sinh số ngẫu nhiên mặc định của hệ thống Windows (CNG / BCrypt).
        const BCRYPT_USE_SYSTEM_PREFERRED_RNG: u32 = 0x0000_0002;
        let status = unsafe {
            BCryptGenRandom(
                std::ptr::null_mut(),
                bytes.as_mut_ptr(),
                bytes.len() as u32,
                BCRYPT_USE_SYSTEM_PREFERRED_RNG,
            )
        };
        if status != 0 {
            return Err(io::Error::other(format!("BCryptGenRandom loi ({status})")));
        }
    }
    Ok(bytes.iter().map(|byte| format!("{byte:02x}")).collect())
}

/// Đại diện cho tiến trình máy chủ PHP cục bộ đang chạy ngầm của phiên Desktop hiện tại.
///
/// - `child`: Tay cầm quản lý tiến trình con PHP (dùng để kiểm tra sống/chết và tắt khi `Drop`).
/// - `address`: Địa chỉ `127.0.0.1:<port>` mà máy chủ PHP đang lắng nghe.
/// - `token`: Mã bí mật 64 ký tự hex dùng để xác thực header `X-Git-Gui-Desktop`.
pub struct PhpServer {
    child: Child,
    pub address: SocketAddr,
    pub token: String,
}

impl PhpServer {
    /// Khởi động máy chủ PHP tích hợp (`php -S`) và chờ tới khi nó sẵn sàng phục vụ yêu cầu.
    ///
    /// - Chức năng: Bật backend PHP cho ứng dụng Desktop trên một cổng ngẫu nhiên chỉ mở nội bộ,
    ///   cấu hình sẵn môi trường cô lập (PHP/Git/gh nhúng) và kiểm tra sức khỏe `/desktop-ready`.
    /// - Đầu vào / Đầu ra:
    ///   + `project`: Đường dẫn tới thư mục `app/` chứa `frontend/public` và `desktop/router.php`.
    ///   + `php`: Đường dẫn tới tệp thực thi `php` (hoặc `php.exe`).
    ///   + Đầu ra: Trả về `Ok(PhpServer)` khi máy chủ đã phản hồi HTTP 204, hoặc `Err(io::Error)`
    ///     nếu PHP bị thoát lỗi lúc khởi động hoặc quá hạn 5 giây.
    /// - Gọi đến đâu: `TcpListener::bind`, `random_token`, `Command::new(php)`, `Self::ready`,
    ///   router `desktop/router.php`.
    /// - Cách hoạt động:
    ///   Bước 1: Mở tạm `TcpListener` trên `127.0.0.1:0` để hệ điều hành cấp một cổng rảnh rồi đóng lại để PHP dùng.
    ///   Bước 2: Sinh `token` bảo mật bằng `random_token()`.
    ///   Bước 3: Gắn cờ cấu hình riêng cho Unix (2 worker, `process_group(0)` để dễ dọn cả cây tiến trình)
    ///           hoặc Windows (thư mục `ext`, tắt cửa sổ console `CREATE_NO_WINDOW`, xóa `PHP_CLI_SERVER_WORKERS`).
    ///   Bước 4: Chạy `php -S <address> -t frontend/public desktop/router.php` với `PHP_INI_SCAN_DIR=""`
    ///           và `GIT_GUI_DESKTOP_TOKEN=<token>`.
    ///   Bước 5: Lặp tối đa 5 giây (ngủ 40ms mỗi lượt) kiểm tra `try_wait()` (bắt lỗi sập sớm) và `ready()`.
    pub fn start(project: &Path, php: &Path) -> io::Result<Self> {
        // Bind cổng 0 trên 127.0.0.1 để hệ điều hành tự chọn một cổng trống cục bộ; listener tự đóng ngay sau dòng này.
        let address = TcpListener::bind(("127.0.0.1", 0))?.local_addr()?;
        let token = random_token()?;

        let mut command = Command::new(php);

        #[cfg(unix)]
        {
            // Trên Unix: dùng 2 worker để các API đọc/chọn thư mục không chặn nhau,
            // và đặt `process_group(0)` để biến tiến trình PHP thành trưởng nhóm tiến trình riêng.
            command
                .arg("-d")
                .arg(format!("extension_dir={}", project.join("../runtime").display()))
                .arg("-c")
                .arg(project.join("../runtime/php.ini"))
                .env("GIT_GUI_BUNDLED_GIT", project.join("../runtime/git/git"))
                .env("GIT_GUI_BUNDLED_GH", project.join("../runtime/bin/gh"))
                .env("PHP_CLI_SERVER_WORKERS", "2")
                .process_group(0);
        }

        #[cfg(windows)]
        {
            // Trên Windows: PHP CLI server không hỗ trợ fork nhiều worker (`env_remove`),
            // trỏ `extension_dir` vào `runtime\php\ext` và dùng `CREATE_NO_WINDOW` để không bật cửa sổ đen.
            let php_dir = php.parent().unwrap_or_else(|| Path::new("."));
            let runtime_dir = project.parent().unwrap_or(project).join("runtime");
            command
                .arg("-d")
                .arg(format!("extension_dir={}", php_dir.join("ext").display()))
                .arg("-c")
                .arg(php_dir.join("php.ini"))
                .env(
                    "GIT_GUI_BUNDLED_GIT",
                    runtime_dir.join("git").join("cmd").join("git.exe"),
                )
                .env(
                    "GIT_GUI_BUNDLED_GH",
                    runtime_dir.join("gh").join("gh.exe"),
                )
                .env_remove("PHP_CLI_SERVER_WORKERS")
                .creation_flags(CREATE_NO_WINDOW);
        }

        // Khởi chạy tiến trình PHP tích hợp, tắt stdin/stdout (vẫn giữ stderr để thấy log lỗi PHP nếu có).
        let child = command
            .args(["-S", &address.to_string(), "-t"])
            .arg(project.join("frontend/public"))
            .arg(project.join("desktop/router.php"))
            .current_dir(project)
            // Xóa `PHP_INI_SCAN_DIR` để PHP không đọc nhầm cấu hình `.ini` toàn máy gây xung đột extension.
            .env("PHP_INI_SCAN_DIR", "")
            .env("GIT_GUI_DESKTOP_TOKEN", &token)
            .stdin(Stdio::null())
            .stdout(Stdio::null())
            .spawn()?;

        let mut server = Self { child, address, token };
        // Chờ tối đa 5 giây cho đến khi máy chủ PHP phản hồi sẵn sàng trên `/desktop-ready`.
        let deadline = Instant::now() + Duration::from_secs(5);
        while Instant::now() < deadline {
            if let Some(status) = server.child.try_wait()? {
                return Err(io::Error::other(format!("PHP dung khi khoi dong ({status})")));
            }
            if server.ready().unwrap_or(false) {
                return Ok(server);
            }
            thread::sleep(Duration::from_millis(40));
        }
        Err(io::Error::new(io::ErrorKind::TimedOut, "Backend PHP chua san sang"))
    }

    /// Gửi yêu cầu kiểm tra sức khỏe `GET /desktop-ready` tới máy chủ PHP cục bộ.
    ///
    /// - Chức năng: Xác minh máy chủ PHP đã mở cổng, nạp xong `desktop/router.php`
    ///   và xác thực đúng `token` phiên hiện tại hay chưa.
    /// - Đầu vào / Đầu ra: Không nhận tham số ngoài `&self`; trả về `Ok(true)` nếu nhận mã HTTP `204`,
    ///   `Ok(false)` nếu mã khác, hoặc `Err(io::Error)` nếu chưa kết nối/đọc được trong 100ms.
    /// - Gọi đến đâu: `TcpStream::connect_timeout`, endpoint `GET /desktop-ready` trong `desktop/router.php`.
    /// - Cách hoạt động:
    ///   Bước 1: Mở kết nối TCP tới `self.address` với giới hạn thời gian 100ms cho kết nối/đọc/ghi.
    ///   Bước 2: Gửi yêu cầu HTTP/1.1 thô tới `/desktop-ready` kèm header `X-Git-Gui-Desktop: <token>`.
    ///   Bước 3: Đọc dòng đầu tiên của phản hồi (ví dụ `HTTP/1.1 204 No Content`) và kiểm tra mã trạng thái là `"204"`.
    fn ready(&self) -> io::Result<bool> {
        let timeout = Duration::from_millis(100);
        let mut socket = TcpStream::connect_timeout(&self.address, timeout)?;
        socket.set_read_timeout(Some(timeout))?;
        socket.set_write_timeout(Some(timeout))?;
        write!(
            socket,
            "GET /desktop-ready HTTP/1.1\r\nHost: {}\r\nX-Git-Gui-Desktop: {}\r\nConnection: close\r\n\r\n",
            self.address, self.token,
        )?;
        let mut status = String::new();
        BufReader::new(socket).read_line(&mut status)?;
        // Tách theo khoảng trắng: phần tử thứ 0 là "HTTP/1.1", phần tử thứ 1 là mã trạng thái (cần là "204").
        Ok(status.split_whitespace().nth(1) == Some("204"))
    }
}

// Bộ dọn dẹp tự động (`Drop`) của `PhpServer` khi ứng dụng Desktop thoát hoặc khởi động thất bại.
impl Drop for PhpServer {
    /// Đảm bảo tiến trình PHP và toàn bộ tiến trình con của nó đều bị dừng sạch sẽ.
    ///
    /// - Chức năng: Ngăn tình trạng đóng cửa sổ Git GUI rồi nhưng `php`, lệnh `git` hay hộp thoại
    ///   chọn thư mục vẫn còn chạy ngầm gây tốn RAM hoặc khóa tệp.
    /// - Đầu vào / Đầu ra: Tự động được Rust gọi khi giá trị `PhpServer` rời khỏi phạm vi (hoặc bị `take()` lúc `RunEvent::Exit`).
    /// - Gọi đến đâu: `libc::kill(-pid, SIGKILL)` trên Unix; `taskkill /PID <pid> /T /F` và `Child::kill` trên Windows; `Child::wait`.
    /// - Cách hoạt động:
    ///   Bước 1: Kiểm tra `try_wait()`: nếu tiến trình PHP đã tự kết thúc rồi thì không cần làm gì thêm.
    ///   Bước 2: Trên Unix, gửi `SIGKILL` tới `-pid` (dấu trừ nghĩa là toàn bộ nhóm tiến trình mà PHP làm trưởng nhóm).
    ///   Bước 3: Trên Windows, gọi ẩn `taskkill /T /F` để tắt cả cây tiến trình con; nếu thất bại thì rơi về `self.child.kill()`.
    ///   Bước 4: Gọi `self.child.wait()` để thu hồi tiến trình (tránh để lại tiến trình zombie).
    fn drop(&mut self) {
        if !matches!(self.child.try_wait(), Ok(Some(_))) {
            #[cfg(unix)]
            if let Ok(pid) = i32::try_from(self.child.id()) {
                // PHP owns a separate process group, including any active Git command or folder picker.
                unsafe { libc::kill(-pid, libc::SIGKILL) };
            }

            #[cfg(windows)]
            {
                // Dùng `taskkill /T /F` để tiêu diệt cả tiến trình PHP lẫn mọi tiến trình con (git.exe, powershell...).
                let status = Command::new("taskkill")
                    .args(["/PID", &self.child.id().to_string(), "/T", "/F"])
                    .creation_flags(CREATE_NO_WINDOW)
                    .stdin(Stdio::null())
                    .stdout(Stdio::null())
                    .stderr(Stdio::null())
                    .status();
                if !matches!(status, Ok(s) if s.success()) {
                    let _ = self.child.kill();
                }
            }

            // Thu gom trạng thái thoát của tiến trình con để giải phóng tài nguyên hệ điều hành.
            let _ = self.child.wait();
        }
    }
}
