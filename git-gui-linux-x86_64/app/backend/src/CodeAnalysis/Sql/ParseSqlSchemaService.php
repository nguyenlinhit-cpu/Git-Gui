<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "kiến trúc sư đọc bản vẽ cơ sở dữ liệu (.sql)".
 * Khi dự án có các file `.sql` (hỗ trợ cả MySQL lẫn PostgreSQL), file này sẽ
 * đọc từng câu lệnh SQL để dựng nên sơ đồ quan hệ thực thể (ERD) ngay trên bản
 * đồ mã nguồn:
 *   - Tìm toàn bộ bảng (`CREATE TABLE`), cột, kiểu dữ liệu, khóa chính (`PRIMARY KEY`),
 *     và khóa ngoại (`FOREIGN KEY ... REFERENCES ...`).
 *   - Cập nhật thêm cột hoặc khóa ngoại từ các câu lệnh sửa bảng (`ALTER TABLE`).
 *   - Tìm các `CREATE VIEW` (khung nhìn ảo) cùng danh sách bảng nguồn của nó,
 *     và các lệnh đổ dữ liệu mẫu (`INSERT` / `UPDATE` seed data).
 *   - Sau khi đọc hết tất cả các file `.sql`, nối toàn bộ đường quan hệ khóa
 *     ngoại (`db-fk`) và quan hệ view (`db-view`) giữa các bảng với nhau.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `AnalyzeCodebaseService::analyze()` trước khi chạy `LinkSqlQueriesService`.
 * - Gọi tới:
 *   + `SqlParserUtils`: Gỡ comment SQL, đoán loại SQL (MySQL/PostgreSQL), cắt ngoặc cân bằng, tách dấu phẩy cấp cao nhất, làm sạch tên định danh và kiểm tra cột trùng.
 *   + `PathUtils::lineAt()`: Tính số dòng cho từng câu lệnh DDL/khóa ngoại.
 *   + Callback `$ensureDbTableNode` và `$addDepRef` (từ `GraphBuilder`): Tạo nút bảng/view và nối cạnh vào đồ thị.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Lọc tất cả file ngôn ngữ `'sql'`, gỡ comment SQL và nhận diện loại hệ quản trị CSDL (`MySQL`/`PostgreSQL`/`SQL`).
 * Bước 2: Chạy lần lượt 3 bộ phân tích: `CREATE TABLE`, `ALTER TABLE`, và `CREATE VIEW` + seed `INSERT`/`UPDATE`. Trong quá trình đó, các khóa ngoại và phụ thuộc view được gom tạm vào hàng đợi `$pendingFks` và `$pendingViewDeps`.
 * Bước 3: Gọi `wireRelations()` ở lượt cuối cùng (sau khi mọi bảng từ mọi file `.sql` đã được đăng ký đủ) để gắn khóa ngoại, đánh dấu cờ `isPk`/`fk` lên từng cột và nối cạnh `db-fk` / `db-view` giữa các bảng.
 * ============================================================================
 */

namespace App\CodeAnalysis\Sql;

use App\CodeAnalysis\Paths\PathUtils;

// Parses MySQL & PostgreSQL .sql files into DB table/view nodes, columns, PKs, and FK edges.
final class ParseSqlSchemaService
{
    /**
     * Chức năng: Quét toàn bộ các file `.sql` trong dự án để tạo nút bảng/view, trích xuất danh sách cột, khóa chính, khóa ngoại và nối quan hệ giữa chúng trên đồ thị.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $files: Danh sách file đã chuẩn hóa.
     *   + &$dbTableMap: Bản đồ bảng DB (truyền tham chiếu để điền thêm cột, PK, FK).
     *   + $ensureDbTableNode: Callback tạo mới/cập nhật nút bảng DB trong `GraphBuilder`.
     *   + $addDepRef: Callback thêm cạnh nối vào `GraphBuilder`.
     * - Đầu ra: Không trả về giá trị; cập nhật trực tiếp `$dbTableMap` và đẩy cạnh qua `$addDepRef`.
     * Gọi đến đâu:
     * - SqlParserUtils::stripSqlComments(), SqlParserUtils::detectSqlDialect(),
     * - $this->parseCreateTables(), $this->parseAlterTables(), $this->parseViewsAndSeedDml(), $this->wireRelations().
     * Cách hoạt động:
     * - Bước 1: Tạo hai mảng tạm `$pendingFks` và `$pendingViewDeps` để hoãn việc nối quan hệ đến sau khi đã đọc xong tất cả file `.sql` (vì bảng được tham chiếu có thể nằm ở file `.sql` đọc sau).
     * - Bước 2: Với mỗi file có `lang === 'sql'` và có nội dung, xóa comment SQL, nhận diện dialect rồi lần lượt phân tích `CREATE TABLE`, `ALTER TABLE`, `CREATE VIEW` và dữ liệu mẫu.
     * - Bước 3: Gọi `wireRelations()` để nối toàn bộ khóa ngoại và phụ thuộc view đã thu thập.
     *
     * @param list<array{path: string, content: string, lang: string}> $files
     * @param array<string, array<string, mixed>> $dbTableMap
     * @param callable(string, array<string, mixed>=): ?string $ensureDbTableNode
     * @param callable(string, string, array<string, mixed>, bool=): void $addDepRef
     */
    public function parse(array $files, array &$dbTableMap, callable $ensureDbTableNode, callable $addDepRef): void
    {
        $pendingFks = [];
        $pendingViewDeps = [];

        foreach ($files as $f) {
            if (($f['lang'] ?? '') !== 'sql' || ($f['content'] ?? '') === '') {
                continue;
            }
            $sqlId = 'file:' . $f['path'];
            $text = SqlParserUtils::stripSqlComments($f['content']);
            $dialect = SqlParserUtils::detectSqlDialect($text);

            $this->parseCreateTables($text, $dialect, $f['path'], $sqlId, $dbTableMap, $ensureDbTableNode, $addDepRef, $pendingFks);
            $this->parseAlterTables($text, $dialect, $f['path'], $sqlId, $dbTableMap, $ensureDbTableNode, $addDepRef, $pendingFks);
            $this->parseViewsAndSeedDml($text, $dialect, $f['path'], $sqlId, $dbTableMap, $ensureDbTableNode, $addDepRef, $pendingViewDeps);
        }

        // Sau khi đọc xong tất cả file .sql mới nối khóa ngoại và view để đảm bảo bảng đích đã tồn tại
        $this->wireRelations($pendingFks, $pendingViewDeps, $dbTableMap, $ensureDbTableNode, $addDepRef);
    }

    /**
     * Chức năng: Tìm toàn bộ các câu lệnh `CREATE [TEMP/TEMPORARY] TABLE [IF NOT EXISTS] ten_bang (` trong một file SQL, tạo nút bảng, nối file `.sql` tới bảng đó và giao phần thân `(...)` cho `parseCreateTableBody()` phân tích chi tiết.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text (nội dung SQL sạch comment), $dialect, $sqlPath, $sqlId, &$dbTableMap, $ensureDbTableNode, $addDepRef, &$pendingFks.
     * - Đầu ra: Không trả về giá trị; cập nhật bảng vào `$dbTableMap`, thêm cạnh `'sql-ddl'` và dồn khóa ngoại vào `$pendingFks`.
     * Gọi đến đâu: $ensureDbTableNode, $addDepRef, PathUtils::lineAt(), $this->parseCreateTableBody().
     * Cách hoạt động:
     * - Bước 1: Dùng regex tìm mọi phần mở đầu `CREATE TABLE ten_bang (`.
     * - Bước 2: Tạo nút bảng bằng `$ensureDbTableNode` với `dbKind = 'TABLE'` và nối cạnh `'sql-ddl'` (`CREATE TABLE ...`) từ file `.sql` sang bảng.
     * - Bước 3: Tính đúng vị trí dấu `(` mở thân bảng rồi gọi `parseCreateTableBody()` để bóc từng cột, khóa chính và khóa ngoại bên trong.
     *
     * @param array<string, array<string, mixed>> $dbTableMap
     * @param list<array<string, mixed>> $pendingFks
     */
    private function parseCreateTables(
        string $text,
        string $dialect,
        string $sqlPath,
        string $sqlId,
        array &$dbTableMap,
        callable $ensureDbTableNode,
        callable $addDepRef,
        array &$pendingFks,
    ): void {
        $pattern = '/\bCREATE\s+(?:TEMP(?:ORARY)?\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(' . SqlParserUtils::SQL_FULL_IDENT . ')\s*\(/i';
        if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        foreach ($matches as $m) {
            $tblKey = $ensureDbTableNode($m[1][0], ['dialect' => $dialect, 'dbKind' => 'TABLE', 'sqlFile' => $sqlPath]);
            if ($tblKey === null) {
                continue;
            }
            $tblName = (string) $dbTableMap[$tblKey]['name'];
            $addDepRef($sqlId, (string) $dbTableMap[$tblKey]['id'], [
                'line' => PathUtils::lineAt($text, $m[0][1]),
                'raw' => $tblName,
                'edgeType' => 'sql-ddl',
                'method' => 'CREATE',
                'endpoint' => "CREATE TABLE {$tblName}",
            ]);
            // Vị trí dấu '(' chính là ký tự cuối cùng của đoạn khớp $m[0][0]
            $openParenIdx = $m[0][1] + strlen($m[0][0]) - 1;
            $this->parseCreateTableBody($dbTableMap[$tblKey], $text, $openParenIdx, $sqlPath, $pendingFks);
        }
    }

    /**
     * Chức năng: Bóc tách phần thân bên trong cặp ngoặc `(...)` của lệnh `CREATE TABLE` để lấy danh sách cột (tên + kiểu dữ liệu), khóa chính (`PRIMARY KEY` cấp bảng lẫn nội dòng), và khóa ngoại (`FOREIGN KEY` cấp bảng lẫn `REFERENCES` nội dòng).
     * Đầu vào / Đầu ra:
     * - Đầu vào: &$tbl (mảng nút bảng cần điền cột/PK), $text (toàn bộ nội dung SQL), $openParen (vị trí dấu `(`), $sqlPath (đường dẫn file `.sql`), &$pendingFks (hàng đợi khóa ngoại).
     * - Đầu ra: Không trả về giá trị; ghi trực tiếp vào `$tbl['columns']`, `$tbl['primaryKeys']` và `$pendingFks`.
     * Gọi đến đâu: SqlParserUtils::extractBalancedParens(), SqlParserUtils::splitTopLevelCommas(), PathUtils::lineAt(), SqlParserUtils::cleanSqlIdent(), SqlParserUtils::hasColumn().
     * Cách hoạt động:
     * - Bước 1: Dùng `extractBalancedParens()` lấy đúng phần ruột giữa `(` và `)` của bảng, sau đó dùng `splitTopLevelCommas()` tách từng mục khai báo theo dấu phẩy ngoài cùng (không cắt nhầm dấu phẩy trong `DECIMAL(10, 2)`).
     * - Bước 2: Với từng mục:
     *   + Nếu là ràng buộc `PRIMARY KEY (...)` cấp bảng -> thêm từng tên cột vào `$tbl['primaryKeys']`.
     *   + Nếu là ràng buộc `FOREIGN KEY (...) REFERENCES ...` cấp bảng -> lưu vào `$pendingFks`.
     *   + Nếu là ràng buộc khác (`CONSTRAINT`, `UNIQUE`, `CHECK`, `KEY`, `INDEX`...) -> bỏ qua.
     *   + Còn lại coi là khai báo cột (`ten_cot kieu_du_lieu ...`): tách tên cột và phần kiểu dữ liệu sạch (bỏ `NOT NULL`, `DEFAULT`...), kiểm tra `PRIMARY KEY` nội dòng và `REFERENCES` nội dòng rồi thêm cột nếu chưa có.
     *
     * @param array<string, mixed> $tbl
     * @param list<array<string, mixed>> $pendingFks
     */
    private function parseCreateTableBody(array &$tbl, string $text, int $openParen, string $sqlPath, array &$pendingFks): void
    {
        $paren = SqlParserUtils::extractBalancedParens($text, $openParen);
        if ($paren === null) {
            return;
        }

        // Tách từng dòng định nghĩa cột / ràng buộc ngăn cách bởi dấu phẩy ở cấp ngoài cùng
        foreach (SqlParserUtils::splitTopLevelCommas($paren['body']) as $item) {
            $lineStr = trim($item['text']);
            if ($lineStr === '') {
                continue;
            }
            $absLine = PathUtils::lineAt($text, $openParen + 1 + $item['offset']);

            // Trường hợp 1: Khóa chính cấp bảng — ví dụ PRIMARY KEY (id) hoặc CONSTRAINT pk PRIMARY KEY (a, b)
            if (preg_match('/^(?:CONSTRAINT\s+\S+\s+)?PRIMARY\s+KEY\s*\(([^)]+)\)/i', $lineStr, $pkTbl)) {
                foreach (explode(',', $pkTbl[1]) as $c) {
                    $cn = SqlParserUtils::cleanSqlIdent($c);
                    if ($cn !== '' && !in_array($cn, $tbl['primaryKeys'], true)) {
                        $tbl['primaryKeys'][] = $cn;
                    }
                }
                continue;
            }

            // Trường hợp 2: Khóa ngoại cấp bảng — ví dụ FOREIGN KEY (user_id) REFERENCES users (id)
            $fkPattern = '/^(?:CONSTRAINT\s+\S+\s+)?FOREIGN\s+KEY\s*\(([^)]+)\)\s*REFERENCES\s+(' . SqlParserUtils::SQL_FULL_IDENT . ')(?:\s*\(([^)]+)\))?/i';
            if (preg_match($fkPattern, $lineStr, $fkTbl)) {
                $pendingFks[] = [
                    'srcKey' => strtolower((string) $tbl['name']),
                    'col' => SqlParserUtils::cleanSqlIdent(explode(',', $fkTbl[1])[0]),
                    'refTable' => SqlParserUtils::cleanSqlIdent($fkTbl[2]),
                    'refCol' => isset($fkTbl[3]) && $fkTbl[3] !== '' ? SqlParserUtils::cleanSqlIdent(explode(',', $fkTbl[3])[0]) : '',
                    'sqlFile' => $sqlPath,
                    'line' => $absLine,
                ];
                continue;
            }

            // Trường hợp 3: Bỏ qua các dòng chỉ mục hoặc ràng buộc bảng không phải định nghĩa cột
            if (preg_match('/^(?:CONSTRAINT|UNIQUE|CHECK|KEY|INDEX|FULLTEXT|SPATIAL)\b/i', $lineStr) === 1) {
                continue;
            }

            // Trường hợp 4: Định nghĩa một cột bình thường — tách tên cột và phần kiểu dữ liệu
            if (!preg_match('/^(' . SqlParserUtils::SQL_IDENT_PART . ')\s+([A-Za-z][A-Za-z0-9_\s()]*)/i', $lineStr, $colM)) {
                continue;
            }
            $colName = SqlParserUtils::cleanSqlIdent($colM[1]);
            // Cắt bỏ các từ khóa ràng buộc đứng sau kiểu dữ liệu để lấy tên kiểu gọn gàng (ví dụ "varchar(120)")
            $typeParts = preg_split(
                '/\s+(?:NOT\s+NULL|NULL|DEFAULT|PRIMARY|UNIQUE|CHECK|REFERENCES|GENERATED|AUTO_INCREMENT|COLLATE|COMMENT)\b/i',
                trim($colM[2]),
                2,
            );
            $typeStr = trim($typeParts[0] ?? '');
            $isPk = preg_match('/\bPRIMARY\s+KEY\b/i', $lineStr) === 1;
            if ($isPk && !in_array($colName, $tbl['primaryKeys'], true)) {
                $tbl['primaryKeys'][] = $colName;
            }

            // Kiểm tra khóa ngoại viết gộp ngay trên dòng khai báo cột (kiểu PostgreSQL: repo_id integer REFERENCES repositories (repo_id))
            $refInfo = null;
            if (preg_match('/\bREFERENCES\s+(' . SqlParserUtils::SQL_FULL_IDENT . ')(?:\s*\(([^)]+)\))?/i', $lineStr, $inlineRef)) {
                $refTable = SqlParserUtils::cleanSqlIdent($inlineRef[1]);
                $refCol = isset($inlineRef[2]) && $inlineRef[2] !== '' ? SqlParserUtils::cleanSqlIdent(explode(',', $inlineRef[2])[0]) : '';
                $refInfo = ['refTable' => $refTable, 'refCol' => $refCol];
                $pendingFks[] = [
                    'srcKey' => strtolower((string) $tbl['name']),
                    'col' => $colName,
                    'refTable' => $refTable,
                    'refCol' => $refCol,
                    'sqlFile' => $sqlPath,
                    'line' => $absLine,
                ];
            }

            if (!SqlParserUtils::hasColumn($tbl['columns'], $colName)) {
                $tbl['columns'][] = ['name' => $colName, 'type' => $typeStr, 'isPk' => $isPk, 'fk' => $refInfo];
            }
        }
    }

    /**
     * Chức năng: Phân tích các câu lệnh `ALTER TABLE` (rất hay gặp trong file migration hoặc dump PostgreSQL/MySQL) để ghi nhận thêm khóa ngoại và các cột được bổ sung qua `ADD [COLUMN]`.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text, $dialect, $sqlPath, $sqlId, &$dbTableMap, $ensureDbTableNode, $addDepRef, &$pendingFks.
     * - Đầu ra: Không trả về giá trị; thêm cạnh `'sql-ddl'` (`ALTER`), bổ sung cột mới vào bảng và dồn khóa ngoại vào `$pendingFks`.
     * Gọi đến đâu: $ensureDbTableNode, PathUtils::lineAt(), $addDepRef, SqlParserUtils::cleanSqlIdent(), SqlParserUtils::hasColumn().
     * Cách hoạt động:
     * - Bước 1: Bắt mọi câu lệnh `ALTER TABLE [ONLY] ten_bang ... ;`.
     * - Bước 2: Đảm bảo nút bảng tồn tại và nối cạnh `'sql-ddl'` (`ALTER TABLE ...`) từ file `.sql` sang bảng.
     * - Bước 3: Quét các mệnh đề `FOREIGN KEY (...) REFERENCES ...` trong thân `ALTER TABLE` để đưa vào `$pendingFks`.
     * - Bước 4: Quét các mệnh đề `ADD [COLUMN] [IF NOT EXISTS] ten_cot kieu_du_lieu` (loại bỏ các từ khóa như `ADD CONSTRAINT`/`ADD PRIMARY`/`ADD INDEX`), kiểm tra `REFERENCES` nội dòng và thêm cột vào bảng nếu chưa tồn tại.
     *
     * @param array<string, array<string, mixed>> $dbTableMap
     * @param list<array<string, mixed>> $pendingFks
     */
    private function parseAlterTables(
        string $text,
        string $dialect,
        string $sqlPath,
        string $sqlId,
        array &$dbTableMap,
        callable $ensureDbTableNode,
        callable $addDepRef,
        array &$pendingFks,
    ): void {
        $alterPattern = '/\bALTER\s+TABLE\s+(?:ONLY\s+)?(' . SqlParserUtils::SQL_FULL_IDENT . ')(.*?)(?=;|$)/is';
        if (!preg_match_all($alterPattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }

        foreach ($matches as $m) {
            $tblKey = $ensureDbTableNode($m[1][0], ['dialect' => $dialect, 'sqlFile' => $sqlPath]);
            if ($tblKey === null) {
                continue;
            }
            $stmtLine = PathUtils::lineAt($text, $m[0][1]);
            $tblName = (string) $dbTableMap[$tblKey]['name'];
            $addDepRef($sqlId, (string) $dbTableMap[$tblKey]['id'], [
                'line' => $stmtLine,
                'raw' => $tblName,
                'edgeType' => 'sql-ddl',
                'method' => 'ALTER',
                'endpoint' => "ALTER TABLE {$tblName}",
            ]);

            $body = $m[2][0];
            $bodyOffset = $m[2][1];
            // Quét các ràng buộc khóa ngoại được thêm qua ALTER TABLE ... ADD CONSTRAINT ... FOREIGN KEY
            $fkPattern = '/FOREIGN\s+KEY\s*\(([^)]+)\)\s*REFERENCES\s+(' . SqlParserUtils::SQL_FULL_IDENT . ')(?:\s*\(([^)]+)\))?/i';
            if (preg_match_all($fkPattern, $body, $fkMatches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($fkMatches as $fm) {
                    $pendingFks[] = [
                        'srcKey' => strtolower($tblName),
                        'col' => SqlParserUtils::cleanSqlIdent(explode(',', $fm[1][0])[0]),
                        'refTable' => SqlParserUtils::cleanSqlIdent($fm[2][0]),
                        'refCol' => isset($fm[3][0]) && $fm[3][0] !== '' ? SqlParserUtils::cleanSqlIdent(explode(',', $fm[3][0])[0]) : '',
                        'sqlFile' => $sqlPath,
                        'line' => PathUtils::lineAt($text, $bodyOffset + $fm[0][1]),
                    ];
                }
            }

            // Quét các cột mới thêm qua ALTER TABLE ... ADD [COLUMN] ten_cot kieu_du_lieu
            $addColPattern = '/ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?(' . SqlParserUtils::SQL_IDENT_PART . ')\s+([A-Za-z][A-Za-z0-9_(),\s]*?)(?=,\s*ADD\b|;|$)/i';
            if (preg_match_all($addColPattern, $body, $colMatches, PREG_SET_ORDER)) {
                foreach ($colMatches as $cm) {
                    $colName = SqlParserUtils::cleanSqlIdent($cm[1]);
                    // Bỏ qua nếu chữ đứng sau ADD là từ khóa ràng buộc/chỉ mục chứ không phải tên cột
                    if (preg_match('/^(?:CONSTRAINT|PRIMARY|FOREIGN|UNIQUE|CHECK|INDEX|KEY)$/i', $colName) === 1) {
                        continue;
                    }
                    $typeParts = preg_split('/\s+(?:NOT\s+NULL|NULL|DEFAULT|PRIMARY|UNIQUE|CHECK|REFERENCES)\b/i', trim($cm[2]), 2);
                    $typeStr = trim($typeParts[0] ?? '');
                    $fk = null;
                    if (preg_match('/\bREFERENCES\s+(' . SqlParserUtils::SQL_FULL_IDENT . ')(?:\s*\(([^)]+)\))?/i', $cm[2], $refM)) {
                        $fk = [
                            'refTable' => SqlParserUtils::cleanSqlIdent($refM[1]),
                            'refCol' => isset($refM[2]) && $refM[2] !== '' ? SqlParserUtils::cleanSqlIdent($refM[2]) : '',
                        ];
                        $pendingFks[] = [
                            'srcKey' => strtolower($tblName),
                            'col' => $colName,
                            'refTable' => $fk['refTable'],
                            'refCol' => $fk['refCol'],
                            'sqlFile' => $sqlPath,
                            'line' => $stmtLine,
                        ];
                    }
                    if (!SqlParserUtils::hasColumn($dbTableMap[$tblKey]['columns'], $colName)) {
                        $dbTableMap[$tblKey]['columns'][] = ['name' => $colName, 'type' => $typeStr, 'isPk' => false, 'fk' => $fk];
                    }
                }
            }
        }
    }

    /**
     * Chức năng: Phân tích câu lệnh `CREATE [OR REPLACE] VIEW ... AS ...` (tạo nút View và gom các bảng được View truy vấn) cùng các câu lệnh nạp dữ liệu mẫu (`INSERT INTO` / `UPDATE`) trong file `.sql`.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $text, $dialect, $sqlPath, $sqlId, &$dbTableMap, $ensureDbTableNode, $addDepRef, &$pendingViewDeps.
     * - Đầu ra: Không trả về giá trị; tạo nút View, nối cạnh `'sql-ddl'` và dồn danh sách bảng phụ thuộc vào `$pendingViewDeps`.
     * Gọi đến đâu: $ensureDbTableNode, PathUtils::lineAt(), $addDepRef, SqlParserUtils::cleanSqlIdent().
     * Cách hoạt động:
     * - Bước 1: Quét mọi `CREATE [OR REPLACE] VIEW ten_view AS ... ;` -> tạo nút `dbKind = 'VIEW'`, nối cạnh `'sql-ddl'` từ file `.sql` sang View, rồi tìm tất cả tên bảng sau `FROM`/`JOIN` trong định nghĩa View để đưa vào `$pendingViewDeps`.
     * - Bước 2: Quét các lệnh `INSERT INTO` / `UPDATE` trong file `.sql` (dùng mảng `$seenSeed` để mỗi cặp thao tác + bảng chỉ ghi nhận 1 lần tránh nhiễu nếu file seed có hàng trăm dòng INSERT), chỉ nối nếu bảng đã tồn tại trong `$dbTableMap`.
     *
     * @param array<string, array<string, mixed>> $dbTableMap
     * @param list<array<string, mixed>> $pendingViewDeps
     */
    private function parseViewsAndSeedDml(
        string $text,
        string $dialect,
        string $sqlPath,
        string $sqlId,
        array &$dbTableMap,
        callable $ensureDbTableNode,
        callable $addDepRef,
        array &$pendingViewDeps,
    ): void {
        // Phần 1: Quét định nghĩa VIEW và ghi nhận các bảng mà VIEW truy vấn tới
        $viewPattern = '/\bCREATE\s+(?:OR\s+REPLACE\s+)?VIEW\s+(' . SqlParserUtils::SQL_FULL_IDENT . ')\s+AS\b(.*?)(?=;|$)/is';
        if (preg_match_all($viewPattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $vwKey = $ensureDbTableNode($m[1][0], ['dialect' => $dialect, 'dbKind' => 'VIEW', 'sqlFile' => $sqlPath]);
                if ($vwKey === null) {
                    continue;
                }
                $stmtLine = PathUtils::lineAt($text, $m[0][1]);
                $vwName = (string) $dbTableMap[$vwKey]['name'];
                $addDepRef($sqlId, (string) $dbTableMap[$vwKey]['id'], [
                    'line' => $stmtLine,
                    'raw' => $vwName,
                    'edgeType' => 'sql-ddl',
                    'method' => 'VIEW',
                    'endpoint' => "CREATE VIEW {$vwName}",
                ]);
                if (preg_match_all('/\b(?:FROM|JOIN)\s+(' . SqlParserUtils::SQL_FULL_IDENT . ')/i', $m[2][0], $fjMatches, PREG_SET_ORDER)) {
                    foreach ($fjMatches as $fj) {
                        $pendingViewDeps[] = [
                            'viewKey' => strtolower($vwName),
                            'targetTable' => SqlParserUtils::cleanSqlIdent($fj[1]),
                            'line' => $stmtLine,
                        ];
                    }
                }
            }
        }

        // Phần 2: Quét các lệnh INSERT / UPDATE nạp dữ liệu mẫu (mỗi bảng chỉ ghi 1 đại diện cho mỗi loại lệnh)
        $seenSeed = [];
        $seedPattern = '/\b(INSERT\s+(?:IGNORE\s+)?INTO|UPDATE)\s+(' . SqlParserUtils::SQL_FULL_IDENT . ')/i';
        if (preg_match_all($seedPattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $tKey = strtolower(SqlParserUtils::cleanSqlIdent($m[2][0]));
                if (!isset($dbTableMap[$tKey])) {
                    continue;
                }
                $op = str_starts_with(strtoupper($m[1][0]), 'INSERT') ? 'INSERT' : 'UPDATE';
                $seedKey = "{$op}:{$tKey}";
                if (isset($seenSeed[$seedKey])) {
                    continue;
                }
                $seenSeed[$seedKey] = true;
                $tgt = $dbTableMap[$tKey];
                $addDepRef($sqlId, (string) $tgt['id'], [
                    'line' => PathUtils::lineAt($text, $m[0][1]),
                    'raw' => $tKey,
                    'edgeType' => 'sql-ddl',
                    'method' => $op,
                    'endpoint' => "{$op} {$tgt['name']}",
                ]);
            }
        }
    }

    /**
     * Chức năng: Hoàn tất việc nối dây quan hệ giữa các bảng/view cơ sở dữ liệu sau khi toàn bộ file `.sql` đã được đọc: lưu danh sách khóa ngoại vào bảng nguồn, đồng bộ cờ `isPk`/`fk` lên từng cột và thêm các cạnh `'db-fk'` và `'db-view'` vào đồ thị.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $pendingFks (danh sách khóa ngoại chờ nối), $pendingViewDeps (danh sách phụ thuộc view chờ nối), &$dbTableMap, $ensureDbTableNode, $addDepRef.
     * - Đầu ra: Không trả về giá trị; cập nhật metadata khóa ngoại trên `$dbTableMap` và tạo cạnh qua `$addDepRef`.
     * Gọi đến đâu: $ensureDbTableNode, $addDepRef.
     * Cách hoạt động:
     * - Bước 1: Duyệt `$pendingFks`:
     *   + Nếu bảng đích chưa tồn tại trong `$dbTableMap` (ví dụ bảng ngoài schema hiện tại) thì tự tạo nút bảng đích qua `$ensureDbTableNode`.
     *   + Bỏ qua quan hệ tự trỏ vào chính bảng đó.
     *   + Thêm khóa ngoại vào `$dbTableMap[$srcKey]['foreignKeys']` nếu chưa bị trùng.
     *   + Đồng bộ lại thuộc tính `isPk` (dựa trên `primaryKeys` cấp bảng) và `fk` lên từng cột tương ứng trong mảng `columns`.
     *   + Gọi `$addDepRef()` nối cạnh `'db-fk'` từ bảng nguồn sang bảng đích kèm nhãn dạng `repo_id → repositories.repo_id`.
     * - Bước 2: Duyệt `$pendingViewDeps`: nếu cả nút View lẫn bảng đích đều tồn tại và khác nhau, gọi `$addDepRef()` nối cạnh `'db-view'` từ View sang bảng nguồn.
     *
     * @param list<array<string, mixed>> $pendingFks
     * @param list<array<string, mixed>> $pendingViewDeps
     * @param array<string, array<string, mixed>> $dbTableMap
     */
    private function wireRelations(
        array $pendingFks,
        array $pendingViewDeps,
        array &$dbTableMap,
        callable $ensureDbTableNode,
        callable $addDepRef,
    ): void {
        foreach ($pendingFks as $fk) {
            $srcKey = (string) $fk['srcKey'];
            if (!isset($dbTableMap[$srcKey])) {
                continue;
            }
            $refKey = strtolower((string) $fk['refTable']);
            // Nếu bảng được tham chiếu chưa từng xuất hiện trong CREATE TABLE, tự động tạo nút giữ chỗ cho nó
            if (!isset($dbTableMap[$refKey])) {
                $createdKey = $ensureDbTableNode((string) $fk['refTable'], ['dialect' => $dbTableMap[$srcKey]['dialect'] ?? 'SQL']);
                if ($createdKey === null) {
                    continue;
                }
                $refKey = $createdKey;
            }
            // Không vẽ cạnh khóa ngoại tự nối vòng lại chính bảng của mình
            if ($dbTableMap[$srcKey]['id'] === $dbTableMap[$refKey]['id']) {
                continue;
            }

            $tgtName = (string) $dbTableMap[$refKey]['name'];
            $fkCol = (string) $fk['col'];
            $refCol = (string) $fk['refCol'];
            $fkLabel = $refCol !== '' ? "{$fkCol} → {$tgtName}.{$refCol}" : "{$fkCol} → {$tgtName}";

            // Tránh ghi trùng cùng một khóa ngoại giữa 2 bảng
            $exists = false;
            foreach ($dbTableMap[$srcKey]['foreignKeys'] as $x) {
                if ($x['col'] === $fkCol && $x['refTable'] === $tgtName) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $dbTableMap[$srcKey]['foreignKeys'][] = [
                    'col' => $fkCol,
                    'refTable' => $tgtName,
                    'refCol' => $refCol,
                    'sqlFile' => $fk['sqlFile'],
                    'line' => $fk['line'],
                ];
            }

            // Đồng bộ cờ isPk và thông tin fk xuống từng cột cụ thể để bảng Inspector hiển thị rõ biểu tượng PK/FK
            $pkLower = array_map('strtolower', $dbTableMap[$srcKey]['primaryKeys']);
            foreach ($dbTableMap[$srcKey]['columns'] as $i => $col) {
                if (in_array(strtolower((string) $col['name']), $pkLower, true)) {
                    $dbTableMap[$srcKey]['columns'][$i]['isPk'] = true;
                }
                if (strtolower((string) $col['name']) === strtolower($fkCol) && $col['fk'] === null) {
                    $dbTableMap[$srcKey]['columns'][$i]['fk'] = ['refTable' => $tgtName, 'refCol' => $refCol];
                }
            }

            $addDepRef((string) $dbTableMap[$srcKey]['id'], (string) $dbTableMap[$refKey]['id'], [
                'line' => $fk['line'],
                'raw' => $fkCol,
                'edgeType' => 'db-fk',
                'method' => "FK {$fkCol}",
                'endpoint' => $fkLabel,
            ]);
        }

        // Nối cạnh db-view từ mỗi nút VIEW tới các bảng mà nó đọc dữ liệu
        foreach ($pendingViewDeps as $vd) {
            $vwNode = $dbTableMap[$vd['viewKey']] ?? null;
            $tgtNode = $dbTableMap[strtolower((string) $vd['targetTable'])] ?? null;
            if ($vwNode === null || $tgtNode === null || $vwNode['id'] === $tgtNode['id']) {
                continue;
            }
            $addDepRef((string) $vwNode['id'], (string) $tgtNode['id'], [
                'line' => $vd['line'],
                'raw' => $tgtNode['name'],
                'edgeType' => 'db-view',
                'method' => 'VIEW',
                'endpoint' => "VIEW → {$tgtNode['name']}",
            ]);
        }
    }
}
