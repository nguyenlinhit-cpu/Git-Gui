# Git GUI Desktop

Ứng dụng Git trên Linux viết bằng **Zig 0.17.1** và **GTK 3**. Chương trình mở cửa sổ native, gọi Git CLI trực tiếp trên máy và không khởi động máy chủ HTTP.

## Chạy bằng Docker

Trên Linux với Docker và phiên đồ họa Wayland hoặc X11, build image từ thư mục mã nguồn:

```bash
docker build -t git-gui:local .
```

Đặt `workspace` thành đường dẫn tuyệt đối đến thư mục chứa các repo bạn muốn chọn trong hộp thoại **Mở thư mục…**. Đặt `repo` thành đường dẫn mở lúc khởi chạy, nằm trong `workspace`. Docker chạy ứng dụng bằng UID/GID hiện tại để giữ quyền sở hữu khi Git ghi tệp. Thư mục cấu hình riêng giữ danh tính Git đã lưu qua các lần chạy.

```bash
workspace="$HOME/Downloads"
repo="$workspace/git-gui"
config="$HOME/.local/share/git-gui-docker"
mkdir -p "$config"
```

Với Wayland, chạy từ terminal trong phiên đồ họa:

```bash
socket=${WAYLAND_DISPLAY:-wayland-0}
case "$socket" in
  /*) ;;
  *) socket="$XDG_RUNTIME_DIR/$socket" ;;
esac

docker run --rm \
  --user "$(id -u):$(id -g)" \
  --env GDK_BACKEND=wayland --env XDG_RUNTIME_DIR=/tmp --env WAYLAND_DISPLAY=git-gui.wayland \
  --mount "type=bind,src=$socket,dst=/tmp/git-gui.wayland,readonly" \
  --mount "type=bind,src=$workspace,dst=$workspace" \
  --workdir "$repo" --env "GIT_GUI_ALLOWED_ROOTS=$workspace" \
  --mount "type=bind,src=$config,dst=/config" \
  git-gui:local
```

Với X11 hoặc XWayland có tệp xác thực, dùng lệnh sau trong cùng terminal:

```bash
docker run --rm \
  --user "$(id -u):$(id -g)" \
  --hostname "$(uname -n)" \
  --env DISPLAY --env XAUTHLOCALHOSTNAME --env GDK_BACKEND=x11 \
  --env XAUTHORITY=/tmp/git-gui.xauth \
  --mount "type=bind,src=${XAUTHORITY:-$HOME/.Xauthority},dst=/tmp/git-gui.xauth,readonly" \
  --mount "type=bind,src=/tmp/.X11-unix,dst=/tmp/.X11-unix,readonly" \
  --mount "type=bind,src=$workspace,dst=$workspace" \
  --workdir "$repo" --env "GIT_GUI_ALLOWED_ROOTS=$workspace" \
  --mount "type=bind,src=$config,dst=/config" \
  git-gui:local
```

Hộp thoại duyệt các thư mục dự án trong `workspace`, và các thao tác Git ghi trực tiếp vào đó. Để mở dự án ở vị trí khác, chọn thư mục chứa dự án đó làm `workspace` rồi khởi chạy lại container. Docker dùng Zig và thư viện phát triển ở giai đoạn build, cùng Git, GitHub CLI và GTK ở giai đoạn chạy.

## Chạy với Nix

```bash
nix develop
./run-local.sh
```

Hoặc chạy `nix develop --command zig build run` từ thư mục dự án. Cần phiên đồ họa Wayland hoặc X11. Flake khóa phiên bản nixpkgs cung cấp Zig 0.17.1.

## Chạy không dùng Nix

Cài Zig 0.17.1, Git, GNU coreutils, pkg-config và GTK 3 kèm tệp phát triển (trên Debian/Ubuntu là `libgtk-3-dev`). Sau đó chạy

```bash
zig build
./zig-out/bin/git-gui
```

Có thể gọi tệp thực thi từ thư mục khác để mở repo tại đó. Máy chạy cần có thư viện GTK 3, Git và coreutils.

## Sử dụng

- **Mở thư mục…** mở hộp thoại của hệ điều hành. Với thư mục chưa có Git, chọn **Khởi tạo Git** để tạo nhánh main.
- **Clone…** có trên trang **GitHub** và trên thanh chính khi chưa mở repo. Nhập URL HTTPS, địa chỉ SSH hoặc đường dẫn repo cục bộ cùng đường dẫn thư mục đích mới trong một thư mục cha được phép. Ứng dụng mở bản sao ngay khi hoàn tất.
- Bấm biểu tượng hình người ở cuối thanh bên trái để mở **Tài khoản GitHub**. Chọn **Đăng nhập bằng trình duyệt**, sao chép mã một lần, mở `https://github.com/login/device` rồi nhập mã và xác nhận. Nếu Docker không mở được trình duyệt, mở địa chỉ đó trên máy chủ. **Đăng xuất** kết thúc phiên GitHub CLI của tài khoản đang hiển thị. Nếu dùng `GH_TOKEN` hoặc `GITHUB_TOKEN`, hãy bỏ biến đó khỏi môi trường trước khi mở lại ứng dụng. Chọn **Cấu hình Git HTTPS** để dùng `gh` làm trình trợ giúp xác thực GitHub trong cấu hình Git toàn cục.
- Xem trạng thái ở khung trái. Chọn tệp trong cây Explorer để đọc mã UTF-8 tối đa 512 KiB, xem cú pháp có tô màu, blame theo dòng hoặc stage tệp. Trong **Code & Blame**, bấm vào một dòng để xem tác giả, ngày, mã rút gọn và tiêu đề commit. Để trống cả hai ô dòng để xem toàn bộ blame.
- Mở **Commit & History** bằng biểu tượng thứ hai bên trái. **Chưa stage** và **Đã stage** hiển thị diff hai cột cho toàn repo. Chọn **Add tất cả** để đưa cả tệp mới và tệp đã xóa vào index.
- Biểu tượng **GitHub** dưới biểu tượng nhánh mở hồ sơ của tài khoản đang dùng trong GitHub CLI ngay trong ứng dụng. Chọn **Xem tất cả repo** để xem danh sách, **Tải thêm** để lấy trang kế tiếp hoặc bấm tên repo để mở phần chi tiết. **Làm mới** tải lại trang hồ sơ.
- Thanh công cụ trên trang **GitHub** có **Clone**, **Fetch**, **Pull** và **Push**. Fetch giữ nguyên thư mục làm việc, Pull cập nhật theo fast-forward và Push dùng cấu hình Git. Repo khởi tạo thủ công cần được cấu hình remote trước, ví dụ `git remote add origin <URL>`.
- Nhập nội dung và chọn **Commit**. **Lưu danh tính toàn cục** thay đổi tên và email Git của người dùng sau khi xác nhận.
- **Lịch sử** hiển thị 50 commit gần nhất. **Tải thêm** tăng số commit hiển thị đến 1.000. Chọn hai mã A và B để so sánh, hoặc chọn **Xem B** để xem thay đổi của một commit.
- Khôi phục về A cập nhật index và thư mục làm việc sau khi xác nhận, giữ nguyên HEAD. Git GUI chặn khi phạm vi đã chọn có thay đổi chưa commit hoặc có nguy cơ ghi đè tệp chưa được theo dõi.
- Nhấn **Kiểm tra** sau khi thay đổi repo từ bên ngoài. Cửa sổ có thể tạm ngừng phản hồi khi làm mới trạng thái và lịch sử của repo lớn.

Ứng dụng cho phép mở thư mục khởi chạy và HOME. Để thêm vị trí, chạy `GIT_GUI_ALLOWED_ROOTS=/mnt/code:/srv/git ./zig-out/bin/git-gui`. Chỉ mở repo đáng tin cậy vì Git có thể chạy hook.

Đăng nhập GitHub cần `gh` trong `PATH`. Docker và Nix cung cấp sẵn `gh`. Với bản cài khác, cài GitHub CLI trước khi dùng chức năng này. Git GUI dùng chung phiên đăng nhập với `gh`. GitHub CLI có thể lưu token trong tệp cấu hình nếu hệ thống thiếu kho thông tin xác thực. Với Docker, thư mục `/config` giữ phiên đăng nhập qua các lần chạy. [Cài GitHub CLI](https://cli.github.com/)

## Kiểm thử

```bash
zig fmt --check build.zig src
zig build test
zig build
bash tests/native.sh
```

Kiểm thử cuối mở rồi tự đóng cửa sổ GTK với repo tạm. Trên máy CI không có màn hình, dùng `xvfb-run -a bash tests/native.sh`.

Xem [cấu trúc mã nguồn](file-structure.md).

## Đóng gói x86-64

- Nix dùng `nix build`, chạy `./result/bin/git-gui`. Gói đi kèm Git, coreutils và đường dẫn schema GTK.
- Debian 12 trở lên dùng `bash packaging/fetch-debian-git.sh` rồi `bash packaging/deb.sh /tmp/gg-debian-git/root` trong môi trường build có Zig 0.17.1, pkg-config, GTK 3 dev, GNU tar, gzip, binutils và Docker. Gói đầu ra nằm ở `output/git-gui-native_1.0.0_amd64.deb`, đã kèm Git; cài bằng `sudo apt install ./output/git-gui-native_1.0.0_amd64.deb`.
- Windows dùng `bash packaging/windows.sh /đường/dẫn/ucrt64 /đường/dẫn/MinGit` trên Linux. Cần GTK 3 UCRT64 của MSYS2, MinGit 64-bit, Zig, binutils, glib-compile-schemas, update-mime-database và 7zz. ZIP `output/git-gui-windows-x64.zip` kèm Git; giải nén rồi chạy `Git GUI.bat`. Dùng dấu chấm phẩy khi đặt nhiều thư mục trong GIT_GUI_ALLOWED_ROOTS trên Windows.

`LICENSE` áp dụng cho mã Git GUI (MIT). Các gói cũng giữ giấy phép Git và từng thư viện đi kèm: Debian đặt trong `/usr/share/doc/git-gui/`, Windows đặt trong `git/LICENSE.txt`, `git/ucrt64/share/licenses` và `share/licenses`.
