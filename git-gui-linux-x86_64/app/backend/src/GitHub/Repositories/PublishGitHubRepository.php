<?php

declare(strict_types=1);

/*
 * ============================================================================
 * TỔNG QUAN FILE: Repositories/PublishGitHubRepository.php
 * ============================================================================
 *
 * 1. CHỨC NĂNG CỦA FILE:
 *    - "Xuất bản" một kho Git đang có sẵn trên máy tính lên thành kho lưu trữ mới trên GitHub
 *      (tương tự nút "Publish repository" trong GitHub Desktop).
 *    - Tự động tạo kho trên GitHub với chế độ hiển thị `public` hoặc `private`, gắn remote `origin`
 *      vào kho local và (nếu chọn `$push = true`) đẩy luôn nhánh hiện tại lên GitHub.
 *
 * 2. LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *    - Thuộc nhóm dịch vụ quản lý kho GitHub `App\GitHub\Repositories`.
 *    - Gọi tới:
 *      + `App\GitHub\Auth\GitHubSessionStore::loadToken()` & `path()`: kiểm tra đăng nhập và đọc token.
 *      + `App\GitHub\Api\GitHubCliClient::isAvailable()` & `run()`: chạy `gh repo create --source=. --remote=origin ...`.
 *      + `App\GitHub\Api\GitHubApiClient::requestJson()`: gọi `POST /user/repos` khi máy không cài `gh`.
 *      + `App\Git\GitRepository::run()` & `runOrFail()`: thêm remote `origin`, đọc tên nhánh hiện tại và chạy `git push -u origin <branch>`.
 *      + `App\GitHub\GitHubException` & `App\Git\GitException`: xử lý và báo lỗi thân thiện.
 *
 * 3. CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *    - Bước 1: Kiểm tra tên repo (`assertRepoName`), chế độ hiển thị (`public`/`private`), và phiên đăng nhập.
 *    - Bước 2: Nếu máy có `gh`, chạy 1 lệnh `gh repo create` duy nhất (tạo repo, gắn `origin`, tùy chọn `--push`)
 *      rồi trích xuất đường dẫn GitHub từ đầu ra.
 *    - Bước 3: Nếu không có `gh` (và đang dùng token thường), gọi REST API `POST /user/repos`,
 *      sau đó tự chạy `git remote add origin` và `git push -u origin <nhánh hiện tại>`.
 * ============================================================================
 */

namespace App\GitHub\Repositories;

use App\Git\GitException;
use App\Git\GitRepository;
use App\GitHub\Api\GitHubApiClient;
use App\GitHub\Api\GitHubCliClient;
use App\GitHub\GitHubException;
use App\GitHub\Auth\GitHubSessionStore;

/**
 * Tạo repository mới trên GitHub từ repo Git local hiện tại (`gh repo create` hoặc REST API).
 */
final class PublishGitHubRepository
{
    private readonly GitHubSessionStore $store;
    private readonly GitHubCliClient $cli;
    private readonly GitHubApiClient $api;

    /**
     * Chức năng: Khởi tạo dịch vụ xuất bản repository local lên GitHub với bộ lưu phiên, CLI client và API client.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$store` (tùy chọn), `$cli` (tùy chọn), `$api` (tùy chọn).
     *   - Đầu ra: Không trả về giá trị (khởi tạo đối tượng `PublishGitHubRepository`).
     * Gọi đến đâu: Khởi tạo mặc định `GitHubSessionStore`, `GitHubCliClient`, `GitHubApiClient` và gọi `$this->store->path()`.
     * Cách hoạt động:
     *   - Gán sẵn các thành phần phụ thuộc vào thuộc tính `readonly`, đặt thư mục cấu hình `gh` cùng chỗ với tệp phiên.
     */
    public function __construct(
        ?GitHubSessionStore $store = null,
        ?GitHubCliClient $cli = null,
        ?GitHubApiClient $api = null,
    ) {
        $this->store = $store ?? new GitHubSessionStore();
        $this->cli = $cli ?? new GitHubCliClient(null, dirname($this->store->path()));
        $this->api = $api ?? new GitHubApiClient();
    }

    /**
     * Chức năng: Tạo repository mới trên GitHub từ repo Git local hiện tại, gắn remote `origin` và tùy chọn đẩy code lên ngay.
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$repository` (kho Git local), `$name` (tên repo hoặc `owner/repo`), `$visibility` (`'private'` hoặc `'public'`), `$push` (có push ngay không, mặc định `true`).
     *   - Đầu ra: Mảng `['name' => string, 'visibility' => string, 'url' => ?string, 'output' => string]`.
     * Gọi đến đâu: `self::assertRepoName()`, `$this->store->loadToken()`, `$this->cli->isAvailable()`, `$this->cli->run()` (`gh repo create`),
     *   `$this->api->requestJson()` (`POST /user/repos`), `$repository->run()` (`git symbolic-ref`), `$repository->runOrFail()` (`git remote add`, `git push`), `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Kiểm tra tên repo qua `assertRepoName()`, kiểm tra `$visibility` chỉ nhận `public`/`private`, và xác nhận đã đăng nhập GitHub.
     *   - Bước 2: Nếu có `gh`: gọi `gh repo create <name> --source=. --remote=origin --<vis>` (thêm `--push` nếu bật), rồi tách URL `https://github.com/...` từ kết quả trả về.
     *   - Bước 3: Nếu không có `gh`: báo lỗi 501 nếu phiên là `'gh-cli'`; nếu dùng token thường thì gọi `POST /user/repos` tạo kho, tiếp đó chạy `git remote add origin <clone_url>` và (nếu `$push`) xác định nhánh hiện tại rồi `git push -u origin <branch>`.
     *
     * @return array{name: string, visibility: string, url: ?string, output: string}
     */
    public function run(GitRepository $repository, string $name, string $visibility = 'private', bool $push = true): array
    {
        $name = self::assertRepoName($name);
        $vis = strtolower(trim($visibility));
        if (!in_array($vis, ['public', 'private'], true)) {
            throw new GitHubException('Chế độ hiển thị chỉ hỗ trợ public hoặc private.', 400);
        }

        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Bạn cần đăng nhập GitHub trước khi tạo repository.', 401);
        }

        // Nhánh ưu tiên: dùng GitHub CLI để tạo kho, gắn remote origin và đẩy code trong 1 lệnh duy nhất.
        if ($this->cli->isAvailable()) {
            $args = ['repo', 'create', $name, '--source=.', '--remote=origin', '--' . $vis];
            if ($push) {
                $args[] = '--push';
            }
            $res = $this->cli->run($args, $repository->path, 60, $token === 'gh-cli' ? null : $token);
            if ($res['exitCode'] !== 0) {
                $err = trim($res['stderr'] !== '' ? $res['stderr'] : $res['stdout']);
                throw new GitHubException($err !== '' ? $err : "Không tạo được repository {$name} trên GitHub.", 502);
            }

            $output = trim($res['stdout'] . "\n" . $res['stderr']);
            // Tìm liên kết https://github.com/... trong văn bản log của `gh` để trả về cho giao diện.
            $url = preg_match('#https://github\.com/\S+#', $output, $m) === 1 ? $m[0] : null;

            return [
                'name' => $name,
                'visibility' => $vis,
                'url' => $url,
                'output' => $output,
            ];
        }

        if ($token === 'gh-cli') {
            throw new GitHubException('Không tìm thấy GitHub CLI (gh) để thực hiện tạo repository.', 501);
        }

        // Nhánh dự phòng: gọi REST API tạo kho mới, rồi tự chạy git remote add & git push.
        $repoOnly = str_contains($name, '/') ? explode('/', $name, 2)[1] : $name;
        $created = $this->api->createRepository($token, [
            'name' => $repoOnly,
            'private' => $vis === 'private',
        ]);
        $cloneUrl = is_string($created['clone_url'] ?? null) ? $created['clone_url'] : null;
        $htmlUrl = is_string($created['html_url'] ?? null) ? $created['html_url'] : null;

        if ($cloneUrl !== null) {
            try {
                $repository->runOrFail(['remote', 'add', 'origin', $cloneUrl]);
                if ($push) {
                    // Đọc tên nhánh hiện tại của HEAD; nếu không đọc được thì mặc định là 'main'.
                    $branchRes = $repository->run(['symbolic-ref', '--short', 'HEAD']);
                    $branch = $branchRes->isSuccess() && trim($branchRes->stdout) !== '' ? trim($branchRes->stdout) : 'main';
                    $repository->runOrFail(['push', '-u', 'origin', $branch], 60);
                }
            } catch (GitException $ex) {
                throw new GitHubException($ex->getMessage(), 502, $ex);
            }
        }

        return [
            'name' => is_string($created['full_name'] ?? null) ? $created['full_name'] : $name,
            'visibility' => $vis,
            'url' => $htmlUrl,
            'output' => $htmlUrl !== null ? "Đã tạo {$htmlUrl}" : "Đã tạo {$name}",
        ];
    }

    /**
     * Chức năng: Kiểm tra tên repository đầu vào có hợp lệ hay không (cho phép dạng `ten-repo` hoặc `owner/ten-repo`).
     * Đầu vào / Đầu ra:
     *   - Đầu vào: `$name` (tên kho người dùng nhập).
     *   - Đầu ra: Chuỗi tên đã cắt khoảng trắng nếu hợp lệ; nếu sai ném `GitHubException` mã 400.
     * Gọi đến đâu: `GitHubException`.
     * Cách hoạt động:
     *   - Bước 1: Cắt khoảng trắng và tách theo dấu `/`.
     *   - Bước 2: Chặn chuỗi rỗng, quá 2 phần, chứa phần rỗng/`.`/`..`, bắt đầu bằng `-` (tránh bị CLI hiểu nhầm là flag), hoặc chứa ký tự ngoài `[A-Za-z0-9_.-]`.
     *   - Bước 3: Trả về `$name` sạch nếu đạt tất cả điều kiện.
     */
    public static function assertRepoName(string $name): string
    {
        $name = trim($name);
        $parts = explode('/', $name);
        $hasInvalidPart = in_array('', $parts, true)
            || in_array('.', $parts, true)
            || in_array('..', $parts, true);
        // Ngăn tiêm tham số dòng lệnh (dấu '-' ở đầu) và các ký tự không hợp lệ trong tên repo GitHub.
        if (
            $name === ''
            || count($parts) > 2
            || $hasInvalidPart
            || str_starts_with($parts[0], '-')
            || (isset($parts[1]) && str_starts_with($parts[1], '-'))
            || preg_match('/^[A-Za-z0-9_.-]+(\/[A-Za-z0-9_.-]+)?$/', $name) !== 1
        ) {
            throw new GitHubException('Tên repository không hợp lệ (dùng dạng ten-repo hoặc owner/ten-repo).', 400);
        }

        return $name;
    }
}
