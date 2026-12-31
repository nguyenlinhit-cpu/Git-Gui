<?php
/**
 * Làm gì: Nối câu lệnh đọc hoặc sửa dữ liệu trong mã nguồn với bảng dữ liệu tương ứng.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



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
     * Làm gì: Nối câu lệnh đọc hoặc sửa dữ liệu với bảng có trong dự án.
     * Cách làm:
     * 1. Tìm câu lệnh dữ liệu trong các tệp PHP và JavaScript.
     * 2. Nhận biết tên bảng và kiểu hệ thống dữ liệu nếu có dấu hiệu.
     * 3. Ghi đường nối tới bảng đã biết cùng vị trí lời.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Đoán hệ quản trị cơ sở dữ liệu (PostgreSQL hay MySQL) mà tệp mã nguồn đang kết nối dựa trên tên hàm driver hoặc chuỗi DSN.
     * Cách làm:
     * 1. Nếu thấy các hàm pg_connect/pg_query/pg_prepare hoặc DSN pgsql: -> đưa ra kết quả 'PostgreSQL'.
     * 2. Nếu thấy mysql_connect/mysqli_connect/mysqli_query hoặc DSN mysql: -> đưa ra kết quả 'MySQL'.
     * 3. Không nhận diện rõ -> đưa ra kết quả 'SQL'.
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
