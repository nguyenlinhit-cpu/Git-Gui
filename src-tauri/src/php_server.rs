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

#[cfg(windows)]
const CREATE_NO_WINDOW: u32 = 0x0800_0000;

#[cfg(windows)]
#[link(name = "bcrypt")]
extern "system" {
    fn BCryptGenRandom(
        h_algorithm: *mut std::ffi::c_void,
        pb_buffer: *mut u8,
        cb_buffer: u32,
        dw_flags: u32,
    ) -> i32;
}

fn random_token() -> io::Result<String> {
    let mut bytes = [0u8; 32];
    #[cfg(unix)]
    {
        File::open("/dev/urandom")?.read_exact(&mut bytes)?;
    }
    #[cfg(windows)]
    {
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

pub struct PhpServer {
    child: Child,
    pub address: SocketAddr,
    pub token: String,
}

impl PhpServer {
    pub fn start(project: &Path, php: &Path) -> io::Result<Self> {
        let address = TcpListener::bind(("127.0.0.1", 0))?.local_addr()?;
        let token = random_token()?;

        let mut command = Command::new(php);

        #[cfg(unix)]
        {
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

        let child = command
            .args(["-S", &address.to_string(), "-t"])
            .arg(project.join("frontend/public"))
            .arg(project.join("desktop/router.php"))
            .current_dir(project)
            .env("PHP_INI_SCAN_DIR", "")
            .env("GIT_GUI_DESKTOP_TOKEN", &token)
            .stdin(Stdio::null())
            .stdout(Stdio::null())
            .spawn()?;

        let mut server = Self { child, address, token };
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
        Ok(status.split_whitespace().nth(1) == Some("204"))
    }
}

impl Drop for PhpServer {
    fn drop(&mut self) {
        if !matches!(self.child.try_wait(), Ok(Some(_))) {
            #[cfg(unix)]
            if let Ok(pid) = i32::try_from(self.child.id()) {
                // PHP owns a separate process group, including any active Git command or folder picker.
                unsafe { libc::kill(-pid, libc::SIGKILL) };
            }

            #[cfg(windows)]
            {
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

            let _ = self.child.wait();
        }
    }
}
