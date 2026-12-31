#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]
//! Làm gì: Mở cửa sổ ứng dụng, chạy máy chủ PHP nội bộ và dọn máy chủ khi thoát.
//! Dùng đến:
//! - src-tauri/src/php_server.rs: quản lý máy chủ PHP.
//! - src-tauri/src/open_github_login.rs: mở đúng trang đăng nhập GitHub.
//! - src-tauri/src/session.js: gắn mã xác nhận phiên vào yêu cầu của giao diện.

mod php_server;
mod open_github_login;

use std::{env, sync::Mutex};
use tauri::{webview::NewWindowResponse, Manager, RunEvent, WebviewUrl, WebviewWindowBuilder};

/// Làm gì: Mở ứng dụng và giữ máy chủ PHP hoạt động cùng cửa sổ.
/// Cách làm:
/// 1. Tìm thư mục ứng dụng và PHP đi kèm.
/// 2. Chạy PHP, gắn mã xác nhận phiên và mở cửa sổ giới hạn trong địa chỉ nội bộ.
/// 3. Chỉ mở trình duyệt ngoài cho trang nhập mã GitHub; dừng PHP khi ứng dụng thoát.
/// Dùng đến:
/// - src-tauri/src/php_server.rs: quản lý máy chủ PHP.
/// - src-tauri/src/open_github_login.rs: mở đúng trang đăng nhập GitHub.
/// - src-tauri/src/session.js: gắn mã xác nhận phiên vào yêu cầu của giao diện.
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
