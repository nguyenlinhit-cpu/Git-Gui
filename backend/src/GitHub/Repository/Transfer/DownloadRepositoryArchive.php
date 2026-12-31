<?php
/**
 * Làm gì: Tải nhánh GitHub được chọn thành tệp nén ZIP.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
 * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
 */


declare(strict_types=1);

namespace App\GitHub\Repository\Transfer;

use App\GitHub\Repository\RepositoryInput;

use App\GitHub\Repository\DataAccess\RepositoryGateway;

final class DownloadRepositoryArchive
{
    /**
     * Làm gì: Chuẩn bị nơi đọc GitHub và giữ thông tin đăng nhập cần.
     */
    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    /**
     * Làm gì: Tải nhánh GitHub đã chọn thành tệp nén ZIP.
     * Cách làm:
     * 1. Kiểm tra kho và tài khoản, rồi xác định nhánh mặc định nếu chưa chọn.
     * 2. Tải bằng kết nối trực tiếp; nếu dùng gh mà không đọc được mã truy cập thì nhờ gh tải.
     * 3. Gom tên tệp, loại tệp và nội dung nén để người dùng tải xuống.
     * Dùng đến:
     * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
     * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
     */
    public function run(string $owner, string $repo, ?string $ref = null): array
    {
        $owner = RepositoryInput::validateSegment($owner, 'owner');
        $repo = RepositoryInput::validateSegment($repo, 'repo');
        $cleanRef = RepositoryInput::validateRef($ref);
        $token = $this->gateway->requireToken();

        if ($cleanRef === null) {
            $repoData = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}");
            $cleanRef = is_string($repoData['default_branch'] ?? null) && trim($repoData['default_branch']) !== ''
                ? trim($repoData['default_branch'])
                : 'main';
        }

        $endpoint = "repos/{$owner}/{$repo}/zipball/" . RepositoryInput::encodeRepoPath($cleanRef);
        if ($token === 'gh-cli') {
            // Ưu tiên lấy token thực của gh để tải bằng HTTP client (theo 302 ổn định hơn), không được mới dùng `gh api` raw.
            $realToken = $this->gateway->cli->readAuthToken();
            $body = $realToken !== null
                ? $this->gateway->client->downloadBinary($realToken, $endpoint)
                : $this->gateway->cli->apiGetRaw($endpoint);
        } else {
            $body = $this->gateway->client->downloadBinary($token, $endpoint);
        }

        return [
            'filename' => RepositoryInput::buildBranchLabel($repo, $cleanRef) . '.zip',
            'contentType' => 'application/zip',
            'body' => $body,
        ];
    }
}
