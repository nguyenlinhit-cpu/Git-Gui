<?php
/**
 * Làm gì: Đọc một tệp GitHub và ngăn hiển thị tệp quá lớn hoặc nội dung không phải văn bản.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
 * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
 * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
 */


declare(strict_types=1);

namespace App\GitHub\Repository\Browsing;

use App\GitHub\Repository\RepositoryInput;

use App\GitHub\GitHubException;
use App\GitHub\Repository\DataAccess\RepositoryGateway;

final class ReadRepositoryFile
{
    private const MAX_FILE_BYTES = 1_048_576;

    /**
     * Làm gì: Chuẩn bị nơi đọc GitHub và giữ thông tin đăng nhập cần.
     */
    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    /**
     * Làm gì: Đọc một tệp GitHub để hiển thị nội dung văn bản.
     * Cách làm:
     * 1. Kiểm tra tên kho, đường dẫn, nhánh và tài khoản đang.
     * 2. Đọc tệp, từ chối thư mục hoặc tệp lớn hơn 1 MB và giải mã nội dung nếu cần.
     * 3. Nhận biết nội dung không phải văn bản để không hiển thị thành chữ rác.
     * Dùng đến:
     * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
     * - backend/src/GitHub/GitHubException.php: giữ thông báo lỗi khi làm việc với GitHub và mã kết quả cần báo cho giao diện.
     * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
     */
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
