use std::{
    fs::File,
    io::{self, BufRead, BufReader, Read, Write},
    net::{SocketAddr, TcpListener, TcpStream},
    os::unix::process::CommandExt,
    path::Path,
    process::{Child, Command, Stdio},
    thread,
    time::{Duration, Instant},
};

pub struct PhpServer {
    child: Child,
    pub address: SocketAddr,
    pub token: String,
}

impl PhpServer {
    pub fn start(project: &Path, php: &Path) -> io::Result<Self> {
        let address = TcpListener::bind(("127.0.0.1", 0))?.local_addr()?;
        let mut bytes = [0; 32];
        File::open("/dev/urandom")?.read_exact(&mut bytes)?;
        let token = bytes.iter().map(|byte| format!("{byte:02x}")).collect::<String>();

        let child = Command::new(php)
            .arg("-d")
            .arg(format!("extension_dir={}", project.join("../runtime").display()))
            .arg("-c")
            .arg(project.join("../runtime/php.ini"))
            .args(["-S", &address.to_string(), "-t"])
            .arg(project.join("frontend/public"))
            .arg(project.join("desktop/router.php"))
            .current_dir(project)
            .env_remove("PHP_CLI_SERVER_WORKERS")
            .env("PHP_INI_SCAN_DIR", "")
            .env("GIT_GUI_DESKTOP_TOKEN", &token)
            .env("GIT_GUI_BUNDLED_GIT", project.join("../runtime/git/git"))
            .stdin(Stdio::null())
            .stdout(Stdio::null())
            .process_group(0)
            .spawn()?;

        let mut server = Self { child, address, token };
        let deadline = Instant::now() + Duration::from_secs(5);
        while Instant::now() < deadline {
            if let Some(status) = server.child.try_wait()? {
                return Err(io::Error::other(format!("PHP dừng khi khởi động ({status})")));
            }
            if server.ready().unwrap_or(false) {
                return Ok(server);
            }
            thread::sleep(Duration::from_millis(40));
        }
        Err(io::Error::new(io::ErrorKind::TimedOut, "Backend PHP chưa sẵn sàng"))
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
            if let Ok(pid) = i32::try_from(self.child.id()) {
                // PHP owns a separate process group, including any active Git command or folder picker.
                unsafe { libc::kill(-pid, libc::SIGKILL) };
            }
            let _ = self.child.wait();
        }
    }
}
