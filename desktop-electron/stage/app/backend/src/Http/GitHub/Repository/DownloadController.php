<?php

declare(strict_types=1);

namespace App\Http\GitHub\Repository;

use App\GitHub\Repository\ReadGitHubRepository;
use App\Machine\Directories\DirectoryException;
use App\Machine\Directories\PathGuard;
use App\Http\EndpointController;

final class DownloadController extends EndpointController
{
    public const ROUTES = [
        '/api/github/clone' => 'githubClone',
        '/api/github/zip' => 'githubZip',
    ];

    public function githubClone(): array
    {
        $this->context->request->requireMethod('POST');
        // Tắt giới hạn thời gian chạy PHP vì quá trình tải và clone repo lớn có thể kéo dài.
        set_time_limit(0);
        $requestedDir = $this->context->request->bodyString('targetDir');
        $targetParent = $requestedDir !== null && trim($requestedDir) !== ''
            ? $this->context->guard->resolve($requestedDir)
            : $this->resolveDownloadsDirectory();
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return ['clone' => $reader->cloneBranch(
            $this->context->runner,
            $this->context->request->bodyString('owner') ?? '',
            $this->context->request->bodyString('repo') ?? '',
            $this->context->request->bodyString('ref'),
            $targetParent,
        )];
    }

    private function resolveDownloadsDirectory(): string
    {
        $candidates = [];
        $xdgDownload = getenv('XDG_DOWNLOAD_DIR');
        if (is_string($xdgDownload) && trim($xdgDownload) !== '') {
            $candidates[] = trim($xdgDownload);
        }
        $home = getenv('HOME') ?: getenv('USERPROFILE') ?: '';
        if (is_string($home) && trim($home) !== '') {
            $candidates[] = rtrim($home, '/\\') . DIRECTORY_SEPARATOR . 'Downloads';
        }
        $candidates[] = rtrim($this->context->defaultCwd, '/\\') . DIRECTORY_SEPARATOR . 'Downloads';

        foreach ($candidates as $dir) {
            // Ưu tiên dùng ngay nếu thư mục Downloads đã có sẵn và nằm trong vùng PathGuard cho phép.
            if (is_dir($dir)) {
                try {
                    return $this->context->guard->resolve($dir);
                } catch (DirectoryException) {
                    continue;
                }
            }
            // Nếu thư mục Downloads chưa tồn tại nhưng thư mục cha hợp lệ -> tự tạo mới bên trong vùng cho phép.
            $parent = dirname($dir);
            if ($parent !== '' && is_dir($parent)) {
                try {
                    $resolvedParent = $this->context->guard->resolve($parent);
                    $target = $resolvedParent . DIRECTORY_SEPARATOR . basename($dir);
                    if (!is_dir($target)) {
                        @mkdir($target, 0755, true);
                    }
                    if (is_dir($target)) {
                        return $this->context->guard->resolve($target);
                    }
                } catch (DirectoryException) {
                    continue;
                }
            }
        }

        // Phương án dự phòng cuối cùng nếu không có thư mục Downloads nào khả dụng.
        return $this->context->guard->resolve($this->context->defaultCwd);
    }

    public function githubZip(): array
    {
        $this->context->request->requireMethod('GET');
        set_time_limit(0);
        $reader = $this->context->githubRepoReader ?? new ReadGitHubRepository();

        return ['__binary' => $reader->downloadZip(
            $this->context->request->query('owner') ?? '',
            $this->context->request->query('repo') ?? '',
            $this->context->request->query('ref'),
        )];
    }
}
