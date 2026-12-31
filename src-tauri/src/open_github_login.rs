//! Làm gì: Kiểm tra và mở trang nhập mã GitHub bằng trình duyệt của máy.

use std::process::Command;

/// Địa chỉ duy nhất được phép mở bằng trình duyệt ngoài (trang nhập mã GitHub Device Flow).
const DEVICE_URL: &str = "https://github.com/login/device";

/// Làm gì: Kiểm tra liên kết có khớp chính xác trang nhập mã GitHub được cho phép hay không.
pub fn is_device_login(url: &tauri::Url) -> bool {
    matches!(url.as_str(), DEVICE_URL | "https://github.com/login/device/")
}

/// Làm gì: Mở trang nhập mã GitHub bằng trình duyệt của máy.
/// Cách làm:
/// 1. Chuẩn bị lệnh mở trang theo hệ điều hành.
/// 2. Chạy lệnh; báo rõ lỗi nếu không mở được hoặc lệnh thất bại.
pub fn open() -> Result<(), String> {
    let mut command = browser_command();
    let status = command
        .status()
        .map_err(|error| format!("Không chạy được trình mở liên kết: {error}"))?;
    if !status.success() {
        return Err(format!("Trình mở liên kết trả về {status}"));
    }
    Ok(())
}

/// Làm gì: Chọn công cụ của hệ điều hành để mở trang nhập mã GitHub.
/// Cách làm:
/// 1. Chọn lệnh mở liên kết cho Windows, macOS hoặc Linux.
/// 2. Gắn địa chỉ GitHub cố định để liên kết từ giao diện không thay đổi được nơi mở.
fn browser_command() -> Command {
    // Trên Windows dùng `rundll32.exe url.dll,FileProtocolHandler` để mở URL bằng trình duyệt mặc định mà không cần qua cmd.exe.
    #[cfg(target_os = "windows")]
    let mut command = {
        let mut command = Command::new("rundll32.exe");
        command.arg("url.dll,FileProtocolHandler");
        command
    };
    // Trên macOS dùng lệnh `open` chuẩn của hệ thống.
    #[cfg(target_os = "macos")]
    let mut command = Command::new("open");
    // Trên Linux/Unix dùng `gio open` (GLib/GTK) đồng bộ với môi trường Tauri GTK.
    #[cfg(not(any(target_os = "windows", target_os = "macos")))]
    let mut command = {
        let mut command = Command::new("gio");
        command.arg("open");
        command
    };
    command.arg(DEVICE_URL);
    command
}

/// Bộ kiểm thử đơn vị (unit tests) xác minh tính bảo mật của `is_device_login` và `browser_command`.
#[cfg(test)]
mod tests {
    use super::*;

    /// Làm gì: Kiểm tra chỉ hai dạng địa chỉ nhập mã GitHub hợp lệ được chấp nhận.
    /// Cách làm:
    /// 1. Thử địa chỉ đúng, có và không có dấu gạch cuối.
    /// 2. Thử các địa chỉ sai tên miền, giao thức hoặc có thông tin thừa và xác nhận bị từ chối.
    #[test]
    fn only_github_device_login_can_launch_a_browser() {
        for url in [DEVICE_URL, "https://github.com/login/device/"] {
            assert!(is_device_login(&url.parse().unwrap()));
        }
        for url in [
            "http://github.com/login/device",
            "https://github.com.evil.test/login/device",
            "https://github.com/login/device?redirect=evil",
            "https://user@github.com/login/device",
            "https://github.com:444/login/device",
            "https://github.com/other",
            "file:///tmp/test",
        ] {
            assert!(!is_device_login(&url.parse().unwrap()), "{url}");
        }
    }

    /// Làm gì: Kiểm tra lệnh mở trình duyệt luôn nhận địa chỉ GitHub cố định.
    /// Cách làm:
    /// 1. Lấy lệnh sẽ chạy và kiểm tra địa chỉ cuối cùng.
    /// 2. Trên Linux, kiểm tra thêm công cụ và thao tác mở liên kết.
    #[test]
    fn browser_receives_the_fixed_device_url() {
        let command = browser_command();
        assert_eq!(command.get_args().last().unwrap(), DEVICE_URL);
        #[cfg(target_os = "linux")]
        {
            assert_eq!(command.get_program(), "gio");
            assert_eq!(command.get_args().next().unwrap(), "open");
        }
    }
}
