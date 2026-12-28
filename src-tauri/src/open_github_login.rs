use std::process::Command;

const DEVICE_URL: &str = "https://github.com/login/device";

pub fn is_device_login(url: &tauri::Url) -> bool {
    matches!(url.as_str(), DEVICE_URL | "https://github.com/login/device/")
}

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

fn browser_command() -> Command {
    #[cfg(target_os = "windows")]
    let mut command = {
        let mut command = Command::new("rundll32.exe");
        command.arg("url.dll,FileProtocolHandler");
        command
    };
    #[cfg(target_os = "macos")]
    let mut command = Command::new("open");
    #[cfg(not(any(target_os = "windows", target_os = "macos")))]
    let mut command = {
        let mut command = Command::new("gio");
        command.arg("open");
        command
    };
    command.arg(DEVICE_URL);
    command
}

#[cfg(test)]
mod tests {
    use super::*;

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
