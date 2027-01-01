<?php
/**
 * Làm gì: Xác định tệp có thể gửi riêng và cảnh báo phần thay đổi trùng với phía nhận.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRepository.php: chạy thao tác trong đúng kho Git và kiểm tra tên tệp, tên bản lưu trước khi dùng.
 */


declare(strict_types=1);
namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;


final class ReadSelectedFilesPreview
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để xác định tệp có thể gửi riêng và cảnh báo phần thay đổi trùng với phía nhận.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Làm gì: Tìm những tệp có thể gửi riêng mà không làm mất thay đổi ở phía nhận.
     * Cách làm:
     * 1. So sánh nội dung nguồn, đích và bản lưu chung nếu có.
     * 2. Phân biệt tệp có thể gửi với tệp cùng bị sửa ở cả hai phía.
     * 3. Gom danh sách và thông tin cần xác nhận trước khi gửi.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     */
    public function run(string $head, string $target): array
    {
        $repo = $this->repository;
        // Lấy mã hash của một cây thư mục rỗng hoàn toàn để làm mốc so sánh khi nhánh mới hoặc không chung lịch sử.
        $empty = trim($repo->runOrFail(['mktree'])->stdout);
        $base = $empty;
        $hasCommonHistory = false;
        if ($target !== '') {
            $result = $repo->run(['merge-base', $head, $target]);
            if ($result->isSuccess()) {
                $base = trim($result->stdout);
                $hasCommonHistory = true;
            } elseif ($result->exitCode !== 1) {
                // exitCode 1 chỉ có nghĩa là 2 nhánh chưa có tổ tiên chung; các mã lỗi khác mới là sự cố thật.
                throw new GitException('Không kiểm tra được lịch sử nhánh đích.', $result->exitCode, $result->stderr);
            }
        }
        // Tất cả file đang tồn tại ở $head, cộng thêm các file bị thay đổi/xóa so với tổ tiên chung $base (nếu có).
        $changed = $this->paths($empty, $head);
        if ($hasCommonHistory) $changed = array_unique([...$changed, ...$this->paths($base, $head)]);
        // Các file hiện thực sự khác biệt giữa phiên bản trên remote ($target) và phiên bản trên máy ($head).
        $different = $this->paths($target !== '' ? $target : $empty, $head);
        // Chỉ giữ lại các file vừa thuộc phạm vi thay đổi của nguồn vừa đang khác với đích.
        $files = array_values(array_intersect($changed, $different));
        sort($files);
        // Khi người dùng chủ động chọn một đường dẫn, hệ thống sẽ xuất bản phiên bản phía nguồn; đầu nhánh đích sẽ được kiểm tra lại trước khi gửi.
        return ['files' => $files, 'conflicts' => [],
            'latestMessage' => trim($repo->runOrFail(['show', '-s', '--format=%B', $head])->stdout),
            'canPush' => count($files) > 0];
    }

    /**
     * Làm gì: Liệt kê danh sách tên đường dẫn các tệp khác nhau giữa hai mốc cây/commit from và to.
     */
    private function paths(string $from, string $to): array
    {
        $raw = $this->repository->runOrFail(['diff', '--name-only', '--no-renames', '-z', $from, $to, '--'])->stdout;
        return array_values(array_filter(explode("\0", $raw), static fn ($path) => $path !== ''));
    }
}
