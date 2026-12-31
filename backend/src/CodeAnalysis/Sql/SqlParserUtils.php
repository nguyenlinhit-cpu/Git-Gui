<?php
/**
 * Làm gì: Đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\Sql;

use App\CodeAnalysis\Paths\PathUtils;

// Shared SQL identifier, comment-stripping, dialect-detection, and parenthesis utilities.
final class SqlParserUtils
{
    public const SQL_IDENT_PART = '(?:`[^`]+`|"[^"]+"|[A-Za-z_][A-Za-z0-9_]*)';
    public const SQL_FULL_IDENT = self::SQL_IDENT_PART . '(?:\.' . self::SQL_IDENT_PART . ')?';

    /**
     * Làm gì: Làm sạch tên bảng hoặc tên cột SQL: bỏ tiền tố schema/database phía trước dấu chấm (ví dụ public.users -> users) và bỏ dấu bọc tên (, ", [, ]).
     * Cách làm:
     * 1. Nếu raw không có giá trị hoặc toàn khoảng trắng -> đưa ra kết quả ''.
     * 2. Tách theo dấu. và lấy phần cuối cùng (tên bảng/cột thật, bỏ qua tên schema).
     * 3. Bóc cặp dấu bọc ở đầu/cuối chuỗi (backtick của MySQL, nháy kép của PostgreSQL, ngoặc vuông của SQL Server) rồi đưa ra kết quả.
     */
    public static function cleanSqlIdent(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            return '';
        }
        $parts = explode('.', trim($raw));
        $last = end($parts);
        return trim((string) preg_replace('/^[`"\[]|[`"\]]$/', '', $last));
    }

    /**
     * Làm gì: Xóa bỏ chú thích trong mã SQL (cả chú thích khối nhiều dòng lẫn chú thích một dòng --...) nhưng giữ nguyên số dòng gốc để tính đúng số dòng câu lệnh.
     * Cách làm:
     * 1. Thay mọi comment khối nhiều dòng bằng khoảng trắng giữ nguyên ký tự xuống dòng \n.
     * 2. Thay mọi comment một dòng --... đến cuối dòng bằng chuỗi dấu cách có độ dài tương đương.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
     */
    public static function stripSqlComments(string $sql): string
    {
        $noBlock = (string) preg_replace_callback(
            '/\/\*.*?\*\//s',
            static fn (array $m): string => PathUtils::blankPreservingNewlines($m[0]),
            $sql,
        );
        return (string) preg_replace_callback(
            '/--[^\n]*/',
            static fn (array $m): string => str_repeat(' ', strlen($m[0])),
            $noBlock,
        );
    }

    /**
     * Làm gì: Nhận diện tệp SQL thuộc phương ngữ PostgreSQL hay MySQL dựa trên các từ khóa đặc trưng của từng hệ quản trị cơ sở dữ liệu.
     * Cách làm:
     * 1. Kiểm tra các dấu hiệu đặc trưng của PostgreSQL (GENERATED... AS IDENTITY, SERIAL, BIGSERIAL, TIMESTAMPTZ, lệnh \connect/\set, toán tử ép kiểu::type).
     * 2. Kiểm tra các dấu hiệu đặc trưng của MySQL (AUTO_INCREMENT, ENGINE=InnoDB/MyISAM, UNSIGNED, tên định danh bọc trong dấu backtick ).
     * 3. Nếu không rõ loại nào -> đưa ra kết quả 'SQL'.
     */
    public static function detectSqlDialect(string $sql): string
    {
        if (preg_match('/GENERATED\s+(?:BY\s+DEFAULT|ALWAYS)\s+AS\s+IDENTITY|\bSERIAL\b|\bBIGSERIAL\b|\bTIMESTAMPTZ\b|\\\\connect\b|\\\\set\b|::[a-z]+/i', $sql) === 1) {
            return 'PostgreSQL';
        }
        if (preg_match('/AUTO_INCREMENT|ENGINE\s*=\s*InnoDB|ENGINE\s*=\s*MyISAM|UNSIGNED\b|`[A-Za-z_]/i', $sql) === 1) {
            return 'MySQL';
        }
        return 'SQL';
    }

    /**
     * Làm gì: Lấy nội dung trong một cặp ngoặc của câu lệnh dữ liệu.
     * Cách làm:
     * 1. Đếm các cấp mở và đóng ngoặc từ vị trí được chọn.
     * 2. Bỏ qua ngoặc nằm trong chuỗi chữ rồi dừng tại dấu đóng tương ứng.
     *
     * @return ?array{body: string, endIdx: int}
     */
    public static function extractBalancedParens(string $text, int $openParenIdx): ?array
    {
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $len = strlen($text);

        for ($i = $openParenIdx; $i < $len; $i++) {
            $ch = $text[$i];
            // Theo dõi ranh giới chuỗi nháy đơn/nháy kép để không đếm nhầm dấu ngoặc nằm bên trong chuỗi DEFAULT '...'
            if ($ch === "'" && !$inDouble) {
                $inSingle = !$inSingle;
                continue;
            }
            if ($ch === '"' && !$inSingle) {
                $inDouble = !$inDouble;
                continue;
            }
            if ($inSingle || $inDouble) {
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return ['body' => substr($text, $openParenIdx + 1, $i - $openParenIdx - 1), 'endIdx' => $i];
                }
            }
        }
        return null;
    }

    /**
     * Làm gì: Chia câu lệnh tại dấu phẩy ở ngoài các cặp ngoặc.
     * Cách làm:
     * 1. Đi từng ký tự và ghi nhận đang nằm trong ngoặc hoặc chuỗi chữ.
     * 2. Chỉ tách tại dấu phẩy bên ngoài để giữ nguyên nội dung của từng phần.
     *
     * @return list<array{text: string, offset: int}>
     */
    public static function splitTopLevelCommas(string $body): array
    {
        $parts = [];
        $depth = 0;
        $start = 0;
        $inSingle = false;
        $len = strlen($body);

        for ($i = 0; $i < $len; $i++) {
            $ch = $body[$i];
            if ($ch === "'") {
                $inSingle = !$inSingle;
                continue;
            }
            if ($inSingle) {
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($ch === ',' && $depth === 0) {
                // Chỉ ngắt mục khi dấu phẩy nằm ngoài mọi cặp ngoặc và ngoài chuỗi ký tự
                $parts[] = ['text' => substr($body, $start, $i - $start), 'offset' => $start];
                $start = $i + 1;
            }
        }
        if ($start < $len) {
            $parts[] = ['text' => substr($body, $start), 'offset' => $start];
        }
        return $parts;
    }

    /**
     * Làm gì: Kiểm tra một tên cột đã có trong danh sách hay chưa.
     * Cách làm:
     * 1. Đổi tên cần tìm về chữ thường.
     * 2. So với từng tên cột, không phân biệt chữ hoa chữ thường, rồi báo có hoặc không.
     *
     * @param list<array<string, mixed>> $columns
     */
    public static function hasColumn(array $columns, string $colName): bool
    {
        $target = strtolower($colName);
        foreach ($columns as $c) {
            if (strtolower((string) $c['name']) === $target) {
                return true;
            }
        }
        return false;
    }
}
