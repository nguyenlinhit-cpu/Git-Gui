<?php

declare(strict_types=1);

namespace App\Git\Identity;

use App\Git\GitException;
use App\Git\GitRunner;

/*
 * "DANH TÍNH" CỦA NGƯỜI DÙNG GIT: tên (user.name) và email (user.email).
 *
 * Git ghi tên + email vào mỗi commit để biết ai đã tạo nó, nên BẮT BUỘC phải khai báo trước khi commit.
 * Có 2 nơi lưu:
 *   - global (toàn máy): áp dụng cho mọi repo của người dùng này.
 *   - local  (riêng một repo): nếu có thì được ưu tiên hơn global trong repo đó.
 *
 * Nhận GitRunner (thay vì GitRepository) vì đọc/ghi cấu hình toàn máy không cần nằm trong repo nào.
 */
final class ConfigureGitIdentity
{
    // Nhận "người chạy lệnh git".
    public function __construct(private readonly GitRunner $runner)
    {
    }

    /**
     * Đọc tên và email hiện tại.
     *   - Có $cwd (thư mục repo): lấy giá trị git THỰC SỰ sẽ dùng khi commit ở đó (local ưu tiên hơn global).
     *   - Không có $cwd: chỉ đọc cấu hình toàn máy (global).
     * "configured" = true khi có đủ cả tên lẫn email.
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
     * Lưu tên và email cho toàn máy (global).
     * Giống gõ `git config --global user.name "..."` và `git config --global user.email "..."`.
     * Các bước: bỏ khoảng trắng thừa ở 2 đầu -> kiểm tra hợp lệ -> ghi -> đọc lại để trả về.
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
     * Bắt buộc phải có đủ tên + email trong thư mục repo này. Thiếu thì báo lỗi, nói rõ thiếu cái nào.
     * CreateCommit gọi hàm này trước khi commit.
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

    // Kiểm tra tên: không được rỗng, không chứa dấu < > (git dùng chúng để bao email)
    // và không chứa ký tự điều khiển như xuống dòng (sẽ làm hỏng thông tin commit).
    private static function assertName(string $name): void
    {
        if ($name === '' || preg_match('/[<>\x00-\x1F\x7F]/u', $name) === 1) {
            throw new GitException('Tên không được để trống và không được chứa ký tự <, > hoặc xuống dòng.');
        }
    }

    // Kiểm tra email ở mức cơ bản: có dạng "phần-trước@phần-sau", có đúng một '@',
    // không có khoảng trắng hay dấu < >.
    private static function assertEmail(string $email): void
    {
        if (preg_match('/^[^\s<>@]+@[^\s<>@]+$/u', $email) !== 1) {
            throw new GitException('Email không hợp lệ (ví dụ: ten@example.com).');
        }
    }

    // Đọc một cài đặt git (vd. 'user.name'). Không có thư mục -> đọc global; có -> đọc như git thấy trong repo đó.
    // Trả về null nếu chưa đặt hoặc để trống.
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

    // Ghi một cài đặt git vào cấu hình toàn máy (global). Lỗi thì báo lỗi.
    private function write(string $key, string $value): void
    {
        $result = $this->runner->run(['config', '--global', $key, $value]);
        if (!$result->isSuccess()) {
            throw new GitException("Không ghi được cấu hình {$key}.", $result->exitCode, $result->stderr);
        }
    }
}
