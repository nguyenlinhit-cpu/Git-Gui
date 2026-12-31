<?php

declare(strict_types=1);

namespace App\Git\RepositoryFiles;

use App\Git\GitException;
use App\Git\GitRepository;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Cung cấp chức năng "Trình duyệt tệp" (File Explorer) cho repo đang mở:
 *     1. Liệt kê toàn bộ danh sách file đang có trong repo (gồm file Git đã theo dõi
 *        và file mới tạo chưa bị `.gitignore` bỏ qua).
 *     2. Đọc nội dung văn bản (mã nguồn) của một file cụ thể để hiển thị xem trước
 *        trên giao diện web.
 *   Tích hợp sẵn nhiều lớp bảo vệ an toàn: chỉ đọc file nằm thật trong repo (chặn
 *   symlink trỏ ra ngoài qua `realpath()`), chỉ đọc file văn bản UTF-8 không chứa byte
 *   NUL nhị phân, và giới hạn dung lượng tối đa 512 KiB để không làm treo trình duyệt.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint Explorer đọc danh sách/nội dung file, vd. `/api/files`).
 *   - Gọi tới: `GitRepository::requireRoot()`, `GitRepository::assertPath()`,
 *     `GitRepository::runOrFail()` (chạy `git --literal-pathspecs ls-files -z --cached --others --exclude-standard --deduplicate`).
 *   - Gọi hàm hệ thống PHP `realpath()`, `is_file()`, `file_get_contents()`.
 *   - Ném `GitException` nếu file không tồn tại trong Explorer, là file nhị phân, sai UTF-8 hoặc lớn hơn 512 KiB.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. Xác nhận đang ở thư mục gốc của repo.
 *   2. Nhờ `git ls-files` liệt kê các file hợp lệ (hoặc lọc đúng 1 `$file` nếu người dùng muốn đọc nội dung).
 *   3. Với mỗi đường dẫn trả về, kiểm tra UTF-8 hợp lệ, xác minh `realpath($full) === $full`
 *      (chặn liên kết mềm symlink trỏ ra ngoài repo) và là file thường (`is_file`).
 *   4. Nếu chỉ liệt kê (`$file === null`), trả về `['files' => $files]`.
 *      Nếu đọc nội dung (`$file !== null`), đọc tối đa 524.289 byte (512 KiB + 1 byte để phát hiện quá cỡ),
 *      kiểm tra không có byte NUL và đúng UTF-8, rồi trả về `['code' => $code]`.
 * =============================================================================
 */
final class BrowseRepositoryFiles
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ duyệt và đọc nội dung file trong Explorer gắn với một repo Git cụ thể.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $repository (GitRepository) - Repo Git đang mở.
     *   - Đầu ra: Đối tượng `BrowseRepositoryFiles` sẵn sàng chạy `run()`.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$repository` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$repository` để thực hiện liệt kê và đọc file.
     */
    public function __construct(private readonly GitRepository $repository)
    {
    }

    /**
     * Chức năng:
     *   Liệt kê toàn bộ file hiển thị trong Explorer (khi `$file === null`) HOẶC đọc nội dung
     *   văn bản UTF-8 của một file cụ thể (khi truyền `$file`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $file (string|null) - Đường dẫn tương đối của file cần đọc nội dung; để `null` để lấy danh sách tất cả file.
     *   - Đầu ra: (array)
     *       + Nếu `$file === null`: `['files' => list<string>]` (danh sách đường dẫn file hợp lệ).
     *       + Nếu `$file !== null`: `['code' => string]` (nội dung văn bản của file).
     *   - Ngoại lệ: Ném `GitException` nếu không ở gốc repo, file không có trong Explorer, file nhị phân, sai UTF-8 hoặc lớn hơn 512 KiB.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->repository->requireRoot()`, `GitRepository::assertPath()`.
     *   - Gọi `$this->repository->runOrFail($args)` (chạy `git --literal-pathspecs ls-files -z --cached --others --exclude-standard --deduplicate`).
     *   - Gọi `realpath()`, `is_file()`, `file_get_contents()` của PHP.
     *
     * Cách hoạt động:
     *   - Bước 1: Bắt buộc đứng tại thư mục gốc repo; dựng lệnh `git ls-files` lấy cả file đã theo dõi (`--cached`) và file mới chưa bị ignore (`--others --exclude-standard`), loại trùng (`--deduplicate`), tách bằng ký tự NUL (`-z`).
     *   - Bước 2: Duyệt qua từng đường dẫn Git trả về: bỏ qua đường dẫn rỗng, đường dẫn không khớp `$file` (nếu đang đọc 1 file), hoặc đường dẫn không phải chuỗi UTF-8 hợp lệ (`preg_match('//u', $path)`).
     *   - Bước 3: Ghép đường dẫn tuyệt đối trên ổ đĩa và kiểm tra `realpath($full) === $full && is_file($full)` để chắc chắn đó là file thật nằm bên trong repo (không phải symlink hay thư mục).
     *   - Bước 4: Nếu đang liệt kê (`$file === null`), thêm vào `$files`. Nếu đang đọc nội dung, đọc tối đa `524289` byte (512 KiB + 1 byte): nếu quá 512 KiB, chứa byte NUL (file nhị phân) hoặc lỗi UTF-8 thì ném `GitException`, ngược lại trả `['code' => $code]`.
     *   - Bước 5: Nếu yêu cầu đọc `$file` mà vòng lặp không tìm thấy file khớp, ném `GitException('Tệp không có trong Explorer.')`.
     */
    public function run(?string $file = null): array
    {
        $this->repository->requireRoot();
        // --literal-pathspecs: coi đường dẫn là nguyên văn; --exclude-standard: tôn trọng file .gitignore.
        $args = ['--literal-pathspecs', 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--deduplicate'];
        if ($file !== null) {
            $args[] = '--';
            $args[] = GitRepository::assertPath($file, 'Tệp');
        }
        $files = [];
        foreach (explode("\0", $this->repository->runOrFail($args)->stdout) as $path) {
            // Bỏ qua chuỗi rỗng, đường dẫn khác file yêu cầu, hoặc tên file chứa byte lỗi mã hóa UTF-8.
            if ($path === '' || ($file !== null && $file !== $path) || !preg_match('//u', $path)) {
                continue;
            }
            $full = $this->repository->path . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            // So sánh realpath($full) === $full để chặn các symlink trỏ ra ngoài thư mục repo hoặc đường dẫn ".." giả mạo.
            if (realpath($full) !== $full || !is_file($full)) {
                continue;
            }
            if ($file === null) {
                $files[] = $path;
                continue;
            }
            // Đọc tối đa 512 KiB + 1 byte (524.289 byte): nếu vượt 524.288 byte thì biết ngay file quá lớn mà không phải nạp cả file gigabyte vào RAM.
            $code = @file_get_contents($full, false, null, 0, 524289);
            // Chặn file quá 512 KiB, file nhị phân (chứa byte NUL "\0") hoặc file không đúng mã hóa UTF-8.
            if ($code === false || strlen($code) > 524288 || str_contains($code, "\0") || !preg_match('//u', $code)) {
                throw new GitException('Chỉ đọc được tệp văn bản UTF-8 tối đa 512 KiB.');
            }

            return ['code' => $code];
        }
        if ($file !== null) {
            throw new GitException('Tệp không có trong Explorer.');
        }

        return ['files' => $files];
    }
}
