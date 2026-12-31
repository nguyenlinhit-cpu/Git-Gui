<?php

declare(strict_types=1);
namespace App\Git\Push;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Tính toán danh sách các file có thể tích chọn trong chế độ "Push chọn lọc từng file"
 *   (`PushSelectedFiles`), kèm theo lời nhắn của commit gần nhất làm gợi ý mặc định.
 *   Mục tiêu là tìm đúng các file hiện có sự khác biệt giữa nhánh cục bộ (`$head`) và
 *   nhánh đích trên remote (`$target`), bao gồm cả file mới tạo, file sửa đổi và file bị xóa
 *   (trong trường hợp hai nhánh có chung tổ tiên lịch sử).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ `ReadPushPreview::run()` khi tham số `$selection = true`.
 *   - Kết quả của file này sau đó được giao diện hiển thị dưới dạng danh sách checkbox
 *     và được `PushSelectedFiles::run()` dùng lại để xác thực danh sách file hợp lệ.
 *   - Gọi tới `GitRepository::run()` và `GitRepository::runOrFail()` để chạy các lệnh:
 *     `git mktree`, `git merge-base`, `git diff --name-only --no-renames -z`, và `git show`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Lấy mã cây rỗng chuẩn bằng `git mktree` (stdin rỗng).
 *   2. Nếu nhánh đích `$target` đã tồn tại, tìm điểm tổ tiên chung (`git merge-base`) giữa `$head` và `$target`.
 *   3. Tính tập file phía cục bộ có tồn tại/thay đổi (`$changed`) và tập file thực sự khác nhau
 *      giữa `$target` và `$head` (`$different`), rồi lấy giao của hai tập đó làm `$files`.
 *   4. Sắp xếp danh sách file theo bảng chữ cái, đọc lời nhắn commit gần nhất của `$head` và trả về kết quả.
 * =============================================================================
 */
final class ReadSelectedFilesPreview
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ xem trước danh sách file có thể chọn để push gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang mở.
     *   - Đầu ra: Đối tượng `ReadSelectedFilesPreview` sẵn sàng gọi `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để dùng trong các lệnh tính toán diff cây file.
     */
    public function __construct(private readonly GitRepository $repository) {}

    /**
     * Chức năng:
     *   Xác định danh sách các file có thể chọn để đẩy từ commit cục bộ `$head` lên commit đích `$target`,
     *   kèm lời nhắn gợi ý từ `$head` và cờ `canPush`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $head   (string): Mã hash của commit cục bộ hiện tại.
     *       + $target (string): Mã hash của commit trên nhánh đích remote (rỗng `''` nếu nhánh đích chưa tồn tại).
     *   - Đầu ra: (array) Gồm `'files'` (danh sách file đã sắp xếp), `'conflicts'` (mảng rỗng),
     *     `'latestMessage'` (lời nhắn của commit `$head`), và `'canPush'` (`true` nếu có ít nhất 1 file).
     *   - Ngoại lệ: Ném `GitException` nếu lệnh `merge-base` trả về mã lỗi nghiêm trọng (khác 0 và 1) hoặc các lệnh Git khác thất bại.
     *
     * Gọi đến đâu:
     *   - Gọi `$repo->runOrFail(['mktree'])` để lấy mã đối tượng cây rỗng.
     *   - Gọi `$repo->run(['merge-base', $head, $target])` để tìm commit tổ tiên chung.
     *   - Gọi `$this->paths(...)` để so sánh danh sách đường dẫn giữa hai mốc cây.
     *   - Gọi `$repo->runOrFail(['show', '-s', '--format=%B', $head])` để đọc lời nhắn của commit mới nhất.
     *
     * Cách hoạt động:
     *   - Bước 1: Tạo mã cây rỗng `$empty` qua `git mktree`.
     *   - Bước 2: Nếu `$target !== ''`, thử tìm tổ tiên chung `$base` qua `git merge-base`:
     *     exitCode 0 = có chung lịch sử; exitCode 1 = hai nhánh không chung lịch sử (vẫn hợp lệ); mã khác = lỗi thật.
     *   - Bước 3: Lấy tập `$changed` (mọi file có mặt ở `$head`, cộng thêm các file đã bị xóa/sửa từ `$base` tới `$head` nếu có chung lịch sử).
     *   - Bước 4: Lấy tập `$different` (mọi file khác nội dung/trạng thái giữa `$target` và `$head`).
     *   - Bước 5: Giao hai tập (`array_intersect`) và sắp xếp theo chữ cái để chỉ hiển thị đúng các file phía người dùng có tác động và đang khác remote; đọc `latestMessage` rồi trả về.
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
     * Chức năng:
     *   Liệt kê danh sách tên đường dẫn các file khác nhau giữa hai mốc cây/commit `$from` và `$to`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $from (string): Mã hash cây hoặc commit gốc.
     *       + $to   (string): Mã hash cây hoặc commit cần so sánh.
     *   - Đầu ra: (list<string>) Danh sách các đường dẫn tương đối có thay đổi (đã loại chuỗi rỗng).
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->runOrFail(['diff', '--name-only', '--no-renames', '-z', $from, $to, '--'])`.
     *
     * Cách hoạt động:
     *   - Bước 1: Chạy `git diff --name-only --no-renames -z` (dùng `-z` tách bằng ký tự NUL để xử lý an toàn cả tên file tiếng Việt hoặc có khoảng trắng).
     *   - Bước 2: Tách theo `"\0"`, lọc bỏ phần tử rỗng cuối chuỗi và đánh lại chỉ số mảng từ 0.
     */
    private function paths(string $from, string $to): array
    {
        $raw = $this->repository->runOrFail(['diff', '--name-only', '--no-renames', '-z', $from, $to, '--'])->stdout;
        return array_values(array_filter(explode("\0", $raw), static fn ($path) => $path !== ''));
    }
}
