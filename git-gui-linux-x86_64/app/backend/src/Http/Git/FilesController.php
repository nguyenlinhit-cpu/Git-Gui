<?php

declare(strict_types=1);

namespace App\Http\Git;

use App\Git\RepositoryFiles\BrowseRepositoryFiles;
use App\Git\RepositoryFiles\RestoreRepositoryFiles;
use App\Git\RepositoryFiles\SaveRepositoryFile;
use App\Http\EndpointController;
use App\Http\HttpException;

final class FilesController extends EndpointController
{
    public const ROUTES = [
        '/api/explorer' => 'explorer',
        '/api/file/save' => 'saveFile',
        '/api/restore' => 'restore',
    ];

    public function explorer(): array
    {
        $this->context->request->requireMethod('GET');

        if ($this->context->request->query('tracked') === '1') {
            return ['files' => (new RestoreRepositoryFiles($this->context->repository()))->listTrackedFiles()];
        }

        return (new BrowseRepositoryFiles($this->context->repository()))->run($this->context->request->query('file'));
    }

    public function saveFile(): array
    {
        $this->context->request->requireMethod('POST');
        if (trim($this->context->request->cwd() ?? '') === '') {
            throw new HttpException('Cần chọn thư mục repo trước khi lưu tệp.');
        }
        $file = $this->context->request->bodyString('file');
        if ($file === null || trim($file) === '') {
            throw new HttpException('Thiếu tham số file.');
        }
        $content = $this->context->request->bodyString('content');
        if ($content === null) {
            throw new HttpException('Thiếu tham số content.');
        }

        return (new SaveRepositoryFile($this->context->repository()))->run($file, $content);
    }

    public function restore(): array
    {
        $this->context->request->requireMethod('POST');
        // Bắt buộc người dùng chỉ định rõ cwd cho thao tác khôi phục để tránh vô tình ghi đè thư mục gốc chạy server.
        if (trim($this->context->request->cwd() ?? '') === '') {
            throw new HttpException('Cần chọn thư mục repo trước khi khôi phục.');
        }
        $scope = $this->context->request->bodyString('scope') ?? '';
        (new RestoreRepositoryFiles($this->context->repository()))->run(
            $scope,
            $this->context->request->bodyString('hash') ?? '',
            $this->context->request->bodyString('file'),
            $scope === 'files' ? $this->context->request->bodyStringList('files') : [],
        );

        return [];
    }
}
