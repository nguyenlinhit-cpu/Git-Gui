<?php

declare(strict_types=1);

namespace App\Http\Machine;

use App\Machine\Directories\DirectoryBrowser;
use App\Machine\FolderPicker\NativeFolderPicker;
use App\Http\EndpointController;
use App\Http\HttpException;

final class DirectoriesController extends EndpointController
{
    public const ROUTES = [
        '/api/browse' => 'browse',
        '/api/pick-folder' => 'pickFolder',
    ];

    public function browse(): array
    {
        $this->context->request->requireMethod('GET');

        return ['browse' => (new DirectoryBrowser($this->context->guard))->list($this->context->request->query('path'))];
    }

    public function pickFolder(): array
    {
        $this->context->request->requireMethod('POST');
        // Tắt giới hạn thời gian thực thi PHP vì không thể đoán người dùng mất bao lâu để chọn thư mục.
        set_time_limit(0);
        $start = $this->context->request->bodyString('start');

        try {
            $folder = (new NativeFolderPicker())->pick($start);
        } catch (\RuntimeException $ex) {
            if ($ex->getCode() === NativeFolderPicker::UNSUPPORTED_CODE) {
                throw new HttpException($ex->getMessage(), 501, ['unsupported' => true]);
            }

            throw new HttpException($ex->getMessage(), 500);
        }

        if ($folder === null) {
            return ['folder' => null];
        }

        return ['folder' => $this->context->guard->resolve($folder)];
    }
}
