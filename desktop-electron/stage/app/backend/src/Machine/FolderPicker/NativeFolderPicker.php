<?php

declare(strict_types=1);

namespace App\Machine\FolderPicker;

/*
 * ============================================================================
 * TỔNG QUAN FILE: backend/src/Machine/FolderPicker/NativeFolderPicker.php
 * ============================================================================
 *
 * CHỨC NĂNG CỦA FILE:
 *   Mở cửa sổ "Chọn thư mục" thật của chính hệ điều hành (native OS dialog), giống hệt
 *   cửa sổ bật lên khi bạn nhấn "Open Folder" trong VS Code hay các phần mềm cài trên máy:
 *     - Trên Windows: gọi giao diện Explorer hiện đại (`IFileDialog` / COM) thông qua Windows PowerShell `-STA`.
 *     - Trên macOS: gọi AppleScript (`osascript choose folder`).
 *     - Trên Linux: gọi `zenity` (GTK) hoặc `kdialog` (KDE) khi máy đang chạy giao diện đồ họa (X11/Wayland).
 *   Nếu môi trường không hỗ trợ (ví dụ máy chủ Linux không có màn hình), file sẽ ném ngoại lệ
 *   mang mã `UNSUPPORTED_CODE` (501) để giao diện web tự động chuyển sang hộp thoại duyệt thư mục nội bộ (`/api/browse`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi: `ApiController::pickFolder()` (khi giao diện gọi `POST /api/pick-folder`).
 *   - Gọi tới: Các công cụ hệ điều hành bên ngoài qua `proc_open()` (`powershell.exe`, `osascript`,
 *     `zenity`, `kdialog`) và đọc biến môi trường (`PATH`, `HOME`, `USERPROFILE`, `DISPLAY`, `WAYLAND_DISPLAY`, `SystemRoot`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Chuẩn hóa thư mục mở sẵn ban đầu (`normalizeStart`: dùng thư mục yêu cầu nếu hợp lệ, không thì dùng thư mục Home).
 *   2. Nhận diện hệ điều hành qua hằng số `PHP_OS_FAMILY` và điều phối sang hàm tương ứng:
 *      `pickOnWindows()`, `pickOnMac()`, hoặc `pickOnLinux()`.
 *   3. Khởi chạy tiến trình hộp thoại bằng `runCommand()` (không đi qua shell trung gian để an toàn),
 *      chờ người dùng chọn thư mục hoặc bấm Hủy, rồi trả về đường dẫn thật (hoặc `null` nếu bấm Hủy).
 * ============================================================================
 */
final class NativeFolderPicker
{
    // Mã lỗi quy ước (tương ứng HTTP 501 Not Implemented) khi hệ điều hành/môi trường không mở được hộp thoại gốc.
    public const UNSUPPORTED_CODE = 501;

    /**
     * Chức năng: Mở hộp thoại chọn thư mục gốc của hệ điều hành và trả về đường dẫn người dùng đã chọn.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$start` (?string): Đường dẫn thư mục muốn hộp thoại mở sẵn khi bật lên (tùy chọn).
     *   - Đầu ra: `?string` — đường dẫn thư mục người dùng đã chọn, hoặc `null` nếu người dùng bấm Hủy (Cancel).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->normalizeStart($start)`.
     *   - Tùy `PHP_OS_FAMILY`, gọi `$this->pickOnWindows()`, `$this->pickOnMac()`, hoặc `$this->pickOnLinux()`.
     *   - Ném `\RuntimeException` với mã `UNSUPPORTED_CODE` (501) nếu hệ điều hành chưa được hỗ trợ.
     *
     * Cách hoạt động:
     *   - Bước 1: Chuẩn hóa thư mục khởi đầu `$startDir` (kiểm tra có tồn tại không, nếu không lấy thư mục cá nhân).
     *   - Bước 2: Dùng biểu thức `match (PHP_OS_FAMILY)` để rẽ nhánh sang đúng cách mở hộp thoại của Windows, macOS, hoặc Linux.
     *
     * @throws \RuntimeException code = UNSUPPORTED_CODE khi môi trường không có hộp thoại.
     */
    public function pick(?string $start = null): ?string
    {
        $startDir = $this->normalizeStart($start);

        return match (PHP_OS_FAMILY) {
            'Windows' => $this->pickOnWindows($startDir),
            'Darwin' => $this->pickOnMac($startDir),
            'Linux' => $this->pickOnLinux($startDir),
            default => throw new \RuntimeException(
                'Hệ điều hành này chưa hỗ trợ hộp thoại chọn thư mục.',
                self::UNSUPPORTED_CODE,
            ),
        };
    }

    /**
     * Chức năng: Mở hộp thoại chọn thư mục hiện đại trên Windows (dạng Explorer mới thay vì cây thư mục cũ)
     *   bằng cách chạy một đoạn script PowerShell nhúng mã C# gọi trực tiếp Windows COM `IFileDialog`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$startDir` (?string): Thư mục mở sẵn ban đầu.
     *   - Đầu ra: `?string` — đường dẫn UTF-8 người dùng chọn, hoặc `null` nếu bấm Hủy.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->findWindowsPowerShell()` để tìm `powershell.exe`.
     *   - Gọi `tempnam()`, `rename()`, `file_put_contents()`, `unlink()` để tạo/dọn tệp `.ps1` tạm.
     *   - Gọi `$this->runCommand()` để thực thi `powershell.exe -STA -File <script.ps1>`.
     *   - Gọi `base64_encode()` / `base64_decode()` để truyền đường dẫn có dấu tiếng Việt không bị lỗi bảng mã Windows.
     *
     * Cách hoạt động:
     *   - Bước 1: Tìm tệp thực thi PowerShell; không thấy -> ném lỗi `UNSUPPORTED_CODE`.
     *   - Bước 2: Ghi đoạn script PowerShell + C# (định nghĩa COM interface `IFileDialog`/`IShellItem` và tạo form ẩn
     *     `TopMost` làm cửa sổ chủ để hộp thoại hiện nổi lên trên trình duyệt) vào tệp tạm `.ps1`.
     *   - Bước 3: Chạy PowerShell ở chế độ `-STA` (bắt buộc cho hộp thoại COM), ẩn cửa sổ console, truyền `$startDir`
     *     dưới dạng Base64 để bảo toàn ký tự Unicode; luôn xóa tệp `.ps1` tạm trong khối `finally`.
     *   - Bước 4: Nếu exitCode khác 0 -> ném lỗi kèm chi tiết stderr/stdout.
     *   - Bước 5: Phân tích kết quả stdout: khớp mẫu `PICKED:<base64>` thì giải mã trả về đường dẫn;
     *     rỗng hoặc chứa `CANCELLED` thì trả về `null`; ngược lại ném lỗi phản hồi không hợp lệ.
     */
    private function pickOnWindows(?string $startDir): ?string
    {
        $powershell = $this->findWindowsPowerShell();
        if ($powershell === null) {
            throw new \RuntimeException(
                'Không tìm thấy Windows PowerShell để mở hộp thoại chọn thư mục.',
                self::UNSUPPORTED_CODE,
            );
        }

        // Script PowerShell nhúng class C# gọi thẳng COM IFileDialog của Windows Explorer để có hộp thoại chọn thư mục hiện đại.
        $psScript = <<<'POWERSHELL'
param([string]$StartB64 = '')
$ErrorActionPreference = 'Stop'

Add-Type -ReferencedAssemblies @('System.Windows.Forms', 'System.Drawing') -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
using System.Windows.Forms;

public static class GitGuiFolderPicker {
    [ComImport]
    [Guid("43826D1E-E718-42EE-BC55-A1E261C37BFE")]
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    private interface IShellItem {
        [PreserveSig] int BindToHandler(IntPtr pbc, ref Guid bhid, ref Guid riid, out IntPtr ppv);
        [PreserveSig] int GetParent(out IShellItem ppsi);
        [PreserveSig] int GetDisplayName(uint sigdnName, [MarshalAs(UnmanagedType.LPWStr)] out string ppszName);
        [PreserveSig] int GetAttributes(uint sfgaoMask, out uint psfgaoAttribs);
        [PreserveSig] int Compare(IShellItem psi, uint hint, out int piOrder);
    }

    [ComImport]
    [Guid("42F85136-DB7E-439C-85F1-E4075D135FC8")]
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    private interface IFileDialog {
        [PreserveSig] int Show(IntPtr hwndOwner);
        [PreserveSig] int SetFileTypes(uint cFileTypes, IntPtr rgFilterSpec);
        [PreserveSig] int SetFileTypeIndex(uint iFileType);
        [PreserveSig] int GetFileTypeIndex(out uint piFileType);
        [PreserveSig] int Advise(IntPtr pfde, out uint pdwCookie);
        [PreserveSig] int Unadvise(uint dwCookie);
        [PreserveSig] int SetOptions(uint fos);
        [PreserveSig] int GetOptions(out uint pfos);
        [PreserveSig] int SetDefaultFolder(IShellItem psi);
        [PreserveSig] int SetFolder(IShellItem psi);
        [PreserveSig] int GetFolder(out IShellItem ppsi);
        [PreserveSig] int GetCurrentSelection(out IShellItem ppsi);
        [PreserveSig] int SetFileName([MarshalAs(UnmanagedType.LPWStr)] string pszName);
        [PreserveSig] int GetFileName([MarshalAs(UnmanagedType.LPWStr)] out string pszName);
        [PreserveSig] int SetTitle([MarshalAs(UnmanagedType.LPWStr)] string pszTitle);
        [PreserveSig] int SetOkButtonLabel([MarshalAs(UnmanagedType.LPWStr)] string pszText);
        [PreserveSig] int SetFileNameLabel([MarshalAs(UnmanagedType.LPWStr)] string pszLabel);
        [PreserveSig] int GetResult(out IShellItem ppsi);
        [PreserveSig] int AddPlace(IShellItem psi, int fdap);
        [PreserveSig] int SetDefaultExtension([MarshalAs(UnmanagedType.LPWStr)] string pszDefaultExtension);
        [PreserveSig] int Close(int hr);
        [PreserveSig] int SetClientGuid(ref Guid guid);
        [PreserveSig] int ClearClientData();
        [PreserveSig] int SetFilter(IntPtr pFilter);
    }

    [DllImport("shell32.dll", CharSet = CharSet.Unicode, PreserveSig = true)]
    private static extern int SHCreateItemFromParsingName(
        string pszPath,
        IntPtr pbc,
        ref Guid riid,
        [MarshalAs(UnmanagedType.Interface)] out IShellItem ppv
    );

    public static string Pick(string initialDir) {
        Type dialogType = Type.GetTypeFromCLSID(new Guid("DC1C5A9C-E88A-4DDE-A5A1-60F82A20AEF7"));
        IFileDialog dialog = (IFileDialog)Activator.CreateInstance(dialogType);
        try {
            uint options;
            int hr = dialog.GetOptions(out options);
            if (hr != 0) Marshal.ThrowExceptionForHR(hr);
            // FOS_NOCHANGEDIR | FOS_PICKFOLDERS | FOS_FORCEFILESYSTEM | FOS_PATHMUSTEXIST
            hr = dialog.SetOptions(options | 0x00000008u | 0x00000020u | 0x00000040u | 0x00000800u);
            if (hr != 0) Marshal.ThrowExceptionForHR(hr);

            dialog.SetTitle("Ch\u1ECDn th\u01B0 m\u1EE5c Repository");

            if (!string.IsNullOrEmpty(initialDir) && System.IO.Directory.Exists(initialDir)) {
                Guid shellItemGuid = new Guid("43826D1E-E718-42EE-BC55-A1E261C37BFE");
                IShellItem startItem;
                if (SHCreateItemFromParsingName(initialDir, IntPtr.Zero, ref shellItemGuid, out startItem) == 0 && startItem != null) {
                    try {
                        dialog.SetFolder(startItem);
                    } finally {
                        Marshal.ReleaseComObject(startItem);
                    }
                }
            }

            using (var owner = new Form()) {
                owner.TopMost = true;
                owner.ShowInTaskbar = false;
                owner.FormBorderStyle = FormBorderStyle.None;
                owner.StartPosition = FormStartPosition.CenterScreen;
                owner.Width = 0;
                owner.Height = 0;
                owner.Opacity = 0;
                owner.Show();
                owner.Activate();

                hr = dialog.Show(owner.Handle);
                if (hr == unchecked((int)0x800704C7)) {
                    return null;
                }
                if (hr != 0) Marshal.ThrowExceptionForHR(hr);
            }

            IShellItem resultItem = null;
            try {
                hr = dialog.GetResult(out resultItem);
                if (hr != 0) Marshal.ThrowExceptionForHR(hr);
                string path;
                hr = resultItem.GetDisplayName(0x80058000u, out path);
                if (hr != 0) Marshal.ThrowExceptionForHR(hr);
                return path;
            } finally {
                if (resultItem != null) Marshal.ReleaseComObject(resultItem);
            }
        } finally {
            Marshal.ReleaseComObject(dialog);
        }
    }
}
'@

$initial = ''
if ($StartB64) {
    try {
        $initial = [System.Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($StartB64))
    } catch {
        $initial = ''
    }
}
if (-not $initial -or -not (Test-Path -LiteralPath $initial -PathType Container)) {
    $initial = [Environment]::GetFolderPath('UserProfile')
}

$picked = [GitGuiFolderPicker]::Pick($initial)
if ($null -eq $picked -or $picked -eq '') {
    [Console]::Out.Write('CANCELLED')
} else {
    $bytes = [System.Text.Encoding]::UTF8.GetBytes($picked)
    [Console]::Out.Write('PICKED:' + [Convert]::ToBase64String($bytes))
}
POWERSHELL;

        // Tạo tệp script tạm có đuôi .ps1 trong thư mục temp của hệ thống.
        $tempBase = tempnam(sys_get_temp_dir(), 'gitgui_pick_');
        if ($tempBase === false) {
            throw new \RuntimeException('Không tạo được file tạm để mở hộp thoại.');
        }
        $scriptPath = $tempBase . '.ps1';
        if (!@rename($tempBase, $scriptPath)) {
            @unlink($tempBase);
            throw new \RuntimeException('Không chuẩn bị được file script hộp thoại.');
        }

        try {
            if (file_put_contents($scriptPath, $psScript) === false) {
                throw new \RuntimeException('Không ghi được file script hộp thoại.');
            }

            // Chạy PowerShell ở chế độ -STA (Single-Threaded Apartment, bắt buộc cho COM UI) và ẩn cửa sổ console.
            $cmd = [
                $powershell,
                '-NoProfile',
                '-NonInteractive',
                '-STA',
                '-ExecutionPolicy',
                'Bypass',
                '-WindowStyle',
                'Hidden',
                '-File',
                $scriptPath,
            ];
            if ($startDir !== null) {
                // Mã hóa Base64 để đường dẫn chứa dấu tiếng Việt hoặc khoảng trắng không bị lỗi khi truyền đối số.
                $cmd[] = '-StartB64';
                $cmd[] = base64_encode($startDir);
            }

            $res = $this->runCommand($cmd);
        } finally {
            // Luôn xóa tệp script tạm sau khi PowerShell kết thúc (dù thành công hay lỗi).
            @unlink($scriptPath);
        }

        if ($res['exitCode'] !== 0) {
            $detail = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
            throw new \RuntimeException(
                $detail !== '' ? "Không mở được hộp thoại Windows: {$detail}" : 'Không mở được hộp thoại Windows.',
            );
        }

        $out = trim($res['stdout']);
        // Trích chuỗi Base64 sau tiền tố "PICKED:" rồi giải mã ngược thành đường dẫn UTF-8.
        if (preg_match('/PICKED:([A-Za-z0-9+\/=]+)/', $out, $m) === 1) {
            $decoded = base64_decode($m[1], true);
            if ($decoded === false || $decoded === '') {
                throw new \RuntimeException('Không giải mã được đường dẫn thư mục đã chọn.');
            }

            return $decoded;
        }
        if ($out === '' || str_contains($out, 'CANCELLED')) {
            return null;
        }

        throw new \RuntimeException('Phản hồi hộp thoại Windows không hợp lệ.');
    }

    /**
     * Chức năng: Mở hộp thoại chọn thư mục gốc trên macOS bằng AppleScript (`osascript choose folder`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$startDir` (?string): Thư mục mở sẵn ban đầu (nếu có).
     *   - Đầu ra: `?string` — đường dẫn POSIX người dùng chọn, hoặc `null` nếu bấm Hủy.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->findExecutable('osascript')` và `$this->runCommand()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Tìm `osascript` trong `PATH`; không thấy -> ném lỗi `UNSUPPORTED_CODE`.
     *   - Bước 2: Chạy đoạn AppleScript mở `choose folder` (có `default location` nếu truyền `$startDir`).
     *   - Bước 3: Nếu `exitCode !== 0`: kiểm tra xem có phải mã `-128` / `User canceled` (người dùng bấm Hủy) không ->
     *     nếu đúng trả `null`, ngược lại ném lỗi chi tiết.
     *   - Bước 4: Cắt ký tự xuống dòng cuối chuỗi `stdout` và trả về đường dẫn (hoặc `null` nếu rỗng).
     */
    private function pickOnMac(?string $startDir): ?string
    {
        $osascript = $this->findExecutable('osascript');
        if ($osascript === null) {
            throw new \RuntimeException('Không tìm thấy osascript trên macOS.', self::UNSUPPORTED_CODE);
        }

        $script = <<<'APPLESCRIPT'
on run argv
    if (count of argv) > 0 and item 1 of argv is not "" then
        set startAlias to POSIX file (item 1 of argv) as alias
        return POSIX path of (choose folder with prompt "Chọn thư mục Repository" default location startAlias)
    end if
    return POSIX path of (choose folder with prompt "Chọn thư mục Repository")
end run
APPLESCRIPT;

        $cmd = [$osascript, '-e', $script];
        if ($startDir !== null) {
            $cmd[] = $startDir;
        }

        $res = $this->runCommand($cmd);
        if ($res['exitCode'] !== 0) {
            // Trên macOS, người dùng nhấn Cancel sẽ khiến osascript thoát với mã lỗi -128 ("User canceled").
            if (str_contains($res['stderr'], '-128') || stripos($res['stderr'], 'User canceled') !== false) {
                return null;
            }
            $detail = trim($res['stderr']);
            throw new \RuntimeException($detail !== '' ? "Không mở được hộp thoại macOS: {$detail}" : 'Không mở được hộp thoại macOS.');
        }

        $path = rtrim($res['stdout'], "\r\n");

        return $path === '' ? null : $path;
    }

    /**
     * Chức năng: Mở hộp thoại chọn thư mục gốc trên Linux desktop thông qua `zenity` (ưu tiên) hoặc `kdialog`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$startDir` (?string): Thư mục mở sẵn ban đầu.
     *   - Đầu ra: `?string` — đường dẫn thư mục người dùng chọn, hoặc `null` nếu bấm Hủy.
     *
     * Gọi đến đâu:
     *   - Gọi `getenv('DISPLAY')`, `getenv('WAYLAND_DISPLAY')`, `getenv('HOME')`.
     *   - Gọi `$this->findExecutable('zenity')`, `$this->findExecutable('kdialog')`, và `$this->runCommand()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra biến môi trường `DISPLAY` hoặc `WAYLAND_DISPLAY`. Nếu cả hai đều trống (môi trường SSH/headless
     *     không có màn hình đồ họa) -> ném lỗi `UNSUPPORTED_CODE` để frontend chuyển sang duyệt thư mục web.
     *   - Bước 2: Thử tìm `zenity`. Nếu có -> chạy `zenity --file-selection --directory`.
     *     + Nếu exitCode là 1 (không kèm stderr) hoặc 5 (timeout/đóng) -> coi là người dùng bấm Hủy (`null`).
     *     + Nếu exitCode khác 0 kèm lỗi -> ném `UNSUPPORTED_CODE` (vd. GTK không kết nối được màn hình).
     *     + Thành công -> trả về đường dẫn đã cắt ký tự xuống dòng.
     *   - Bước 3: Nếu không có `zenity`, thử tìm `kdialog` và chạy `--getexistingdirectory` (exitCode 1 = Hủy).
     *   - Bước 4: Nếu cả hai công cụ đều không được cài đặt -> ném lỗi `UNSUPPORTED_CODE`.
     */
    private function pickOnLinux(?string $startDir): ?string
    {
        // Phải có ít nhất một phiên màn hình đồ họa (X11 hoặc Wayland) thì mới mở được cửa sổ chọn thư mục.
        $display = getenv('DISPLAY');
        $wayland = getenv('WAYLAND_DISPLAY');
        if (($display === false || $display === '') && ($wayland === false || $wayland === '')) {
            throw new \RuntimeException(
                'Môi trường Linux hiện không có màn hình (DISPLAY/WAYLAND_DISPLAY).',
                self::UNSUPPORTED_CODE,
            );
        }

        // Ưu tiên 1: Zenity (phổ biến trên GNOME / Ubuntu / GTK).
        $zenity = $this->findExecutable('zenity');
        if ($zenity !== null) {
            $cmd = [$zenity, '--file-selection', '--directory', '--title=Chọn thư mục Repository'];
            if ($startDir !== null) {
                // Thêm dấu '/' ở cuối để zenity mở vào BÊN TRONG thư mục thay vì chỉ bôi đen nó.
                $cmd[] = '--filename=' . rtrim($startDir, '/') . '/';
            }
            $res = $this->runCommand($cmd);
            $detail = trim($res['stderr']);
            // Zenity cũng trả về mã 1 khi GTK không kết nối được màn hình (khi đó có thông báo lỗi ở stderr),
            // nên chỉ coi là người dùng bấm Hủy khi exitCode === 1 và stderr trống (hoặc exitCode === 5).
            if (($res['exitCode'] === 1 && $detail === '') || $res['exitCode'] === 5) {
                return null;
            }
            if ($res['exitCode'] !== 0) {
                throw new \RuntimeException(
                    $detail !== '' ? "Zenity lỗi: {$detail}" : 'Zenity không mở được hộp thoại.',
                    self::UNSUPPORTED_CODE,
                );
            }
            $path = rtrim($res['stdout'], "\r\n");

            return $path === '' ? null : $path;
        }

        // Ưu tiên 2: KDialog (phổ biến trên môi trường KDE Plasma).
        $kdialog = $this->findExecutable('kdialog');
        if ($kdialog !== null) {
            $cmd = [$kdialog, '--getexistingdirectory', $startDir ?? (getenv('HOME') ?: '.'), '--title', 'Chọn thư mục Repository'];
            $res = $this->runCommand($cmd);
            if ($res['exitCode'] === 1) {
                return null;
            }
            if ($res['exitCode'] !== 0) {
                $detail = trim($res['stderr']);
                throw new \RuntimeException($detail !== '' ? "KDialog lỗi: {$detail}" : 'KDialog không mở được hộp thoại.');
            }
            $path = rtrim($res['stdout'], "\r\n");

            return $path === '' ? null : $path;
        }

        throw new \RuntimeException('Không tìm thấy zenity hoặc kdialog trên Linux.', self::UNSUPPORTED_CODE);
    }

    /**
     * Chức năng: Chuẩn hóa thư mục mở sẵn ban đầu khi bật hộp thoại chọn thư mục.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$start` (?string): Đường dẫn gợi ý từ giao diện (có thể rỗng hoặc không tồn tại).
     *   - Đầu ra: `?string` — đường dẫn thư mục hợp lệ để mở sẵn, hoặc `null` nếu không tìm được thư mục nào.
     *
     * Gọi đến đâu:
     *   - Gọi `trim()`, `is_dir()`, `getenv()` (`USERPROFILE` trên Windows hoặc `HOME` trên Unix).
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu `$start` khác rỗng và thực sự là một thư mục đang tồn tại -> dùng luôn `$start`.
     *   - Bước 2: Ngược lại, lấy thư mục cá nhân của người dùng (`USERPROFILE`/`HOME`); nếu tồn tại thì trả về, không thì `null`.
     */
    private function normalizeStart(?string $start): ?string
    {
        if ($start !== null && trim($start) !== '' && is_dir($start)) {
            return $start;
        }

        $home = getenv(PHP_OS_FAMILY === 'Windows' ? 'USERPROFILE' : 'HOME');

        return ($home !== false && $home !== '' && is_dir($home)) ? $home : null;
    }

    /**
     * Chức năng: Tìm đường dẫn tuyệt đối tới tệp thực thi Windows PowerShell (`powershell.exe`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: Không có.
     *   - Đầu ra: `?string` — đường dẫn đầy đủ tới `powershell.exe`, hoặc `null` nếu không tìm thấy.
     *
     * Gọi đến đâu:
     *   - Gọi `getenv('SystemRoot')`, `getenv('WINDIR')`, `is_file()`, và `$this->findExecutable()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra vị trí chuẩn mặc định của Windows (`%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe`).
     *   - Bước 2: Nếu không thấy ở vị trí chuẩn, tìm dự phòng trong biến môi trường `PATH` với tên `powershell.exe` hoặc `powershell`.
     */
    private function findWindowsPowerShell(): ?string
    {
        $sysRoot = getenv('SystemRoot') ?: getenv('WINDIR');
        if ($sysRoot !== false && $sysRoot !== '') {
            $candidate = rtrim($sysRoot, '\\/') . '\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return $this->findExecutable('powershell.exe') ?? $this->findExecutable('powershell');
    }

    /**
     * Chức năng: Tìm một chương trình thực thi theo tên trong danh sách thư mục của biến môi trường `PATH`
     *   (tương tự lệnh `which` trên Linux/macOS hoặc `where` trên Windows).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$name` (string): Tên tệp thực thi cần tìm (ví dụ `'osascript'`, `'zenity'`, `'kdialog'`).
     *   - Đầu ra: `?string` — đường dẫn đầy đủ tới chương trình nếu tìm thấy, hoặc `null` nếu không có.
     *
     * Gọi đến đâu:
     *   - Gọi `getenv('PATH')`, `explode()`, `is_file()`, `is_executable()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Đọc biến `PATH`; nếu trống -> trả về `null`.
     *   - Bước 2: Tách `PATH` theo `PATH_SEPARATOR` (`:` hoặc `;`), lần lượt ghép `$dir . DIRECTORY_SEPARATOR . $name`.
     *   - Bước 3: Kiểm tra đó là tệp tồn tại (`is_file`) và có quyền thực thi (trên Unix kiểm tra `is_executable`).
     *     Tìm thấy ở thư mục nào trước thì trả về ngay đường dẫn đó.
     */
    private function findExecutable(string $name): ?string
    {
        $pathEnv = getenv('PATH');
        if ($pathEnv === false || $pathEnv === '') {
            return null;
        }
        foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
            if ($dir === '') {
                continue;
            }
            $full = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $name;
            if (is_file($full) && (PHP_OS_FAMILY === 'Windows' || is_executable($full))) {
                return $full;
            }
        }

        return null;
    }

    /**
     * Chức năng: Chạy một tiến trình hệ điều hành bên ngoài một cách an toàn (không gọi qua shell trung gian)
     *   và thu về mã thoát cùng toàn bộ dữ liệu đầu ra (`stdout`) và báo lỗi (`stderr`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$cmd` (list<string>): Mảng lệnh và các đối số (phần tử 0 là đường dẫn chương trình).
     *   - Đầu ra: `array{exitCode: int, stdout: string, stderr: string}` — kết quả chạy tiến trình.
     *
     * Gọi đến đâu:
     *   - Gọi hàm quản lý tiến trình của PHP: `proc_open()`, `fclose()`, `stream_get_contents()`, `proc_close()`.
     *   - Ném `\RuntimeException` nếu không thể khởi chạy tiến trình.
     *
     * Cách hoạt động:
     *   - Bước 1: Chuẩn bị 3 đường ống (pipe) cho `stdin` (0), `stdout` (1), `stderr` (2).
     *   - Bước 2: Gọi `proc_open()` với tùy chọn `bypass_shell => true` (tránh lỗi thoát ký tự và lỗ hổng shell injection).
     *   - Bước 3: Đóng ngay `stdin` (vì hộp thoại không đọc từ bàn phím console), đọc hết `stdout` và `stderr`.
     *   - Bước 4: Đóng các pipe còn lại, chờ tiến trình kết thúc bằng `proc_close()` để lấy `exitCode` và trả kết quả.
     *
     * @param list<string> $cmd
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runCommand(array $cmd): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        // bypass_shell => true giúp truyền trực tiếp mảng đối số cho OS, tránh rủi ro chèn lệnh shell.
        $proc = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($proc)) {
            throw new \RuntimeException('Không khởi chạy được tiến trình hộp thoại hệ điều hành.');
        }

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        return ['exitCode' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
