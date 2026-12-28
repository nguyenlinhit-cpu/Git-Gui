//! ============================================================================
//! CHỨC NĂNG CỦA FILE:
//!   Module chuyên trách việc kiểm tra và mở trình duyệt mặc định của hệ điều hành
//!   cho duy nhất một địa chỉ an toàn là trang đăng nhập thiết bị GitHub
//!   (`https://github.com/login/device`).
//!   Vì lý do bảo mật (tránh bị lợi dụng để mở liên kết độc hại hoặc tệp tin cục bộ `file://`),
//!   module này KHÔNG BAO GIỜ truyền URL tùy ý từ giao diện vào lệnh hệ điều hành,
//!   mà luôn đối chiếu chặt chẽ rồi truyền hằng số URL cố định `DEVICE_URL`.
//!
//! LIÊN KẾT / GỌI ĐẾN ĐÂU:
//!   - Được gọi từ: callback `.on_new_window(...)` trong `src-tauri/src/main.rs` khi người dùng
//!     bấm vào liên kết mở trang nhập mã xác nhận đăng nhập GitHub.
//!   - Gọi tới lệnh mở liên kết của từng hệ điều hành thông qua `std::process::Command`:
//!     + Windows: `rundll32.exe url.dll,FileProtocolHandler <DEVICE_URL>`
//!     + macOS: `open <DEVICE_URL>`
//!     + Linux/Unix khác: `gio open <DEVICE_URL>`
//!
//! CÁCH HOẠT ĐỘNG TỔNG QUAN:
//!   - Bước 1: `is_device_login(&url)` kiểm tra URL yêu cầu có khớp chính xác với trang
//!             GitHub Device Login (có hoặc không có dấu `/` cuối) hay không.
//!   - Bước 2: Nếu khớp, `main.rs` gọi `open()` trên một luồng riêng.
//!   - Bước 3: `open()` gọi `browser_command()` để dựng lệnh phù hợp hệ điều hành với hằng số `DEVICE_URL`,
//!             thực thi và trả về `Ok(())` hoặc thông báo lỗi tiếng Việt dễ hiểu.
//! ============================================================================

use std::process::Command;

/// Địa chỉ duy nhất được phép mở bằng trình duyệt ngoài (trang nhập mã GitHub Device Flow).
const DEVICE_URL: &str = "https://github.com/login/device";

/// Kiểm tra một URL có phải đúng là trang đăng nhập thiết bị GitHub hay không.
///
/// - Chức năng: Chặn tuyệt đối các URL giả mạo (sai giao thức `http://`, gắn query `?redirect=...`,
///   sai tên miền, sai cổng, chứa `user@`, hay `file://`).
/// - Đầu vào / Đầu ra: Nhận `url: &tauri::Url`; trả về `true` nếu khớp chính xác `DEVICE_URL`
///   (có hoặc không có dấu `/` ở cuối), ngược lại trả về `false`.
/// - Gọi đến đâu: `url.as_str()`, macro `matches!`.
/// - Cách hoạt động: So sánh chuỗi URL đầy đủ đã chuẩn hóa với đúng 2 giá trị hợp lệ duy nhất.
pub fn is_device_login(url: &tauri::Url) -> bool {
    matches!(url.as_str(), DEVICE_URL | "https://github.com/login/device/")
}

/// Mở trang đăng nhập thiết bị GitHub (`DEVICE_URL`) bằng trình duyệt mặc định của máy.
///
/// - Chức năng: Thực thi lệnh hệ điều hành để bật trình duyệt ngoài cho người dùng nhập mã xác nhận GitHub.
/// - Đầu vào / Đầu ra: Không nhận tham số URL (luôn dùng hằng số cố định để an toàn tuyệt đối);
///   trả về `Ok(())` nếu mở thành công hoặc `Err(String)` mô tả lý do lỗi.
/// - Gọi đến đâu: `browser_command`, `Command::status`.
/// - Cách hoạt động:
///   Bước 1: Lấy đối tượng `Command` tương ứng hệ điều hành từ `browser_command()`.
///   Bước 2: Chạy lệnh và chờ mã thoát; nếu không khởi chạy được lệnh -> báo lỗi không chạy được trình mở liên kết.
///   Bước 3: Nếu mã thoát không thành công (`!status.success()`) -> trả về lỗi kèm mã trạng thái.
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

/// Tạo lệnh hệ điều hành (`Command`) tương ứng để mở `DEVICE_URL` theo từng nền tảng.
///
/// - Chức năng: Tách riêng logic chọn công cụ mở URL cho Windows, macOS và Linux để dễ bảo trì và viết unit test.
/// - Đầu vào / Đầu ra: Không nhận tham số; trả về `std::process::Command` đã gắn sẵn tham số `DEVICE_URL`.
/// - Gọi đến đâu: `Command::new` (`rundll32.exe` trên Windows, `open` trên macOS, `gio open` trên Linux/Unix).
/// - Cách hoạt động:
///   Bước 1: Biên dịch có điều kiện (`#[cfg(...)]`) để chọn đúng chương trình mở URL của hệ điều hành đích.
///   Bước 2: Gắn hằng số `DEVICE_URL` làm tham số cuối cùng và trả về `command`.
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

    /// Kiểm thử: Chỉ đúng trang GitHub Device Login (HTTPS, không query/port/user lạ) mới được phép mở trình duyệt.
    ///
    /// - Chức năng: Đảm bảo 2 dạng URL hợp lệ trả `true` và 7 dạng URL giả mạo/nguy hiểm đều trả `false`.
    /// - Đầu vào / Đầu ra: Không nhận tham số; panic nếu có bất kỳ assertion nào sai.
    /// - Gọi đến đâu: `is_device_login`.
    /// - Cách hoạt động: Lần lượt parse các URL mẫu hợp lệ và bất hợp lệ rồi kiểm tra kết quả trả về.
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

    /// Kiểm thử: Lệnh mở trình duyệt luôn nhận tham số cuối là hằng số cố định `DEVICE_URL`.
    ///
    /// - Chức năng: Xác nhận `browser_command()` gắn đúng đích `DEVICE_URL` (và trên Linux dùng đúng `gio open`).
    /// - Đầu vào / Đầu ra: Không nhận tham số; panic nếu chương trình hoặc tham số lệnh bị sai lệch.
    /// - Gọi đến đâu: `browser_command`.
    /// - Cách hoạt động: Gọi `browser_command()`, kiểm tra tham số cuối cùng và kiểm tra thêm `gio`/`open` trên Linux.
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
