<?php
/**
 * Làm gì: Đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
 * Dùng đến:
 * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
 * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
 */


declare(strict_types=1);

namespace App\Git\Identity;

use App\Git\GitException;
use App\Git\GitRunner;


final class ConfigureGitIdentity
{
    /**
     * Làm gì: Chuẩn bị các phần hỗ trợ để đọc và lưu tên, email dùng để ghi người tạo bản lưu Git.
     */
    public function __construct(private readonly GitRunner $runner)
    {
    }

    /**
     * Làm gì: Đọc tên và email Git đang áp dụng cho kho được chọn.
     * Cách làm:
     * 1. Đọc tên và email từ cấu hình Git.
     * 2. Gom thông tin cùng dấu hiệu đã có đủ danh tính hay chưa.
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
     * Làm gì: Lưu tên và email mặc định của người tạo bản lưu Git.
     * Cách làm:
     * 1. Bỏ khoảng trắng thừa và kiểm tra tên, email có hợp lệ không.
     * 2. Ghi cả hai thông tin vào cấu hình Git của người.
     * 3. Đọc lại để xác nhận thông tin đã lưu.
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
     * Làm gì: Chặn tạo bản lưu nếu chưa có đủ tên và email.
     * Cách làm:
     * 1. Đọc danh tính Git áp dụng cho kho hiện tại.
     * 2. Nếu thiếu tên hoặc email thì báo rõ phần cần bổ sung.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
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
     * Làm gì: Kiểm tra tính hợp lệ của tên người dùng Git: không rỗng và không chứa ký tự nguy hiểm làm hỏng cấu trúc header của bản lưu (như <, >, xuống dòng hoặc ký tự điều khiển).
     */
    private static function assertName(string $name): void
    {
        if ($name === '' || preg_match('/[<>\x00-\x1F\x7F]/u', $name) === 1) {
            throw new GitException('Tên không được để trống và không được chứa ký tự <, > hoặc xuống dòng.');
        }
    }

    /**
     * Làm gì: Kiểm tra định dạng email ở mức cơ bản: có đúng một ký tự @ ngăn cách phần trước và phần sau, không chứa khoảng trắng hay dấu <, >.
     */
    private static function assertEmail(string $email): void
    {
        if (preg_match('/^[^\s<>@]+@[^\s<>@]+$/u', $email) !== 1) {
            throw new GitException('Email không hợp lệ (ví dụ: ten@example.com).');
        }
    }

    /**
     * Làm gì: Đọc một khóa cấu hình Git (như 'user.name' hoặc 'user.email').
     * Cách làm:
     * 1. Chọn thông tin đưa vào có --global (khi thư mục làm việc === không có giá trị) hoặc không có (đọc theo thứ tự ưu tiên của kho).
     * 2. Chạy lệnh: nếu mã kết thúc === 1 (quy ước của Git nghĩa là chưa đặt khóa này) thì đưa ra kết quả không có giá trị.
     * 3. Nếu gặp mã lỗi khác thì ném phần hỗ trợ tương ứng; ngược lại cắt khoảng trắng và đưa ra kết quả giá trị (hoặc không có giá trị nếu rỗng).
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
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
     * Làm gì: Ghi một cặp khóa-giá trị vào cấu hình Git toàn máy (--global).
     * Cách làm:
     * 1. Thực thi lệnh git config --global <key> <value>.
     * 2. Nếu lệnh không thành công thì ném phần hỗ trợ tương ứng kèm mã thoát và chi tiết lỗi.
     * Dùng đến:
     * - backend/src/Git/GitException.php: giữ thông báo lỗi của Git để phần nhận yêu cầu có thể báo lại rõ ràng.
     * - backend/src/Git/GitRunner.php: chạy Git, thu kết quả và dừng tác vụ nếu chờ quá lâu.
     */
    private function write(string $key, string $value): void
    {
        $result = $this->runner->run(['config', '--global', $key, $value]);
        if (!$result->isSuccess()) {
            throw new GitException("Không ghi được cấu hình {$key}.", $result->exitCode, $result->stderr);
        }
    }
}
