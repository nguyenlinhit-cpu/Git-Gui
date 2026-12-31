<?php
/**
 * Làm gì: Mở hộp chọn thư mục phù hợp với Windows, macOS hoặc Linux.
 */


declare(strict_types=1);

namespace App\Machine\FolderPicker;


final class NativeFolderPicker
{
    // Mã lỗi quy ước (tương ứng HTTP 501 Not Implemented) khi hệ điều hành/môi trường không mở được hộp thoại gốc.
    public const UNSUPPORTED_CODE = 501;

    /**
     * Làm gì: Mở hộp chọn thư mục phù hợp với hệ điều hành.
     * Cách làm:
     * 1. Chọn thư mục khởi đầu hợp lệ hoặc thư mục cá nhân.
     * 2. Gọi bộ chọn thư mục của Windows, macOS hoặc Linux.
     * 3. Đưa ra đường dẫn đã chọn, thông tin hủy hoặc lỗi không hỗ trợ.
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
     * Làm gì: Mở hộp chọn thư mục quen thuộc của Windows.
     * Cách làm:
     * 1. Tìm PowerShell phù hợp trên máy.
     * 2. Nhờ Windows mở hộp chọn với thư mục ban đầu nếu có.
     * 3. Phân biệt người dùng hủy chọn với lỗi không mở được hộp thoại.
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
     * Làm gì: Mở hộp chọn thư mục của macOS.
     * Cách làm:
     * 1. Chuẩn bị thư mục ban đầu và lời nhờ hệ thống chọn thư mục.
     * 2. Chạy hộp thoại, đọc thư mục được chọn hoặc nhận biết người dùng đã hủy.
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
     * Làm gì: Mở hộp chọn thư mục bằng công cụ có trên máy Linux.
     * Cách làm:
     * 1. Ưu tiên Zenity, sau đó thử KDialog nếu cần.
     * 2. Mở hộp thoại với thư mục ban đầu và chờ người dùng chọn.
     * 3. Đọc kết quả, phân biệt hủy chọn với không mở được phiên đồ họa.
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
     * Làm gì: Chọn thư mục ban đầu hợp lệ cho hộp chọn.
     * Cách làm:
     * 1. Bỏ khoảng trắng và tìm vị trí thực tế nếu có đường dẫn.
     * 2. Chỉ dùng vị trí đang là thư mục; nếu không thì bỏ lựa chọn ban đầu.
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
     * Làm gì: Tìm đường dẫn tuyệt đối tới tệp thực thi Windows PowerShell (powershell.exe).
     * Cách làm:
     * 1. Kiểm tra vị trí chuẩn mặc định của Windows (%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe).
     * 2. Nếu không thấy ở vị trí chuẩn, tìm dự phòng trong biến môi trường PATH với tên powershell.exe hoặc powershell.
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
     * Làm gì: Tìm chương trình chạy được theo tên trong cài đặt của máy.
     * Cách làm:
     * 1. Đi qua các thư mục chứa chương trình mà hệ thống đã khai báo.
     * 2. Chọn tệp có đúng tên và có quyền chạy.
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
     * Làm gì: Chạy một tiến trình hệ điều hành bên ngoài một cách an toàn (không gọi qua shell trung gian) và thu về mã thoát cùng toàn bộ dữ liệu đầu ra (nội dung kết quả) và báo lỗi (chi tiết lỗi).
     * Cách làm:
     * 1. Chuẩn bị 3 đường ống (pipe) cho stdin (0), nội dung kết quả (1), chi tiết lỗi (2).
     * 2. Gọi với tùy chọn bypass_shell => đúng (tránh lỗi thoát ký tự và lỗ hổng shell injection).
     * 3. Đóng ngay stdin (vì hộp thoại không đọc từ bàn phím console), đọc hết nội dung kết quả và chi tiết lỗi.
     * 4. Đóng các pipe còn lại, chờ tiến trình kết thúc bằng để lấy mã kết thúc và trả kết quả.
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
