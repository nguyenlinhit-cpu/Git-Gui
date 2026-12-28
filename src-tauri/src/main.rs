#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]
mod php_server;
mod open_github_login;

use std::{env, sync::Mutex};
use tauri::{webview::NewWindowResponse, Manager, RunEvent, WebviewUrl, WebviewWindowBuilder};

fn main() -> Result<(), Box<dyn std::error::Error>> {
    let executable = env::current_exe()?;
    let root = executable.parent().ok_or("Không tìm thấy thư mục ứng dụng")?;
    let project = root.join("app");
    let php = if cfg!(windows) {
        root.join("runtime").join("php").join("php.exe")
    } else {
        root.join("runtime/php")
    };
    let app = tauri::Builder::default()
        .setup(move |app| {
            let server = php_server::PhpServer::start(&project, &php)?;
            let url = format!("http://{}/", server.address).parse::<tauri::Url>()?;
            let origin = url.origin();
            let script = include_str!("session.js")
                .replace("__DESKTOP_ORIGIN__", &origin.ascii_serialization())
                .replace("__DESKTOP_TOKEN__", &server.token);
            let allowed_origin = origin.clone();
            let browser_app = app.handle().clone();
            WebviewWindowBuilder::new(app, "main", WebviewUrl::External(url))
                .title("Git GUI")
                .inner_size(1280.0, 820.0)
                .min_inner_size(760.0, 560.0)
                .initialization_script(script)
                .on_navigation(move |destination| destination.origin() == allowed_origin)
                .on_new_window(move |destination, _| {
                    if open_github_login::is_device_login(&destination) {
                        let app = browser_app.clone();
                        std::thread::spawn(move || {
                            if let Err(error) = open_github_login::open() {
                                eprintln!("Không mở được trình duyệt đăng nhập GitHub: {error}");
                                if let Some(window) = app.get_webview_window("main") {
                                    if let Err(error) = window.eval("alert('Không mở được trình duyệt. Hãy mở https://github.com/login/device trong trình duyệt và nhập mã xác nhận.');") {
                                        eprintln!("Không hiển thị được lỗi mở trình duyệt: {error}");
                                    }
                                }
                            }
                        });
                    }
                    NewWindowResponse::Deny
                })
                .build()?;
            app.manage(Mutex::new(Some(server)));
            Ok(())
        })
        .build(tauri::generate_context!())?;
    app.run(|handle, event| {
        if let RunEvent::Exit = event {
            if let Some(server) = handle.try_state::<Mutex<Option<php_server::PhpServer>>>() {
                server.lock().expect("PHP server state poisoned").take();
            }
        }
    });
    Ok(())
}
