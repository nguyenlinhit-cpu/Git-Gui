#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]
//! ============================================================================
//! CHỨC NĂNG CỦA FILE:
//!   Đây là điểm khởi đầu (entry point) của ứng dụng Git GUI Desktop xây dựng trên Tauri (Rust).
//!   Hãy hình dung file này như "nhạc trưởng" điều phối toàn bộ cửa sổ ứng dụng:
//!   khi người dùng nhấp đúp mở Git GUI, file này sẽ tự động bật máy chủ PHP nội bộ chạy ngầm,
//!   mở một cửa sổ trình duyệt nhúng (WebView) trỏ vào đúng địa chỉ máy chủ đó, tiêm sẵn mã
//!   xác thực phiên làm việc để bảo mật, khóa không cho cửa sổ đi lạc ra trang web ngoài,
//!   chỉ cho phép mở trình duyệt hệ thống đúng lúc đăng nhập GitHub Device Login,
//!   và tắt sạch máy chủ PHP khi người dùng đóng ứng dụng.
//!
//! LIÊN KẾT / GỌI ĐẾN ĐÂU:
//!   - Được hệ điều hành chạy trực tiếp khi khởi động file thực thi `git-gui-desktop` (hoặc `.exe`).
//!   - Gọi tới các module nội bộ:
//!     + `php_server::PhpServer::start` (`src-tauri/src/php_server.rs`): khởi động máy chủ PHP cục bộ.
//!     + `open_github_login::{is_device_login, open}` (`src-tauri/src/open_github_login.rs`): kiểm tra và mở trình duyệt cho GitHub Device Login.
//!     + `include_str!("session.js")` (`src-tauri/src/session.js`): nhúng script tự động gắn header xác thực `X-Git-Gui-Desktop` vào các lệnh `fetch('/api/...')`.
//!   - Tương tác với thư viện `tauri` (`Builder`, `WebviewWindowBuilder`, `RunEvent`).
//!
//! CÁCH HOẠT ĐỘNG TỔNG QUAN:
//!   - Bước 1: Dò vị trí file chạy hiện tại để suy ra đường dẫn thư mục `app/` và tệp thực thi `php` đi kèm.
//!   - Bước 2: Trong `.setup(...)`, khởi chạy `PhpServer`, lấy địa chỉ `http://127.0.0.1:<port>/` và token bí mật.
//!   - Bước 3: Thay thế các chuỗi giữ chỗ trong `session.js` bằng origin và token thật để làm `initialization_script`.
//!   - Bước 4: Tạo cửa sổ chính `"main"` (1280x820, tối thiểu 760x560), khóa điều hướng (`on_navigation`)
//!             chỉ trong cùng origin nội bộ và chặn cửa sổ bật lên (`on_new_window`), chỉ mở trình duyệt ngoài
//!             nếu đúng đường dẫn đăng nhập thiết bị GitHub.
//!   - Bước 5: Lưu `PhpServer` vào trạng thái quản lý của Tauri (`app.manage`) và trong sự kiện `RunEvent::Exit`
//!             lấy ra để kích hoạt `Drop`, đảm bảo tiến trình PHP bị tắt gọn gàng khi đóng app.
//! ============================================================================

mod php_server;
mod open_github_login;

use std::{env, sync::Mutex};
use tauri::{webview::NewWindowResponse, Manager, RunEvent, WebviewUrl, WebviewWindowBuilder};

/// Hàm chính khởi chạy ứng dụng Git GUI Desktop.
///
/// - Chức năng: Xác định đường dẫn ứng dụng & PHP nhúng, khởi tạo vòng đời Tauri,
///   bật máy chủ PHP cục bộ, dựng cửa sổ giao diện an toàn và dọn dẹp tài nguyên khi thoát.
/// - Đầu vào / Đầu ra: Không nhận tham số trực tiếp (đọc đường dẫn thực thi từ hệ điều hành);
///   trả về `Ok(())` khi ứng dụng đóng bình thường hoặc `Err(...)` nếu khởi động thất bại.
/// - Gọi đến đâu: `env::current_exe`, `php_server::PhpServer::start`, `tauri::Builder`,
///   `WebviewWindowBuilder`, `open_github_login::is_device_login`, `open_github_login::open`,
///   `include_str!("session.js")`, `app.manage`, `app.run`.
/// - Cách hoạt động:
///   Bước 1: Lấy đường dẫn thư mục gốc chứa file chạy, suy ra đường dẫn `app` và `runtime/php` (hoặc `runtime\php\php.exe` trên Windows).
///   Bước 2: Cấu hình Tauri Builder với callback `.setup(...)` để bật `PhpServer`, chuẩn bị `session.js`
///           đã điền sẵn origin + token, và mở cửa sổ WebView chính có gắn hàng rào bảo mật.
///   Bước 3: Chạy vòng lặp sự kiện `app.run(...)`; khi nhận `RunEvent::Exit`, giải phóng `PhpServer`
///           khỏi `Mutex<Option<PhpServer>>` để hàm `Drop` tự động kết thúc tiến trình PHP nền.
fn main() -> Result<(), Box<dyn std::error::Error>> {
    // Xác định thư mục chứa file thực thi hiện tại để định vị `app/` và `runtime/php` tương đối theo gói cài đặt.
    let executable = env::current_exe()?;
    let root = executable.parent().ok_or("Không tìm thấy thư mục ứng dụng")?;
    let project = root.join("app");
    // Trên Windows PHP nằm trong `runtime\php\php.exe`, còn Linux/Unix là `runtime/php`.
    let php = if cfg!(windows) {
        root.join("runtime").join("php").join("php.exe")
    } else {
        root.join("runtime/php")
    };
    let app = tauri::Builder::default()
        .setup(move |app| {
            // Khởi động máy chủ PHP cục bộ trên cổng ngẫu nhiên và tạo mã token bí mật cho phiên này.
            let server = php_server::PhpServer::start(&project, &php)?;
            let url = format!("http://{}/", server.address).parse::<tauri::Url>()?;
            let origin = url.origin();
            // Nạp mã JS từ `session.js` lúc biên dịch và điền origin + token thật để tiêm vào mọi trang của WebView.
            let script = include_str!("session.js")
                .replace("__DESKTOP_ORIGIN__", &origin.ascii_serialization())
                .replace("__DESKTOP_TOKEN__", &server.token);
            let allowed_origin = origin.clone();
            let browser_app = app.handle().clone();
            // Xây dựng cửa sổ chính hiển thị giao diện web từ máy chủ PHP nội bộ.
            WebviewWindowBuilder::new(app, "main", WebviewUrl::External(url))
                .title("Git GUI")
                .inner_size(1280.0, 820.0)
                .min_inner_size(760.0, 560.0)
                .initialization_script(script)
                // Hàng rào bảo mật 1: Chỉ cho phép WebView điều hướng trong đúng origin nội bộ (127.0.0.1:<port>).
                .on_navigation(move |destination| destination.origin() == allowed_origin)
                // Hàng rào bảo mật 2: Chặn mọi yêu cầu mở cửa sổ mới; ngoại lệ duy nhất là trang GitHub Device Login
                // thì mở bằng trình duyệt mặc định của hệ điều hành trên luồng nền riêng (tránh đơ giao diện).
                .on_new_window(move |destination, _| {
                    if open_github_login::is_device_login(&destination) {
                        let app = browser_app.clone();
                        std::thread::spawn(move || {
                            if let Err(error) = open_github_login::open() {
                                eprintln!("Không mở được trình duyệt đăng nhập GitHub: {error}");
                                // Nếu không tự mở được trình duyệt, hiện thông báo hướng dẫn người dùng tự mở đường dẫn.
                                if let Some(window) = app.get_webview_window("main") {
                                    if let Err(error) = window.eval("alert('Không mở được trình duyệt. Hãy mở https://github.com/login/device trong trình duyệt và nhập mã xác nhận.');") {
                                        eprintln!("Không hiển thị được lỗi mở trình duyệt: {error}");
                                    }
                                }
                            }
                        });
                    }
                    // Luôn từ chối mở cửa sổ WebView phụ bên trong ứng dụng.
                    NewWindowResponse::Deny
                })
                .build()?;
            // Lưu `PhpServer` vào state toàn cục của Tauri để giữ máy chủ sống suốt phiên chạy và tắt đúng lúc khi thoát.
            app.manage(Mutex::new(Some(server)));
            Ok(())
        })
        .build(tauri::generate_context!())?;
    app.run(|handle, event| {
        // Khi ứng dụng chuẩn bị thoát hẳn, lấy `PhpServer` ra khỏi Option (`take()`) để kích hoạt `Drop::drop` tắt PHP.
        if let RunEvent::Exit = event {
            if let Some(server) = handle.try_state::<Mutex<Option<php_server::PhpServer>>>() {
                server.lock().expect("PHP server state poisoned").take();
            }
        }
    });
    Ok(())
}
