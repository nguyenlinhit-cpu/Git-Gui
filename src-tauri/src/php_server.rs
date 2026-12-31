//! Làm gì: Chạy và dừng máy chủ PHP riêng của ứng dụng desktop.
//! Dùng đến:
//! - desktop/router.php: kiểm tra phiên và chuyển yêu cầu đến ứng dụng web.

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
    /// Làm gì: Khai báo cách gọi bộ tạo số ngẫu nhiên có sẵn của Windows.
    fn BCryptGenRandom(
        h_algorithm: *mut std::ffi::c_void,
        pb_buffer: *mut u8,
        cb_buffer: u32,
        dw_flags: u32,
    ) -> i32;
}

/// Làm gì: Tạo mã bí mật riêng để xác nhận các yêu cầu của phiên desktop.
/// Cách làm:
/// 1. Xin 32 byte ngẫu nhiên từ hệ điều hành; báo lỗi nếu không lấy được.
/// 2. Đổi các byte thành chuỗi ký tự để gửi trong yêu cầu web.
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
    /// Làm gì: Khởi động PHP và chờ máy chủ sẵn sàng nhận yêu cầu.
    /// Cách làm:
    /// 1. Tìm cổng trống trên máy và tạo mã xác nhận phiên.
    /// 2. Chọn cấu hình theo hệ điều hành rồi chạy PHP với thư mục ứng dụng.
    /// 3. Kiểm tra máy chủ trong tối đa năm giây; báo lỗi nếu PHP dừng hoặc chưa sẵn sàng.
    /// Dùng đến: desktop/router.php (nhận yêu cầu của phiên desktop).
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

    /// Làm gì: Kiểm tra máy chủ PHP có nhận đúng phiên desktop hay chưa.
    /// Cách làm:
    /// 1. Kết nối tới địa chỉ PHP với thời gian chờ ngắn.
    /// 2. Gửi yêu cầu kiểm tra kèm mã xác nhận phiên.
    /// 3. Đọc dòng kết quả và xác nhận mã 204, tức yêu cầu thành công và không có nội dung.
    /// Dùng đến: desktop/router.php (nhận yêu cầu của phiên desktop).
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
    /// Làm gì: Dọn tiến trình PHP cùng các tiến trình con khi không còn dùng máy chủ.
    /// Cách làm:
    /// 1. Kiểm tra PHP đã dừng hay chưa.
    /// 2. Nếu còn chạy, dừng cả nhóm tiến trình trên Unix hoặc cây tiến trình trên Windows.
    /// 3. Chờ tiến trình kết thúc để hệ điều hành thu hồi tài nguyên.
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
