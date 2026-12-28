; ============================================================================
; CHỨC NĂNG CỦA FILE:
;   Kịch bản cấu hình cho trình tạo bộ cài đặt Inno Setup 6 trên Windows.
;   File này mô tả toàn bộ hành vi của trình cài đặt `Git-GUI-Setup-x86_64.exe`:
;   tên ứng dụng, nơi cài mặc định, cách nén dữ liệu (LZMA2), tạo biểu tượng
;   Start Menu / Desktop, kiểm tra máy người dùng đã có WebView2 Runtime chưa,
;   và tự động tắt ứng dụng/PHP cũ trước khi cài đè hoặc gỡ cài đặt.
;
; LIÊN KẾT / GỌI ĐẾN ĐÂU:
;   - Được biên dịch bởi: `desktop\build-installer.ps1` thông qua lệnh
;     `ISCC.exe /DSourceDir=... desktop\installer.iss`.
;   - Lấy toàn bộ tệp ứng dụng từ thư mục `{#SourceDir}` (do `desktop\package-windows.ps1` tạo ra).
;   - Sử dụng biểu tượng `..\src-tauri\icons\icon.ico` và xuất bộ cài ra `..\output\Git-GUI-Setup-x86_64.exe`.
;   - Khi chạy trên máy người dùng, phần `[Code]` (Pascal Script) gọi Windows Registry,
;     `taskkill.exe`, `powershell.exe` và có thể mở trang tải Microsoft Edge WebView2 Runtime.
;
; CÁCH HOẠT ĐỘNG TỔNG QUAN:
;   - Bước 1: Định nghĩa biến tiền xử lý `SourceDir` nếu chưa được truyền qua cờ `/DSourceDir=...`.
;   - Bước 2: Thiết lập thông tin gói (`[Setup]`), ngôn ngữ (`[Languages]`), tùy chọn biểu tượng (`[Tasks]`),
;             danh sách tệp cần chép (`[Files]`), lối tắt (`[Icons]`) và tùy chọn mở ngay sau khi cài (`[Run]`).
;   - Bước 3: Khi trình cài đặt vừa bật (`InitializeSetup`), kiểm tra WebView2 Runtime (`HasWebView2`);
;             nếu thiếu thì hỏi người dùng có muốn mở trang tải chính thức của Microsoft không.
;   - Bước 4: Ngay trước khi ghi tệp (`PrepareToInstall`) hoặc khi gỡ cài đặt (`CurUninstallStepChanged`),
;             gọi `KillBundledProcesses` để đóng sạch `git-gui-desktop.exe` và tiến trình `php.exe` đi kèm
;             tránh lỗi Windows khóa tệp đang sử dụng.
; ============================================================================

; Nếu không truyền `/DSourceDir=...` khi gọi ISCC, dùng mặc định thư mục portable vừa đóng gói.
#ifndef SourceDir
  #define SourceDir "..\output\git-gui-windows-x86_64"
#endif

; ----------------------------------------------------------------------------
; MỤC [Setup]: Thông tin định danh ứng dụng, thư mục cài đặt, nén và giao diện trình cài
; - Lưu ý `PrivilegesRequired=lowest`: cho phép cài cho người dùng hiện tại không cần quyền Admin (UAC).
; - `ArchitecturesAllowed=x64compatible`: chỉ cho phép cài trên Windows 64-bit.
; - `Compression=lzma2` + `SolidCompression=yes`: nén kích thước bộ cài nhỏ gọn nhất.
; ----------------------------------------------------------------------------
[Setup]
AppId={{8B6E4A21-3C4F-4E91-9A7D-2F5B8C1D4E3A}
AppName=Git GUI
AppVersion=0.1.0
AppPublisher=Git-Gui Team
DefaultDirName={autopf}\Git GUI
DefaultGroupName=Git GUI
DisableProgramGroupPage=yes
PrivilegesRequired=lowest
OutputDir=..\output
OutputBaseFilename=Git-GUI-Setup-x86_64
SetupIconFile=..\src-tauri\icons\icon.ico
UninstallDisplayIcon={app}\git-gui-desktop.exe
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
Compression=lzma2
SolidCompression=yes
WizardStyle=modern
CloseApplications=yes
RestartApplications=no

; ----------------------------------------------------------------------------
; MỤC [Languages]: Khai báo ngôn ngữ hiển thị của giao diện trình cài đặt (Tiếng Anh mặc định)
; ----------------------------------------------------------------------------
[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

; ----------------------------------------------------------------------------
; MỤC [Tasks]: Các ô tick tùy chọn thêm cho người dùng (tạo biểu tượng ngoài màn hình Desktop)
; ----------------------------------------------------------------------------
[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

; ----------------------------------------------------------------------------
; MỤC [Files]: Danh sách tệp tin được đóng gói vào bộ cài và bung ra thư mục cài `{app}`
; - Sao chép toàn bộ cây thư mục con từ `{#SourceDir}\*` sang `{app}` (gồm exe, app/, runtime/).
; ----------------------------------------------------------------------------
[Files]
Source: "{#SourceDir}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

; ----------------------------------------------------------------------------
; MỤC [Icons]: Tạo lối tắt (shortcut) trong Start Menu và trên Desktop (nếu người dùng tick chọn)
; ----------------------------------------------------------------------------
[Icons]
Name: "{autoprograms}\Git GUI"; Filename: "{app}\git-gui-desktop.exe"; WorkingDir: "{app}"
Name: "{autodesktop}\Git GUI"; Filename: "{app}\git-gui-desktop.exe"; WorkingDir: "{app}"; Tasks: desktopicon

; ----------------------------------------------------------------------------
; MỤC [Run]: Tùy chọn khởi chạy ngay Git GUI ở màn hình kết thúc sau khi cài đặt xong
; - Cờ `skipifsilent`: bỏ qua tự mở khi cài đặt âm thầm (silent install).
; ----------------------------------------------------------------------------
[Run]
Filename: "{app}\git-gui-desktop.exe"; Description: "{cm:LaunchProgram,Git GUI}"; WorkingDir: "{app}"; Flags: nowait postinstall skipifsilent

; ----------------------------------------------------------------------------
; MỤC [Code]: Mã Pascal Script mở rộng hành vi cài đặt và gỡ cài đặt
; (Lưu ý cú pháp: bên trong mục [Code] là Pascal Script nên comment dùng `//` thay vì `;`).
; ----------------------------------------------------------------------------
[Code]
// ----------------------------------------------------------------------------
// HÀM `HasWebView2`: Kiểm tra máy tính Windows đã cài Microsoft Edge WebView2 Runtime chưa
// - Chức năng: Tauri trên Windows cần WebView2 để hiển thị giao diện ứng dụng; hàm này tra cứu
//              Windows Registry xem WebView2 đã tồn tại và có phiên bản hợp lệ hay chưa.
// - Đầu vào / Đầu ra: Không nhận tham số; trả về `True` nếu tìm thấy WebView2, `False` nếu chưa có.
// - Gọi đến đâu: `RegQueryStringValue` đọc nhánh Registry của EdgeUpdate Client GUID WebView2.
// - Cách hoạt động:
//   Bước 1: Đặt mặc định `Result := False`.
//   Bước 2: Tra lần lượt ở 3 vị trí: HKLM 32-bit, HKLM 64-bit (cài cho toàn máy) và HKCU (cài cho user).
//   Bước 3: Nếu khóa `pv` (product version) khác rỗng và khác `'0.0.0.0'` thì trả về `True`.
// ----------------------------------------------------------------------------
function HasWebView2(): Boolean;
var
  Ver: String;
begin
  Result := False;
  if RegQueryStringValue(HKLM32, 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}', 'pv', Ver) and (Ver <> '') and (Ver <> '0.0.0.0') then
    Result := True
  else if RegQueryStringValue(HKLM64, 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}', 'pv', Ver) and (Ver <> '') and (Ver <> '0.0.0.0') then
    Result := True
  else if RegQueryStringValue(HKCU, 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}', 'pv', Ver) and (Ver <> '') and (Ver <> '0.0.0.0') then
    Result := True;
end;

// ----------------------------------------------------------------------------
// THỦ TỤC `KillBundledProcesses`: Đóng ứng dụng Git GUI và tiến trình PHP đi kèm đang chạy
// - Chức năng: Tránh lỗi Windows khóa tệp (`file in use`) khi nâng cấp đè lên phiên bản cũ
//              hoặc khi người dùng gỡ cài đặt ứng dụng.
// - Đầu vào / Đầu ra: Không nhận tham số, không trả giá trị; cưỡng bức kết thúc các tiến trình liên quan.
// - Gọi đến đâu: `taskkill.exe` (tắt `git-gui-desktop.exe`), `powershell.exe` + `Get-CimInstance Win32_Process`
//                (chỉ tắt đúng các `php.exe` nằm bên trong thư mục cài đặt `{app}`, không đụng PHP khác của máy).
// - Cách hoạt động:
//   Bước 1: Chạy ẩn `taskkill /IM git-gui-desktop.exe /T /F` để đóng cửa sổ Git GUI và cây tiến trình con.
//   Bước 2: Lấy đường dẫn cài đặt `{app}`; nếu thư mục đã tồn tại, thoát dấu nháy đơn để an toàn PowerShell.
//   Bước 3: Chạy lệnh PowerShell ẩn tìm mọi tiến trình `php.exe` có `ExecutablePath` bắt đầu bằng `{app}\`
//           rồi dừng chúng bằng `Stop-Process -Force`.
// ----------------------------------------------------------------------------
procedure KillBundledProcesses();
var
  ResultCode: Integer;
  AppDir, PsArgs: String;
begin
  Exec(ExpandConstant('{sys}\taskkill.exe'), '/IM git-gui-desktop.exe /T /F', '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  AppDir := ExpandConstant('{app}');
  if DirExists(AppDir) then
  begin
    // Nhân đôi dấu nháy đơn trong đường dẫn để tránh lỗi cú pháp chuỗi trong lệnh PowerShell.
    StringChangeEx(AppDir, '''', '''''', True);
    PsArgs := '-NoProfile -NonInteractive -WindowStyle Hidden -Command "Get-CimInstance Win32_Process | Where-Object { $_.Name -eq ''php.exe'' -and $_.ExecutablePath -and $_.ExecutablePath.StartsWith(''' + AppDir + '\'', [System.StringComparison]::OrdinalIgnoreCase) } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }"';
    Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'), PsArgs, '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  end;
end;

// ----------------------------------------------------------------------------
// HÀM SỰ KIỆN `InitializeSetup`: Chạy tự động ngay khi người dùng mở trình cài đặt
// - Chức năng: Cảnh báo sớm nếu máy thiếu WebView2 Runtime và hỗ trợ mở nhanh trang tải của Microsoft.
// - Đầu vào / Đầu ra: Không nhận tham số; luôn trả về `True` để vẫn cho phép tiếp tục quá trình cài đặt.
// - Gọi đến đâu: `HasWebView2`, `MsgBox`, `ShellExec` (mở link tải WebView2 chính thức của Microsoft).
// - Cách hoạt động: Gọi `HasWebView2()`; nếu trả về `False`, hiện hộp thoại Yes/No hỏi có mở trình duyệt
//                   tới trang tải WebView2 không, sau đó vẫn trả `True` để trình cài đặt tiếp tục chạy.
// ----------------------------------------------------------------------------
function InitializeSetup(): Boolean;
var
  ErrCode: Integer;
begin
  if not HasWebView2() then
  begin
    if MsgBox('Microsoft Edge WebView2 Runtime was not detected on this PC.' + #13#10 +
              'Git GUI requires WebView2 Runtime to open its window.' + #13#10#13#10 +
              'Open the official Microsoft download page now?', mbConfirmation, MB_YESNO) = IDYES then
    begin
      ShellExec('open', 'https://go.microsoft.com/fwlink/p/?LinkId=2124703', '', '', SW_SHOWNORMAL, ewNoWait, ErrCode);
    end;
  end;
  Result := True;
end;

// ----------------------------------------------------------------------------
// HÀM SỰ KIỆN `PrepareToInstall`: Chạy tự động ngay trước bước giải nén/ghi tệp lên ổ đĩa
// - Chức năng: Đóng sạch phiên bản Git GUI đang mở để tránh xung đột ghi đè file.
// - Đầu vào / Đầu ra: Tham số đầu ra `NeedsRestart`; trả về chuỗi rỗng `''` báo hiệu sẵn sàng cài tiếp.
// - Gọi đến đâu: `KillBundledProcesses`.
// - Cách hoạt động: Gọi `KillBundledProcesses()` rồi trả về chuỗi rỗng để Inno Setup bắt đầu chép tệp.
// ----------------------------------------------------------------------------
function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  KillBundledProcesses();
  Result := '';
end;

// ----------------------------------------------------------------------------
// THỦ TỤC SỰ KIỆN `CurUninstallStepChanged`: Chạy tự động theo từng giai đoạn khi gỡ cài đặt
// - Chức năng: Đóng ứng dụng Git GUI và PHP đi kèm ngay khi bắt đầu gỡ để xóa được hết file sạch sẽ.
// - Đầu vào / Đầu ra: Nhận `CurUninstallStep` (trạng thái bước gỡ hiện tại); không trả giá trị.
// - Gọi đến đâu: `KillBundledProcesses`.
// - Cách hoạt động: Nếu bước hiện tại là `usUninstall` (bắt đầu xóa tệp) thì gọi `KillBundledProcesses()`.
// ----------------------------------------------------------------------------
procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
begin
  if CurUninstallStep = usUninstall then
    KillBundledProcesses();
end;
