<?php

declare(strict_types=1);

namespace App\Machine\FolderPicker;

/*
 * Mở hộp thoại chọn thư mục thật của hệ điều hành:
 * - Windows: IFileOpenDialog (Explorer hiện đại) qua PowerShell -STA.
 * - macOS: osascript choose folder.
 * - Linux: zenity hoặc kdialog (cần biến DISPLAY hoặc WAYLAND_DISPLAY).
 */
final class NativeFolderPicker
{
    public const UNSUPPORTED_CODE = 501;

    /**
     * Trả về đường dẫn thư mục người dùng chọn, hoặc null nếu bấm Huỷ.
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

    private function pickOnWindows(?string $startDir): ?string
    {
        $powershell = $this->findWindowsPowerShell();
        if ($powershell === null) {
            throw new \RuntimeException(
                'Không tìm thấy Windows PowerShell để mở hộp thoại chọn thư mục.',
                self::UNSUPPORTED_CODE,
            );
        }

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
                $cmd[] = '-StartB64';
                $cmd[] = base64_encode($startDir);
            }

            $res = $this->runCommand($cmd);
        } finally {
            @unlink($scriptPath);
        }

        if ($res['exitCode'] !== 0) {
            $detail = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
            throw new \RuntimeException(
                $detail !== '' ? "Không mở được hộp thoại Windows: {$detail}" : 'Không mở được hộp thoại Windows.',
            );
        }

        $out = trim($res['stdout']);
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
            if (str_contains($res['stderr'], '-128') || stripos($res['stderr'], 'User canceled') !== false) {
                return null;
            }
            $detail = trim($res['stderr']);
            throw new \RuntimeException($detail !== '' ? "Không mở được hộp thoại macOS: {$detail}" : 'Không mở được hộp thoại macOS.');
        }

        $path = rtrim($res['stdout'], "\r\n");

        return $path === '' ? null : $path;
    }

    private function pickOnLinux(?string $startDir): ?string
    {
        $display = getenv('DISPLAY');
        $wayland = getenv('WAYLAND_DISPLAY');
        if (($display === false || $display === '') && ($wayland === false || $wayland === '')) {
            throw new \RuntimeException(
                'Môi trường Linux hiện không có màn hình (DISPLAY/WAYLAND_DISPLAY).',
                self::UNSUPPORTED_CODE,
            );
        }

        $zenity = $this->findExecutable('zenity');
        if ($zenity !== null) {
            $cmd = [$zenity, '--file-selection', '--directory', '--title=Chọn thư mục Repository'];
            if ($startDir !== null) {
                $cmd[] = '--filename=' . rtrim($startDir, '/') . '/';
            }
            $res = $this->runCommand($cmd);
            $detail = trim($res['stderr']);
            // Zenity also exits with 1 when GTK cannot connect to the display.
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

    private function normalizeStart(?string $start): ?string
    {
        if ($start !== null && trim($start) !== '' && is_dir($start)) {
            return $start;
        }

        $home = getenv(PHP_OS_FAMILY === 'Windows' ? 'USERPROFILE' : 'HOME');

        return ($home !== false && $home !== '' && is_dir($home)) ? $home : null;
    }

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
