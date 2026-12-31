<?php
/**
 * Làm gì: Chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
 * Dùng đến:
 * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
 * - backend/src/GitHub/Repository/Browsing/ReadRepositoryOverview.php: gom thông tin kho, nhánh, tệp và phần giới thiệu cho trang xem kho GitHub.
 * - backend/src/GitHub/Repository/Browsing/ReadRepositoryFile.php: đọc một tệp GitHub và ngăn hiển thị tệp quá lớn hoặc nội dung không phải văn bản.
 * - backend/src/GitHub/Repository/Transfer/DownloadRepositoryArchive.php: tải nhánh GitHub được chọn thành tệp nén ZIP.
 * - backend/src/GitHub/Repository/Transfer/CloneRepositoryBranch.php: tải riêng nhánh GitHub về máy mà không ghi thông tin đăng nhập vào kho được tải.
 * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
 */


declare(strict_types=1);

namespace App\GitHub\Repository;

use App\GitHub\Auth\GitHubSessionStore;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\Git\GitRunner;
use App\GitHub\Repository\DataAccess\RepositoryGateway;

use App\GitHub\Repository\Browsing\ReadRepositoryFile;
use App\GitHub\Repository\Browsing\ReadRepositoryOverview;
use App\GitHub\Repository\Transfer\CloneRepositoryBranch;
use App\GitHub\Repository\Transfer\DownloadRepositoryArchive;

final class ReadGitHubRepository
{
    private readonly RepositoryGateway $gateway;

    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để chuyển việc xem kho, đọc tệp, tải tệp nén và tải kho về máy cho đúng phần xử lý.
     */
    public function __construct(
        ?GitHubApiClient $client = null,
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
    ) {
        $this->gateway = new RepositoryGateway($client, $store, $cli);
    }

    /**
     * Làm gì: Gom thông tin kho, nhánh và tệp để mở trang xem kho GitHub.
     */
    public function readOverview(string $owner, string $repo, ?string $ref = null, string $path = ''): array
    {
        return (new ReadRepositoryOverview($this->gateway))->run($owner, $repo, $ref, $path);
    }

    /**
     * Làm gì: Nhờ phần đọc tệp lấy nội dung tệp GitHub được chọn.
     */
    public function readFile(string $owner, string $repo, string $path, ?string $ref = null): array
    {
        return (new ReadRepositoryFile($this->gateway))->run($owner, $repo, $path, $ref);
    }

    /**
     * Làm gì: Nhờ phần tải tệp nén lấy nhánh GitHub được chọn.
     */
    public function downloadZip(string $owner, string $repo, ?string $ref = null): array
    {
        return (new DownloadRepositoryArchive($this->gateway))->run($owner, $repo, $ref);
    }

    /**
     * Làm gì: Nhờ phần tải kho lưu nhánh GitHub về máy.
     */
    public function cloneBranch(
        GitRunner $runner,
        string $owner,
        string $repo,
        ?string $ref,
        string $parentDir,
        ?string $remoteUrlOverride = null,
    ): array {
        return (new CloneRepositoryBranch($this->gateway))->run($runner, $owner, $repo, $ref, $parentDir, $remoteUrlOverride);
    }

    /**
     * Làm gì: Tạo tên thư mục từ tên kho và tên nhánh.
     */
    public static function buildBranchLabel(string $repo, string $branch): string
    {
        return RepositoryInput::buildBranchLabel($repo, $branch);
    }
}
