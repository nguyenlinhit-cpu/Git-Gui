<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: Repositories/CloneGitHubRepository.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - Sao chép (clone) một kho lưu trữ từ GitHub dạng `owner/repo` về một thư mục
 *      cụ thể trên máy tính cá nhân của người dùng.
 *    - Ưu tiên dùng GitHub CLI (`gh repo clone`) khi máy đã cài `gh`, và tự động
 *      chuyển sang lệnh `git clone` thông qua `GitRunner` nếu không có `gh`.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Thuộc nhóm dịch vụ quản lý kho GitHub (`App\GitHub\Repositories`).
 *    - Gọi tới:
 *      + `App\GitHub\Auth\GitHubSessionStore::loadToken()` & `path()`: kiểm tra phiên đăng nhập.
 *      + `App\GitHub\Api\GitHubCliClient::isAvailable()` & `run()`: thực thi `gh repo clone`.
 *      + `App\Git\GitRunner::run()`: phương án dự phòng chạy `git clone https://github.com/<owner>/<repo>.git`.
 *      + `App\GitHub\GitHubException` & `App\Git\GitException`: xử lý và chuẩn hóa lỗi trả về.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Kiểm tra tên repo dạng `owner/repo` bằng `assertRepoSlug()`, kiểm tra thư mục cha
 *      tồn tại, tên thư mục con hợp lệ và chưa bị trùng trên đĩa.
 *    - Bước 2: Kiểm tra người dùng đã đăng nhập GitHub chưa.
 *    - Bước 3: Nếu máy có `gh`, chạy `gh repo clone <owner>/<repo> <folder>`; ngược lại chạy
 *      `git clone` qua `GitRunner` và trả về đường dẫn thực tế cùng log đầu ra.
 * ============================================================================
 */

namespace App\GitHub\Repositories;

use App\Git\GitException;
use App\Git\GitRunner;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;

/**
 * Clone một repository từ GitHub về thư mục được phép trên máy.
 */
final class CloneGitHubRepository
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;

    /**
     * Chức năng: Khởi tạo dịch vụ clone repository GitHub với bộ lưu phiên, CLI client và GitRunner dự phòng.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$store` (tùy chọn), `$cli` (tùy chọn), `$gitRunner` (tùy chọn, dùng khi máy không có `gh`).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `CloneGitHubRepository`).
     * Gọi đến đâu: Khởi tạo mặc định `GitHubSessionStore`, `GitHubCliClient` và gọi `$this->store->path()`.
     * Cách hoạt động:
     *   - Gán sẵn các đối tượng phụ thuộc vào thuộc tính `readonly`, dùng chung thư mục cấu hình với `$store`.
     */
    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        private readonly ?GitRunner $gitRunner = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
    }

    /**
     * Chức năng: Thực hiện tải bản sao (clone) một repository GitHub về máy trong thư mục `$parentDir`.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$repo` (chuỗi dạng `owner/repo`), `$parentDir` (thư mục cha sẽ chứa bản clone), `$folderName` (tên thư mục con mong muốn, tùy chọn).
     *   - Đầu ra: Mảng `['repo' => string, 'path' => string, 'output' => string]` gồm tên repo, đường dẫn vừa tạo và nội dung log lệnh.
     * Gọi đến đâu: `self::assertRepoSlug()`, `$this->store->loadToken()`, `$this->cli->isAvailable()`,
     *   `$this->cli->run()` (`gh repo clone`), `$this->gitRunner->run()` (`git clone`), `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra định dạng `owner/repo` qua `assertRepoSlug()` và đảm bảo `$parentDir` đang tồn tại trên máy.
     *   - Bước 2: Xác định tên thư mục đích (mặc định là phần tên repo sau dấu `/`), chặn ký tự cấm và báo lỗi 409 nếu thư mục đích đã tồn tại.
     *   - Bước 3: Kiểm tra đã có phiên đăng nhập GitHub chưa (chưa thì báo lỗi 401).
     *   - Bước 4: Ưu tiên chạy `gh repo clone` với timeout 120 giây; nếu máy không cài `gh` thì dùng `$this->gitRunner->run(['clone', ...])` làm phương án dự phòng.
     *   - Bước 5: Trả về đường dẫn chuẩn hóa (`realpath`) và nội dung nhật ký lệnh.
     *
     * @return array{repo: string, path: string, output: string}
     */
    public function run(string $repo, string $parentDir, ?string $folderName = null): array
    {
        $repo = self::assertRepoSlug($repo);

        if (!is_dir($parentDir)) {
            throw new GitHubException("Thư mục đích không tồn tại: {$parentDir}", 400);
        }

        // Nếu người dùng không đặt tên thư mục riêng thì lấy đúng tên repo (phần sau dấu '/').
        $defaultFolder = explode('/', $repo, 2)[1];
        $folder = trim($folderName ?? '');
        if ($folder === '') {
            $folder = $defaultFolder;
        }
        // Chặn '.', '..' và mọi ký tự ngoài tập an toàn để tránh thoát ra khỏi thư mục cha (path traversal).
        if ($folder === '.' || $folder === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $folder) !== 1) {
            throw new GitHubException('Tên thư mục đích chỉ được chứa chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        }

        $targetPath = rtrim($parentDir, "\\/") . DIRECTORY_SEPARATOR . $folder;
        if (file_exists($targetPath)) {
            throw new GitHubException("Thư mục đã tồn tại: {$targetPath}", 409);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi clone repository.', 401);
        }

        // Nhánh ưu tiên: dùng GitHub CLI (`gh repo clone`).
        if ($this->cli->isAvailable()) {
            $res = $this->cli->run(
                ['repo', 'clone', $repo, $folder],
                $parentDir,
                120,
                $token === 'gh-cli' ? null : $token,
            );
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : "Không thể clone repository {$repo}.", 502);
            }

            return [
                'repo' => $repo,
                'path' => realpath($targetPath) ?: $targetPath,
                'output' => trim($res['stdout'] . "\n" . $res['stderr']),
            ];
        }

        // Nhánh dự phòng: dùng `git clone` thông thường qua GitRunner nếu máy không cài `gh`.
        if ($this->gitRunner === null) {
            throw new GitHubException('Máy chưa cài GitHub CLI (gh) và chưa có GitRunner dự phòng để clone.', 501);
        }

        try {
            $gitRes = $this->gitRunner->run(['clone', "https://github.com/{$repo}.git", $folder], $parentDir, 120);
        } catch (GitException $ex) {
            throw new GitHubException($ex->getMessage(), 502, $ex);
        }
        if (!$gitRes->isSuccess()) {
            $err = trim($gitRes->stderr !== '' ? $gitRes->stderr : $gitRes->stdout);
            throw new GitHubException($err !== '' ? $err : "Không thể clone repository {$repo}.", 502);
        }

        return [
            'repo' => $repo,
            'path' => realpath($targetPath) ?: $targetPath,
            'output' => trim($gitRes->stdout . "\n" . $gitRes->stderr),
        ];
    }

    /**
     * Chức năng: Kiểm tra và làm sạch định danh repository theo chuẩn `owner/repo` để ngăn tham số độc hại.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$repo` (chuỗi cần kiểm tra).
     *   - Đầu ra: Chuỗi `owner/repo` hợp lệ đã cắt khoảng trắng; nếu sai ném `GitHubException` mã 400.
     * Gọi đến đâu: `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Cắt khoảng trắng và tách chuỗi theo dấu `/`.
     *   - Bước 2: Đảm bảo có đúng 2 phần, chỉ chứa chữ/số/`.`, `_`, `-`, không phải `.` hay `..`, và không bắt đầu bằng dấu `-` (tránh bị lệnh CLI hiểu nhầm là tùy chọn `--flag`).
     *   - Bước 3: Nếu hợp lệ thì trả về `$repo`; ngược lại báo lỗi 400 kèm ví dụ minh họa.
     */
    public static function assertRepoSlug(string $repo): string
    {
        $repo = trim($repo);
        $parts = explode('/', $repo);
        // Chặn các phần bắt đầu bằng '-' để tránh bị `gh` hoặc `git` hiểu nhầm thành tùy chọn dòng lệnh (argument injection).
        if (
            count($parts) !== 2
            || preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo) !== 1
            || in_array('.', $parts, true)
            || in_array('..', $parts, true)
            || str_starts_with($parts[0], '-')
            || str_starts_with($parts[1], '-')
        ) {
            throw new GitHubException('Tên repository phải có dạng owner/repo (vd. LoiHoRyan/Git-Gui).', 400);
        }

        return $repo;
    }
}
