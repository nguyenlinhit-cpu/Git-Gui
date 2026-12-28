<?php

declare(strict_types=1);
namespace App\GitHub\Issues\Discussion;

use App\GitHub\GitHubException;
use App\GitHub\Issues\IssueRepository;
use App\GitHub\Labels\LabelInput;

final class CreateIssueComment
{
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    public function run(string $owner, string $repo, int $number, string $body): array
    {
        LabelInput::text($body, 65536, true);
        $scope = $this->repository->open($owner, $repo);
        $issue = $this->repository->normalize($this->repository->read($scope, $number), $scope);
        if (!$issue['canComment']) throw new GitHubException('Không thể bình luận: repository archived hoặc cuộc thảo luận đã khóa với tài khoản này.', 403);
        $comment = $this->repository->access->mutate($scope, 'issues/' . $number . '/comments', 'POST', ['body' => $body])['data'];
        if (!is_int($comment['id'] ?? null)) throw new GitHubException('GitHub trả về bình luận thiếu ID. Hãy tải lại lịch sử trước khi gửi lại.', 502);
        return ['id' => $comment['id']];
    }
}
