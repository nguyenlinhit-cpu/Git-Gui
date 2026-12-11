<?php

declare(strict_types=1);

namespace App\Fs;

use App\Git\GitException;

/*
 * HỘP THOẠI "OPEN FOLDER" CỦA HỆ ĐIỀU HÀNH — giống VS Code / Office.
 *
 * Trình duyệt không cho trang web biết đường dẫn thật, nhưng máy chủ PHP chạy ngay trên máy người dùng,
 * nên máy chủ tự bật hộp thoại chọn thư mục của hệ điều hành và trả về đường dẫn được chọn:
 *   - Windows: hộp thoại Explorer (IFileOpenDialog, cùng loại VS Code/Office dùng) qua PowerShell.
 *   - macOS:   "choose folder" qua osascript.
 *   - Linux:   zenity (GTK) hoặc kdialog (KDE).
 * Không có màn hình/công cụ (vd. chạy trong Docker) thì báo lỗi để trang web dùng hộp thoại web cũ.
 */
final class NativeFolderPicker
{
    private const TITLE = 'Chọn thư mục làm Repository';

    // Windows: gọi thẳng IFileOpenDialog (FOS_PICKFOLDERS). Các hàm "giữ chỗ" không gọi tới,
    // chỉ để đúng thứ tự trong vtable COM. Đường dẫn bắt đầu/tiêu đề đi qua biến môi trường, không ghép chuỗi.
    private const WINDOWS_SCRIPT = <<<'PS'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
Add-Type -TypeDefinition @"
using System;
using System.Runtime.InteropServices;
public static class GitGuiFolderPicker {
    [ComImport, Guid("DC1C5A9C-E88A-4dde-A5A1-60F82A20AEF7")] class FileOpenDialog {}
    [ComImport, Guid("42f85136-db7e-439c-85f1-e4075d135fc8"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    interface IFileDialog {
        [PreserveSig] int Show(IntPtr owner);
        void SetFileTypes(); void SetFileTypeIndex(); void GetFileTypeIndex(); void Advise(); void Unadvise();
        void SetOptions(uint fos);
        void GetOptions(); void SetDefaultFolder();
        void SetFolder(IShellItem item);
        void GetFolder(); void GetCurrentSelection(); void SetFileName(); void GetFileName();
        void SetTitle([MarshalAs(UnmanagedType.LPWStr)] string title);
        void SetOkButtonLabel(); void SetFileNameLabel();
        void GetResult(out IShellItem item);
    }
    [ComImport, Guid("43826D1E-E718-42EE-BC55-A1E261C37BFE"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
    interface IShellItem {
        void BindToHandler(); void GetParent();
        void GetDisplayName(uint sigdn, [MarshalAs(UnmanagedType.LPWStr)] out string name);
    }
    [DllImport("shell32.dll", CharSet = CharSet.Unicode, PreserveSig = false)]
    static extern void SHCreateItemFromParsingName(string path, IntPtr pbc, [MarshalAs(UnmanagedType.LPStruct)] Guid riid, out IShellItem item);
    [DllImport("user32.dll")] static extern IntPtr GetForegroundWindow();

    public static string Pick(string start, string title) {
        var dialog = (IFileDialog)new FileOpenDialog();
        dialog.SetOptions(0x20 | 0x40); // FOS_PICKFOLDERS | FOS_FORCEFILESYSTEM
        dialog.SetTitle(title);
        if (!String.IsNullOrEmpty(start)) {
            try { IShellItem folder; SHCreateItemFromParsingName(start, IntPtr.Zero, typeof(IShellItem).GUID, out folder); dialog.SetFolder(folder); } catch {}
        }
        // Gắn vào cửa sổ trình duyệt đang mở để hộp thoại nổi lên trên, không bị che.
        if (dialog.Show(GetForegroundWindow()) != 0) return null;
        IShellItem result; dialog.GetResult(out result);
        string path; result.GetDisplayName(0x80058000, out path); // SIGDN_FILESYSPATH
        return path;
    }
}
"@
$picked = [GitGuiFolderPicker]::Pick($env:GITGUI_PICK_START, $env:GITGUI_PICK_TITLE)
if ($picked) { $picked }
PS;

    /**
     * Mở hộp thoại, chờ người dùng chọn.
     *
     * @return string|null Đường dẫn được chọn, hoặc null nếu người dùng bấm Huỷ.
     * @throws GitException khi máy này không mở được hộp thoại (không có màn hình / không có công cụ).
     */
    public function pick(?string $start): ?string
    {
        $start = $start !== null && is_dir($start) ? $start : (getenv('HOME') ?: getenv('USERPROFILE') ?: '');
        $command = $this->command($start);
        if ($command === null) {
            throw new GitException('Máy này không mở được hộp thoại chọn thư mục của hệ điều hành.');
        }

        $env = array_merge(getenv(), ['GITGUI_PICK_START' => $start, 'GITGUI_PICK_TITLE' => self::TITLE]);
        // stderr bỏ đi: GTK hay in cảnh báo vô hại, đọc lẫn vào dễ làm hỏng đường dẫn.
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $null, 'w']], $pipes, null, $env, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new GitException('Không mở được hộp thoại chọn thư mục.');
        }
        fclose($pipes[0]);
        // Không đặt giờ chờ: người dùng có thể mất bao lâu tuỳ ý để chọn, giống hộp thoại thật.
        $output = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        $exitCode = proc_close($process);

        // Huỷ: zenity/kdialog/osascript trả mã khác 0, PowerShell không in gì.
        return $exitCode === 0 && $output !== '' ? $output : null;
    }

    /** @return list<string>|null Lệnh mở hộp thoại cho hệ điều hành này, null nếu không có. */
    private function command(string $start): ?array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            // -EncodedCommand cần base64 của UTF-16LE; script toàn ký tự ASCII nên chỉ cần chèn byte 0 sau mỗi ký tự.
            // Tránh được lỗi dấu ngoặc kép/xuống dòng khi Windows ghép dòng lệnh.
            $utf16 = implode("\0", str_split(self::WINDOWS_SCRIPT)) . "\0";

            return ['powershell.exe', '-NoProfile', '-NonInteractive', '-STA', '-EncodedCommand', base64_encode($utf16)];
        }
        if (PHP_OS_FAMILY === 'Darwin') {
            return ['osascript',
                '-e', 'on run argv',
                '-e', 'activate',
                '-e', 'POSIX path of (choose folder with prompt (item 2 of argv) default location (POSIX file (item 1 of argv)))',
                '-e', 'end run',
                $start, self::TITLE];
        }
        // Linux: không có màn hình (server, Docker) thì không có hộp thoại.
        if (getenv('DISPLAY') === false && getenv('WAYLAND_DISPLAY') === false) {
            return null;
        }
        if (($zenity = self::which('zenity')) !== null) {
            return [$zenity, '--file-selection', '--directory', '--title=' . self::TITLE, '--filename=' . rtrim($start, '/') . '/'];
        }
        if (($kdialog = self::which('kdialog')) !== null) {
            return [$kdialog, '--title', self::TITLE, '--getexistingdirectory', $start];
        }

        return null;
    }

    // Tìm chương trình trong PATH (giống lệnh `which`).
    private static function which(string $name): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $file = $dir . DIRECTORY_SEPARATOR . $name;
            if ($dir !== '' && is_file($file) && is_executable($file)) {
                return $file;
            }
        }

        return null;
    }
}
