<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "máy quét câu lệnh SQL trong mã nguồn ứng dụng".
 * Trong dự án thật, file PHP hoặc JS sẽ viết các câu truy vấn `SELECT`, `INSERT`,
 * `UPDATE`, `DELETE` để đọc/ghi dữ liệu vào cơ sở dữ liệu. File này sẽ đọc các
 * file PHP/JS đó, nhận diện bảng cơ sở dữ liệu nào đang được chạm tới và nối
 * đường liên kết (`sql-query`) từ file code đó tới nút bảng DB tương ứng trên
 * sơ đồ kiến trúc.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `AnalyzeCodebaseService::analyze()` ngay sau khi `ParseSqlSchemaService`
 *   đã phân tích xong các file `.sql` (nên `$dbTableMap` đã chứa sẵn các bảng nếu dự án có file schema).
 * - Gọi tới:
 *   + `SqlParserUtils::SQL_FULL_IDENT` và `SqlParserUtils::cleanSqlIdent()`: Nhận diện và làm sạch tên bảng SQL.
 *   + `PathUtils::stripComments()` và `PathUtils::lineAt()`: Gỡ comment và tính số dòng của câu truy vấn.
 *   + Callback `$ensureDbTableNode` và `$addDepRef` (từ `GraphBuilder`): Tạo nút bảng suy luận (nếu dự án không có file `.sql`) và thêm cạnh nối.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Kiểm tra xem dự án đã có sẵn danh sách bảng từ file `.sql` chưa (`$hasExplicitSchema`).
 * Bước 2: Lọc chỉ quét các file PHP và JS (bỏ qua file nhị phân, rỗng, `.min.js` hoặc file không có dấu hiệu truy vấn SQL).
 * Bước 3: Với từng file có dấu hiệu dùng SQL, đoán hệ quản trị CSDL (PostgreSQL/MySQL/SQL) và quét 4 loại thao tác `INSERT`, `UPDATE`, `DELETE`, `SELECT/JOIN`.
 * Bước 4: Bỏ qua các từ khóa tiếng Anh/SQL phổ thông (`SQL_STOPWORDS`), khớp tên bảng vào `$dbTableMap` (hoặc tự tạo nút bảng nếu dự án không có file `.sql`), rồi nối cạnh `'sql-query'` kèm số dòng.
 * ============================================================================
 */

namespace App\CodeAnalysis\Sql;

use App\CodeAnalysis\Paths\PathUtils;

// Links PHP and JS source files to database table nodes via SQL queries (SELECT/INSERT/UPDATE/DELETE).
final class LinkSqlQueriesService
{
    /** @var array<string, true> */
    private const SQL_STOPWORDS = [
        'select' => true, 'where' => true, 'set' => true, 'values' => true, 'into' => true,
        'from' => true, 'join' => true, 'on' => true, 'as' => true, 'and' => true, 'or' => true,
        'not' => true, 'null' => true, 'true' => true, 'false' => true, 'table' => true,
        'database' => true, 'index' => true, 'view' => true, 'dual' => true,
        'information_schema' => true, 'pg_catalog' => true, 'each' => true, 'the' => true,
        'this' => true, 'that' => true, 'all' => true, 'any' => true, 'new' => true,
        'old' => true, 'now' => true, 'current_date' => true,
    ];

    /**
     * Chức năng: Quét tất cả các file PHP và JS trong dự án để tìm câu truy vấn SQL và nối chúng với các nút bảng cơ sở dữ liệu tương ứng.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $files: Danh sách file đã chuẩn hóa.
     *   + &$dbTableMap: Bản đồ bảng DB hiện có (truyền tham chiếu vì có thể được thêm bảng mới nếu dự án không có file `.sql`).
     *   + $ensureDbTableNode: Callback tạo mới nút bảng DB trong `GraphBuilder`.
     *   + $addDepRef: Callback thêm cạnh liên kết vào `GraphBuilder`.
     * - Đầu ra: Không trả về giá trị; thêm nút bảng (nếu suy luận) và cạnh `'sql-query'` trực tiếp vào đồ thị.
     * Gọi đến đâu: SqlParserUtils::cleanSqlIdent(), PathUtils::stripComments(), PathUtils::lineAt(), self::detectDriverDialect(), $ensureDbTableNode, $addDepRef.
     * Cách hoạt động:
     * - Bước 1: Xác định `$hasExplicitSchema`: nếu đã có bảng từ file `.sql` thì chỉ nối vào các bảng thật đó (tránh nhận nhầm từ tiếng Anh như `from user` trong câu chữ thành tên bảng).
     * - Bước 2: Duyệt từng file PHP/JS (bỏ qua file nhị phân, rỗng, `.min.js`). Xóa comment rồi kiểm tra nhanh bằng `$driverPattern` xem file có gọi hàm DB (`pg_query`, `mysqli_query`, `->query`, `->prepare`...) hay câu lệnh SQL rõ ràng không.
     * - Bước 3: Quét 4 mẫu SQL (`INSERT INTO`, `UPDATE ... SET`, `DELETE FROM`, `FROM/JOIN`), làm sạch tên bảng và loại bỏ các từ cấm trong `SQL_STOPWORDS`.
     * - Bước 4: Nếu bảng chưa có trong `$dbTableMap` và dự án không có file `.sql` (`!$hasExplicitSchema`), kiểm tra ngữ cảnh đứng trước (riêng với `FROM/JOIN` phải thấy từ `SELECT` trong vòng 180 ký tự phía trước để chắc chắn là SQL chứ không phải `import x from y`) rồi mới tạo nút bảng mới.
     * - Bước 5: Gọi `$addDepRef()` nối file code tới nút bảng DB kèm số dòng và nhãn thao tác (ví dụ `SELECT users`).
     *
     * @param list<array{path: string, content: string, lang: string, isBinary?: bool}> $files
     * @param array<string, array<string, mixed>> $dbTableMap
     * @param callable(string, array<string, mixed>=): ?string $ensureDbTableNode
     * @param callable(string, string, array<string, mixed>, bool=): void $addDepRef
     */
    public function link(array $files, array &$dbTableMap, callable $ensureDbTableNode, callable $addDepRef): void
    {
        // Nếu dự án đã có file .sql định nghĩa sẵn bảng, chỉ nối vào danh sách bảng đó để đạt độ chính xác cao nhất
        $hasExplicitSchema = $dbTableMap !== [];
        $ident = SqlParserUtils::SQL_FULL_IDENT;
        $queryPatterns = [
            ['op' => 'INSERT', 're' => '/\bINSERT\s+(?:IGNORE\s+)?INTO\s+(' . $ident . ')/i'],
            ['op' => 'UPDATE', 're' => '/\bUPDATE\s+(?:IGNORE\s+)?(' . $ident . ')\s+SET\b/i'],
            ['op' => 'DELETE', 're' => '/\bDELETE\s+FROM\s+(' . $ident . ')/i'],
            ['op' => 'SELECT', 're' => '/\b(?:FROM|(?:INNER|LEFT|RIGHT|FULL|CROSS)?\s*JOIN)\s+(' . $ident . ')/i'],
        ];

        // Bộ lọc nhanh: file phải chứa hàm gọi driver DB hoặc cú pháp SQL rõ ràng mới tiến hành phân tích chi tiết
        $driverPattern = '/\b(?:pg_query|pg_query_params|pg_prepare|pg_execute|mysqli_query|mysqli_prepare|mysql_query|->\s*(?:query|prepare|exec)|truyVan|SELECT\s+.{1,120}\bFROM\b|INSERT\s+INTO|UPDATE\s+\S+\s+SET|DELETE\s+FROM)\b/is';

        foreach ($files as $f) {
            $lang = (string) ($f['lang'] ?? '');
            $content = (string) ($f['content'] ?? '');
            if (!empty($f['isBinary']) || $content === '' || ($lang !== 'php' && $lang !== 'js')) {
                continue;
            }
            if (preg_match('/\.min\.js$/i', $f['path']) === 1) {
                continue;
            }

            $text = PathUtils::stripComments($content, $lang);
            if (preg_match($driverPattern, $text) !== 1) {
                continue;
            }

            $driverDialect = self::detectDriverDialect($text);
            $sourceId = 'file:' . $f['path'];

            foreach ($queryPatterns as $qp) {
                if (!preg_match_all($qp['re'], $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                foreach ($matches as $m) {
                    $rawTbl = SqlParserUtils::cleanSqlIdent($m[1][0]);
                    $key = strtolower($rawTbl);
                    if ($key === '' || strlen($key) < 2 || isset(self::SQL_STOPWORDS[$key])) {
                        continue;
                    }

                    $dbKey = isset($dbTableMap[$key]) ? $key : null;
                    // Khi dự án không có file .sql, tự động suy luận nút bảng từ câu truy vấn nhưng kiểm tra kỹ ngữ cảnh với SELECT/FROM
                    if ($dbKey === null && !$hasExplicitSchema) {
                        $offset = $m[0][1];
                        $lookbackStart = max(0, $offset - 180);
                        $lookback = substr($text, $lookbackStart, $offset - $lookbackStart);
                        if ($qp['op'] !== 'SELECT' || preg_match('/\bSELECT\b.{0,160}$/is', $lookback) === 1) {
                            $dbKey = $ensureDbTableNode($rawTbl, ['dialect' => $driverDialect]);
                        }
                    }
                    if ($dbKey === null || !isset($dbTableMap[$dbKey])) {
                        continue;
                    }

                    $dbNode = $dbTableMap[$dbKey];
                    $addDepRef($sourceId, (string) $dbNode['id'], [
                        'line' => PathUtils::lineAt($text, $m[0][1]),
                        'raw' => $dbNode['name'],
                        'edgeType' => 'sql-query',
                        'method' => $qp['op'],
                        'endpoint' => "{$qp['op']} {$dbNode['name']}",
                    ]);
                }
            }
        }
    }

    /**
     * Chức năng: Đoán hệ quản trị cơ sở dữ liệu (PostgreSQL hay MySQL) mà file mã nguồn đang kết nối dựa trên tên hàm driver hoặc chuỗi DSN.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (nội dung file mã nguồn đã xóa comment).
     * - Đầu ra: Chuỗi `'PostgreSQL'`, `'MySQL'` hoặc mặc định `'SQL'`.
     * Gọi đến đâu: Hàm PHP `preg_match()`.
     * Cách hoạt động:
     * - Bước 1: Nếu thấy các hàm `pg_connect`/`pg_query`/`pg_prepare` hoặc DSN `pgsql:` -> trả về `'PostgreSQL'`.
     * - Bước 2: Nếu thấy `mysql_connect`/`mysqli_connect`/`mysqli_query` hoặc DSN `mysql:` -> trả về `'MySQL'`.
     * - Bước 3: Không nhận diện rõ -> trả về `'SQL'`.
     */
    private static function detectDriverDialect(string $text): string
    {
        if (preg_match('/\bpg_(?:connect|query|prepare)\b|pgsql:/i', $text) === 1) {
            return 'PostgreSQL';
        }
        if (preg_match('/\bmysqli?_connect\b|\bmysqli_query\b|mysql:/i', $text) === 1) {
            return 'MySQL';
        }
        return 'SQL';
    }
}
