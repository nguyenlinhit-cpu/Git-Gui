<?php

declare(strict_types=1);

namespace App\GitHub\Repository\Browsing;

use App\GitHub\Repository\RepositoryInput;

use App\GitHub\GitHubException;
use App\GitHub\Repository\DataAccess\RepositoryGateway;

final class ReadRepositoryFile
{
    private const MAX_FILE_BYTES = 1_048_576;

    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    public function run(string $owner, string $repo, string $path, ?string $ref = null): array
    {
        $owner = RepositoryInput::validateSegment($owner, 'owner');
        $repo = RepositoryInput::validateSegment($repo, 'repo');
        $cleanPath = RepositoryInput::validatePath($path);
        if ($cleanPath === '') {
            throw new GitHubException('Thiếu đường dẫn tệp cần xem.', 400);
        }
        $cleanRef = RepositoryInput::validateRef($ref);
        $token = $this->gateway->requireToken();

        $encodedPath = RepositoryInput::encodeRepoPath($cleanPath);
        $endpoint = "repos/{$owner}/{$repo}/contents/{$encodedPath}"
            . ($cleanRef !== null ? '?ref=' . rawurlencode($cleanRef) : '');
        $data = $this->gateway->apiGet($token, $endpoint);

        if (array_is_list($data) || ($data['type'] ?? '') === 'dir') {
            throw new GitHubException('Đường dẫn được chọn là thư mục, không phải tệp.', 400);
        }

        $size = isset($data['size']) && is_numeric($data['size']) ? (int) $data['size'] : 0;
        if ($size > self::MAX_FILE_BYTES) {
            throw new GitHubException('Tệp vượt quá 1 MB nên không hiển thị trực tiếp.', 413);
        }

        $raw = '';
        // GitHub chia chuỗi base64 thành nhiều dòng bằng \n, cần xóa \r/\n trước khi base64_decode.
        if (($data['encoding'] ?? null) === 'base64' && is_string($data['content'] ?? null)) {
            $decoded = base64_decode(str_replace(["\r", "\n"], '', $data['content']), true);
            $raw = is_string($decoded) ? $decoded : '';
        } elseif (is_string($data['content'] ?? null)) {
            $raw = $data['content'];
        }

        // Dấu hiệu chuẩn để nhận diện tệp nhị phân: sự xuất hiện của byte NUL (\0).
        $isBinary = str_contains($raw, "\0");

        return [
            'name' => is_string($data['name'] ?? null) && $data['name'] !== '' ? $data['name'] : basename($cleanPath),
            'path' => is_string($data['path'] ?? null) && $data['path'] !== '' ? $data['path'] : $cleanPath,
            'size' => $size > 0 ? $size : strlen($raw),
            'isBinary' => $isBinary,
            'content' => $isBinary ? '' : $raw,
            'htmlUrl' => is_string($data['html_url'] ?? null) ? $data['html_url'] : '',
        ];
    }
}
