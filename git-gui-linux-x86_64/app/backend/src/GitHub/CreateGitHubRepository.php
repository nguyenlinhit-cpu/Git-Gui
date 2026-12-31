<?php

declare(strict_types=1);

namespace App\GitHub;

final class CreateGitHubRepository
{
    public function __construct(
        private readonly GitHubApiClient $client = new GitHubApiClient(),
        private readonly GitHubSessionStore $store = new GitHubSessionStore(),
        private readonly ?GitHubCliClient $cli = null,
    ) {}

    public function run(string $name, string $description, bool $private, bool $readme, string $gitignore, string $license, string $hash): array
    {
        $token = $this->store->loadToken();
        if ($token === null) {
            throw new GitHubException('Chưa đăng nhập GitHub. Hãy đăng nhập trước khi tạo repository.', 401);
        }
        $name = trim($name);
        if (!preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/', $name) || in_array($name, ['.', '..'], true)) {
            throw new GitHubException('Tên repo phải có 1–100 ký tự, chỉ gồm chữ ASCII, số, dấu chấm, gạch ngang hoặc gạch dưới.', 400);
        }
        $descriptionLength = preg_match_all('/./us', $description);
        if ($descriptionLength === false || $descriptionLength > 350) {
            throw new GitHubException('Mô tả phải là văn bản UTF-8, tối đa 350 ký tự.', 400);
        }
        if (!in_array($hash, ['sha1', 'sha256'], true)
            || ($gitignore !== '' && !preg_match('/\A[A-Za-z0-9_.+ -]{1,100}\z/', $gitignore))
            || ($license !== '' && !preg_match('/\A[a-z0-9.-]{1,100}\z/', $license))) {
            throw new GitHubException('Mẫu .gitignore, license hoặc thuật toán hash không hợp lệ.', 400);
        }
        if ($token === 'gh-cli') {
            $cli = $this->cli ?? new GitHubCliClient(null, dirname($this->store->path()));
            $token = $cli->readAuthToken();
            if ($token === null) {
                throw new GitHubException('Không đọc được phiên GitHub CLI. Hãy đăng nhập lại.', 401);
            }
        }
        $payload = ['name' => $name, 'description' => trim($description), 'private' => $private,
            'auto_init' => $readme, 'hash_algorithm' => $hash];
        if ($gitignore !== '') $payload['gitignore_template'] = $gitignore;
        if ($license !== '') $payload['license_template'] = $license;
        return $this->client->createRepository($token, $payload);
    }
}
