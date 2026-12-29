<?php

declare(strict_types=1);

namespace App\Git\Identity;

use App\Git\GitException;
use App\Git\GitRunner;

/*
 * =============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Quản lý "danh tính Git" của người dùng, bao gồm Tên (`user.name`) và Email
 *   (`user.email`). Git bắt buộc phải có hai thông tin này để đóng dấu "ai là tác giả"
 *   lên mỗi commit. File hỗ trợ đọc danh tính hiện tại (cấp toàn máy `--global` hoặc
 *   hiệu lực trong một repo cụ thể), lưu danh tính toàn máy, và kiểm tra bắt buộc
 *   trước khi tạo commit hoặc push chọn lọc file.
 *   Class nhận `GitRunner` thay vì `GitRepository` vì cấu hình `--global` có thể
 *   đọc/ghi ngay cả khi chưa mở repo nào.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ tầng Router/API (endpoint `/api/identity` để xem/lưu tên và email).
 *   - Được gọi từ `CreateCommit::run()` và `PushSelectedFiles::run()` (thông qua
 *     `assertConfigured()`) trước khi tạo commit mới.
 *   - Gọi tới `GitRunner::run()` để thực thi các lệnh `git config --get` và `git config --global`.
 *   - Ném `GitException` khi tên/email sai định dạng, thiếu cấu hình, hoặc không ghi được.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   1. `get(?$cwd)`: Đọc `user.name` và `user.email` (trong repo nếu có `$cwd`,
 *      hoặc cấp toàn máy nếu `$cwd = null`) và báo cờ `configured`.
 *   2. `setGlobal($name, $email)`: Kiểm tra tên không chứa `< >` hay ký tự điều khiển,
 *      email đúng dạng `a@b`, sau đó ghi vào cấu hình toàn máy `--global`.
 *   3. `assertConfigured($cwd)`: Xác minh đủ cả 2 trường, nếu thiếu thì ném thông báo
 *      chỉ rõ đang thiếu `user.name` hay `user.email`.
 * =============================================================================
 */
final class ConfigureGitIdentity
{
    /**
     * Chức năng:
     *   Khởi tạo dịch vụ quản lý danh tính Git với công cụ chạy lệnh `GitRunner`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $runner (GitRunner) - Bộ chạy lệnh Git.
     *   - Đầu ra: Đối tượng `ConfigureGitIdentity` sẵn sàng đọc/ghi cấu hình.
     *
     * Gọi đến đâu:
     *   - Không gọi hàm ngoài nào; chỉ lưu `$runner` vào thuộc tính chỉ đọc.
     *
     * Cách hoạt động:
     *   - Bước 1: Ghi nhớ `$runner` để dùng cho mọi lệnh `git config`.
     */
    public function __construct(private readonly GitRunner $runner)
    {
    }

    /**
     * Chức năng:
     *   Đọc tên (`user.name`) và email (`user.email`) Git hiện đang áp dụng.
     *   Nếu có truyền thư mục repo `$cwd`, kết quả phản ánh đúng giá trị Git sẽ dùng tại repo đó
     *   (cấu hình local của repo ưu tiên hơn cấu hình global); nếu `$cwd = null`, chỉ đọc global.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $cwd (string|null) - Đường dẫn thư mục repo (hoặc null để đọc cấu hình toàn máy).
     *   - Đầu ra: (array) Gồm `name` (?string), `email` (?string), và `configured` (bool: `true` khi đủ cả hai).
     *   - Ngoại lệ: Ném `GitException` nếu lệnh `git config` gặp lỗi hệ thống.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->read('user.name', $cwd)` và `$this->read('user.email', $cwd)`.
     *
     * Cách hoạt động:
     *   - Bước 1: Đọc lần lượt `user.name` và `user.email`.
     *   - Bước 2: Đánh dấu `configured = true` khi cả 2 giá trị đều khác `null`, rồi trả về mảng kết quả.
     *
     * @return array{name: ?string, email: ?string, configured: bool}
     */
    public function get(?string $cwd = null): array
    {
        $name = $this->read('user.name', $cwd);
        $email = $this->read('user.email', $cwd);

        return ['name' => $name, 'email' => $email, 'configured' => $name !== null && $email !== null];
    }

    /**
     * Chức năng:
     *   Lưu tên và email Git vào cấu hình toàn máy (`--global`) để áp dụng mặc định cho mọi repo.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $name  (string): Tên hiển thị của tác giả commit.
     *       + $email (string): Địa chỉ email của tác giả commit.
     *   - Đầu ra: (array) Thông tin danh tính vừa được đọc lại từ Git (`name`, `email`, `configured`).
     *   - Ngoại lệ: Ném `GitException` nếu tên/email không hợp lệ hoặc không ghi được file cấu hình Git.
     *
     * Gọi đến đâu:
     *   - Gọi `self::assertName()`, `self::assertEmail()`, `$this->write()` và `$this->get()`.
     *
     * Cách hoạt động:
     *   - Bước 1: Cắt bỏ khoảng trắng thừa ở hai đầu `$name` và `$email`.
     *   - Bước 2: Kiểm tra định dạng tên và email hợp lệ qua `assertName()` và `assertEmail()`.
     *   - Bước 3: Ghi lần lượt `user.name` và `user.email` bằng `git config --global`.
     *   - Bước 4: Đọc lại bằng `$this->get()` để xác nhận và trả về cho giao diện.
     *
     * @return array{name: ?string, email: ?string, configured: bool}
     * @throws GitException khi tên/email không hợp lệ hoặc không ghi được
     */
    public function setGlobal(string $name, string $email): array
    {
        $name = trim($name);
        $email = trim($email);
        self::assertName($name);
        self::assertEmail($email);

        $this->write('user.name', $name);
        $this->write('user.email', $email);

        return $this->get();
    }

    /**
     * Chức năng:
     *   Kiểm tra bắt buộc một thư mục repo phải có đầy đủ `user.name` và `user.email` trước khi
     *   tạo commit. Nếu thiếu, ném thông báo lỗi nói rõ đang thiếu mục nào.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $cwd (string) - Đường dẫn thư mục repo sắp commit.
     *   - Đầu ra: Không trả về giá trị (void) nếu đã đủ; ném `GitException` nếu thiếu.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->get($cwd)` để đọc danh tính có hiệu lực trong repo.
     *   - Ném `GitException` khi thiếu tên hoặc email.
     *
     * Cách hoạt động:
     *   - Bước 1: Lấy thông tin danh tính hiện tại tại `$cwd`; nếu `configured === true` thì thoát ngay.
     *   - Bước 2: Gom danh sách trường còn thiếu (`user.name`, `user.email`) và ném `GitException` nhắc người dùng nhập.
     *
     * @throws GitException khi thư mục chưa có user.name/user.email
     */
    public function assertConfigured(string $cwd): void
    {
        $identity = $this->get($cwd);
        if ($identity['configured']) {
            return;
        }

        $missing = [];
        if ($identity['name'] === null) {
            $missing[] = 'user.name';
        }
        if ($identity['email'] === null) {
            $missing[] = 'user.email';
        }

        throw new GitException(
            'Chưa cấu hình ' . implode(' và ', $missing) . '. Hãy nhập tên và email git trước khi commit.',
        );
    }

    /**
     * Chức năng:
     *   Kiểm tra tính hợp lệ của tên người dùng Git: không rỗng và không chứa ký tự nguy hiểm
     *   làm hỏng cấu trúc header của commit (như `<`, `>`, xuống dòng hoặc ký tự điều khiển).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $name (string) - Tên đã cắt khoảng trắng hai đầu.
     *   - Đầu ra: Không trả về giá trị (void); ném `GitException` nếu vi phạm.
     *
     * Gọi đến đâu:
     *   - Dùng `preg_match()` với mẫu `/[<>\x00-\x1F\x7F]/u` và ném `GitException`.
     *
     * Cách hoạt động:
     *   - Bước 1: Nếu chuỗi rỗng hoặc có chứa dấu `<`, `>`, ký tự điều khiển ASCII (`\x00-\x1F`, `\x7F`) thì báo lỗi.
     */
    private static function assertName(string $name): void
    {
        if ($name === '' || preg_match('/[<>\x00-\x1F\x7F]/u', $name) === 1) {
            throw new GitException('Tên không được để trống và không được chứa ký tự <, > hoặc xuống dòng.');
        }
    }

    /**
     * Chức năng:
     *   Kiểm tra định dạng email ở mức cơ bản: có đúng một ký tự `@` ngăn cách phần trước và phần sau,
     *   không chứa khoảng trắng hay dấu `<`, `>`.
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào: $email (string) - Chuỗi email đã cắt khoảng trắng hai đầu.
     *   - Đầu ra: Không trả về giá trị (void); ném `GitException` nếu sai định dạng.
     *
     * Gọi đến đâu:
     *   - Dùng `preg_match()` với mẫu `/^[^\s<>@]+@[^\s<>@]+$/u` và ném `GitException`.
     *
     * Cách hoạt động:
     *   - Bước 1: Khớp email với biểu thức chính quy yêu cầu không rỗng ở cả 2 vế quanh dấu `@`; không khớp thì báo lỗi.
     */
    private static function assertEmail(string $email): void
    {
        if (preg_match('/^[^\s<>@]+@[^\s<>@]+$/u', $email) !== 1) {
            throw new GitException('Email không hợp lệ (ví dụ: ten@example.com).');
        }
    }

    /**
     * Chức năng:
     *   Đọc một khóa cấu hình Git (như `'user.name'` hoặc `'user.email'`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $key (string): Tên khóa cấu hình Git cần đọc.
     *       + $cwd (string|null): Thư mục repo (nếu null thì chỉ đọc trong `--global`).
     *   - Đầu ra: (string|null) Giá trị đã cấu hình, hoặc `null` nếu chưa thiết lập / rỗng.
     *   - Ngoại lệ: Ném `GitException` nếu Git trả về mã lỗi khác 0 và khác 1.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->runner->run($args, $cwd)` (chạy `git config [--global] --get <key>`).
     *
     * Cách hoạt động:
     *   - Bước 1: Chọn tham số có `--global` (khi `$cwd === null`) hoặc không có (đọc theo thứ tự ưu tiên của repo).
     *   - Bước 2: Chạy lệnh: nếu `exitCode === 1` (quy ước của Git nghĩa là chưa đặt khóa này) thì trả về `null`.
     *   - Bước 3: Nếu gặp mã lỗi khác thì ném `GitException`; ngược lại cắt khoảng trắng và trả về giá trị (hoặc `null` nếu rỗng).
     */
    private function read(string $key, ?string $cwd): ?string
    {
        $args = $cwd === null ? ['config', '--global', '--get', $key] : ['config', '--get', $key];
        $result = $this->runner->run($args, $cwd);
        // Exit code 1 = chưa đặt khóa này; các mã khác là lỗi thật.
        if ($result->exitCode === 1) {
            return null;
        }
        if (!$result->isSuccess()) {
            throw new GitException("Không đọc được cấu hình {$key}.", $result->exitCode, $result->stderr);
        }

        $value = trim($result->stdout);

        return $value === '' ? null : $value;
    }

    /**
     * Chức năng:
     *   Ghi một cặp khóa-giá trị vào cấu hình Git toàn máy (`--global`).
     *
     * Đầu vào / Đầu ra:
     *   - Đầu vào:
     *       + $key   (string): Tên khóa cấu hình (vd. `'user.name'`).
     *       + $value (string): Giá trị cần lưu.
     *   - Đầu ra: Không trả về giá trị (void); ném `GitException` nếu ghi thất bại.
     *
     * Gọi đến đâu:
     *   - Gọi `$this->runner->run(['config', '--global', $key, $value])`.
     *
     * Cách hoạt động:
     *   - Bước 1: Thực thi lệnh `git config --global <key> <value>`.
     *   - Bước 2: Nếu lệnh không thành công thì ném `GitException` kèm mã thoát và stderr.
     */
    private function write(string $key, string $value): void
    {
        $result = $this->runner->run(['config', '--global', $key, $value]);
        if (!$result->isSuccess()) {
            throw new GitException("Không ghi được cấu hình {$key}.", $result->exitCode, $result->stderr);
        }
    }
}
