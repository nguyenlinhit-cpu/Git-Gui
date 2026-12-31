<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "bộ dụng cụ xử lý cú pháp SQL dùng chung" cho các dịch vụ phân
 * tích cơ sở dữ liệu (MySQL và PostgreSQL). Nó cung cấp các mẫu regex định danh
 * tên bảng/cột và 6 hàm tiện ích nhỏ để:
 *   - Làm sạch tên bảng/cột (gỡ bỏ tên schema như `public.` và dấu bọc `` ` ``, `"`, `[]`).
 *   - Xóa comment SQL (cả comment nhiều dòng lẫn `-- ...`) mà vẫn bảo toàn số dòng.
 *   - Nhận diện phương ngữ SQL (`PostgreSQL`, `MySQL`, hoặc `SQL` chung).
 *   - Cắt đúng nội dung bên trong cặp ngoặc `(...)` của lệnh `CREATE TABLE` ngay
 *     cả khi có nhiều ngoặc lồng nhau hoặc dấu ngoặc nằm trong chuỗi ký tự.
 *   - Tách từng khai báo cột theo dấu phẩy ở cấp ngoài cùng (không cắt nhầm dấu
 *     phẩy bên trong `NUMERIC(10, 2)` hay chuỗi giá trị mặc định).
 *   - Kiểm tra xem danh sách cột của bảng đã chứa một cột nào đó chưa.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `ParseSqlSchemaService`, `LinkSqlQueriesService`, `GraphBuilder`.
 * - Gọi tới: `PathUtils::blankPreservingNewlines()` và các hàm chuỗi/regex chuẩn của PHP.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Chứa 2 hằng số mẫu regex (`SQL_IDENT_PART`, `SQL_FULL_IDENT`) và 6 hàm
 * `public static` thuần túy (stateless) hỗ trợ đọc và chuẩn hóa câu lệnh SQL.
 * ============================================================================
 */

namespace App\CodeAnalysis\Sql;

use App\CodeAnalysis\Paths\PathUtils;

// Shared SQL identifier, comment-stripping, dialect-detection, and parenthesis utilities.
final class SqlParserUtils
{
    public const SQL_IDENT_PART = '(?:`[^`]+`|"[^"]+"|[A-Za-z_][A-Za-z0-9_]*)';
    public const SQL_FULL_IDENT = self::SQL_IDENT_PART . '(?:\.' . self::SQL_IDENT_PART . ')?';

    /**
     * Chức năng: Làm sạch tên bảng hoặc tên cột SQL: bỏ tiền tố schema/database phía trước dấu chấm (ví dụ `public.users` -> `users`) và bỏ dấu bọc tên (`` ` ``, `"`, `[`, `]`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $raw (chuỗi tên định danh SQL thô, có thể null).
     * - Đầu ra: Tên bảng/cột sạch gọn (hoặc chuỗi rỗng `''` nếu đầu vào rỗng).
     * Gọi đến đâu: Hàm PHP `explode()`, `end()`, `preg_replace()`, `trim()`.
     * Cách hoạt động:
     * - Bước 1: Nếu `$raw` null hoặc toàn khoảng trắng -> trả về `''`.
     * - Bước 2: Tách theo dấu `.` và lấy phần cuối cùng (tên bảng/cột thật, bỏ qua tên schema).
     * - Bước 3: Bóc cặp dấu bọc ở đầu/cuối chuỗi (backtick của MySQL, nháy kép của PostgreSQL, ngoặc vuông của SQL Server) rồi trả về.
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
     * Chức năng: Xóa bỏ chú thích trong mã SQL (cả chú thích khối nhiều dòng lẫn chú thích một dòng `-- ...`) nhưng giữ nguyên số dòng gốc để tính đúng số dòng câu lệnh.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $sql (nội dung mã SQL gốc).
     * - Đầu ra: Chuỗi SQL đã thay toàn bộ comment bằng khoảng trắng (giữ nguyên `\n`).
     * Gọi đến đâu: PathUtils::blankPreservingNewlines(), hàm PHP `preg_replace_callback()`, `str_repeat()`.
     * Cách hoạt động:
     * - Bước 1: Thay mọi comment khối nhiều dòng bằng khoảng trắng giữ nguyên ký tự xuống dòng `\n`.
     * - Bước 2: Thay mọi comment một dòng `-- ...` đến cuối dòng bằng chuỗi dấu cách có độ dài tương đương.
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
     * Chức năng: Nhận diện file SQL thuộc phương ngữ PostgreSQL hay MySQL dựa trên các từ khóa đặc trưng của từng hệ quản trị cơ sở dữ liệu.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $sql (nội dung mã SQL đã bỏ comment).
     * - Đầu ra: `'PostgreSQL'`, `'MySQL'`, hoặc mặc định `'SQL'`.
     * Gọi đến đâu: Hàm PHP `preg_match()`.
     * Cách hoạt động:
     * - Bước 1: Kiểm tra các dấu hiệu đặc trưng của PostgreSQL (`GENERATED ... AS IDENTITY`, `SERIAL`, `BIGSERIAL`, `TIMESTAMPTZ`, lệnh `\connect`/`\set`, toán tử ép kiểu `::type`).
     * - Bước 2: Kiểm tra các dấu hiệu đặc trưng của MySQL (`AUTO_INCREMENT`, `ENGINE=InnoDB`/`MyISAM`, `UNSIGNED`, tên định danh bọc trong dấu backtick `` ` ``).
     * - Bước 3: Nếu không rõ loại nào -> trả về `'SQL'`.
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
     * Chức năng: Bắt đầu từ vị trí dấu mở ngoặc `(` của lệnh `CREATE TABLE`, tìm đúng dấu đóng ngoặc `)` tương ứng và trả về phần thân bên trong (tự bỏ qua ngoặc nằm trong chuỗi nháy đơn/nháy kép và xử lý đúng ngoặc lồng nhau).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (nội dung SQL), $openParenIdx (vị trí byte của dấu `(` mở đầu).
     * - Đầu ra: Mảng `['body' => chuỗi bên trong ngoặc, 'endIdx' => vị trí dấu ')']`, hoặc `null` nếu thiếu dấu ngoặc đóng.
     * Gọi đến đâu: Hàm PHP `strlen()`, `substr()`.
     * Cách hoạt động:
     * - Bước 1: Duyệt từng ký tự từ `$openParenIdx`, bật/tắt trạng thái `$inSingle` / `$inDouble` khi đi vào hoặc thoát khỏi chuỗi nháy đơn/nháy kép.
     * - Bước 2: Khi đang nằm ngoài chuỗi ký tự, gặp `(` tăng `$depth`, gặp `)` giảm `$depth`.
     * - Bước 3: Ngay khi `$depth === 0`, cắt phần giữa 2 dấu ngoặc trả về cùng vị trí kết thúc `$i`.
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
     * Chức năng: Tách phần thân định nghĩa bảng SQL thành từng mục riêng lẻ dựa theo dấu phẩy `,` ở cấp ngoài cùng (không tách nhầm dấu phẩy nằm trong ngoặc đơn như `DECIMAL(10, 2)` hoặc trong chuỗi `'a, b'`), đồng thời giữ lại vị trí bắt đầu (`offset`) của mỗi mục để tính số dòng.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $body (phần nội dung nằm bên trong `CREATE TABLE (...)`).
     * - Đầu ra: Danh sách các phần tử `['text' => chuỗi mục, 'offset' => vị trí bắt đầu trong $body]`.
     * Gọi đến đâu: Hàm PHP `strlen()`, `max()`, `substr()`.
     * Cách hoạt động:
     * - Bước 1: Duyệt từng ký tự trong `$body`, theo dõi cờ `$inSingle` (trong chuỗi nháy đơn) và độ sâu ngoặc `$depth`.
     * - Bước 2: Chỉ khi gặp dấu `,` ở ngoài chuỗi và `$depth === 0`, cắt đoạn từ `$start` đến `$i` đưa vào `$parts` rồi cập nhật `$start = $i + 1`.
     * - Bước 3: Sau vòng lặp, thêm phần đuôi còn lại (nếu có) vào `$parts` và trả về.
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
     * Chức năng: Kiểm tra xem danh sách cột hiện có của một bảng đã chứa cột mang tên `$colName` hay chưa (so sánh không phân biệt chữ hoa/chữ thường).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $columns (mảng các cột đã thu thập của bảng), $colName (tên cột cần kiểm tra).
     * - Đầu ra: `true` nếu cột đã tồn tại trong danh sách; `false` nếu chưa có.
     * Gọi đến đâu: Hàm PHP `strtolower()`.
     * Cách hoạt động:
     * - Bước 1: Chuyển `$colName` sang chữ thường rồi duyệt từng cột trong `$columns`; nếu trùng tên thì trả về `true` ngay, duyệt hết không thấy thì trả về `false`.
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
