<?php
/**
 * Làm gì: Đọc chi tiết một việc cần giải quyết trên GitHub cùng quyền thao tác của người xem.
 * Dùng đến:
 * - backend/src/GitHub/Issues/IssueRepository.php: đọc và sắp xếp thông tin công việc GitHub, kèm quyền sửa và trao đổi.
 */


declare(strict_types=1);


namespace App\GitHub\Issues;
final class GetIssue
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc chi tiết một việc cần giải quyết trên GitHub cùng quyền thao tác của người xem.
     */
    public function __construct(private readonly IssueRepository $repository = new IssueRepository()) {}

    /**
     * Làm gì: Đọc chi tiết một việc cần giải quyết trên GitHub cùng quyền thao tác của người xem.
     */
    public function run(string $owner, string $repo, int $number): array
    {
        $scope = $this->repository->open($owner, $repo);
        return $this->repository->normalize($this->repository->read($scope, $number), $scope);
    }
}
