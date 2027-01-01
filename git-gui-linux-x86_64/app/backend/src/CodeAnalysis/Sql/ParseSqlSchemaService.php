<?php
/**
 * Làm gì: Đọc tệp SQL để nhận biết bảng dữ liệu, cột và mối liên hệ giữa các bảng.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\Sql;

use App\CodeAnalysis\Paths\PathUtils;

// Parses MySQL & PostgreSQL .sql files into DB table/view nodes, columns, PKs, and FK edges.
final class ParseSqlSchemaService
{
    /**
     * Làm gì: Đọc tệp SQL để tạo các bảng dữ liệu và quan hệ trong sơ đồ.
     * Cách làm:
     * 1. Chọn các tệp mô tả dữ liệu và bỏ phần chú thích.
     * 2. Đọc lệnh tạo bảng, thêm cột, tạo bảng xem và dữ liệu mẫu.
     * 3. Sau khi đọc đủ tệp, nối quan hệ giữa các bảng.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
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
     * Làm gì: Tìm bảng được tạo trong một tệp mô tả dữ liệu.
     * Cách làm:
     * 1. Nhận biết lệnh tạo bảng và tên bảng.
     * 2. Tìm đúng phần nội dung bên trong ngoặc.
     * 3. Tạo điểm đại diện cho bảng và đọc tiếp cột, khóa của bảng.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Đọc các cột và khóa nằm trong lệnh tạo bảng.
     * Cách làm:
     * 1. Chia phần nội dung theo dấu ngăn ở ngoài cùng, không cắt nhầm đoạn nằm trong ngoặc.
     * 2. Nhận biết tên, kiểu cột và cột dùng làm khóa chính.
     * 3. Ghi các mối liên hệ tới bảng khác để nối sau khi đọc xong.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Phân tích các câu lệnh ALTER TABLE (rất hay gặp trong tệp migration hoặc dump PostgreSQL/MySQL) để ghi nhận thêm khóa ngoại và các cột được bổ sung qua ADD [COLUMN].
     * Cách làm:
     * 1. Bắt mọi câu lệnh ALTER TABLE [ONLY] ten_bang...;.
     * 2. Đảm bảo nút bảng tồn tại và nối cạnh 'sql-ddl' (ALTER TABLE...) từ tệp.sql sang bảng.
     * 3. Quét các mệnh đề FOREIGN KEY (...) REFERENCES... trong thân ALTER TABLE để đưa vào thông tin cần.
     * 4. Quét các mệnh đề ADD [COLUMN] [IF NOT EXISTS] ten_cot kieu_du_lieu (loại bỏ các từ khóa như ADD CONSTRAINT/ADD PRIMARY/ADD INDEX), kiểm tra REFERENCES nội dòng và thêm cột vào bảng nếu chưa tồn tại.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Đọc các bảng xem và phần dữ liệu mẫu trong tệp SQL.
     * Cách làm:
     * 1. Tìm lệnh tạo bảng xem hoặc thao tác với dữ liệu mẫu.
     * 2. Nhận biết bảng đích và các bảng được dùng đến.
     * 3. Ghi liên hệ để sơ đồ cho biết dữ liệu đi qua những bảng nào.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Sql/SqlParserUtils.php: đọc từng phần câu lệnh SQL mà không nhầm dấu ngăn cách nằm trong ngoặc hoặc chuỗi chữ.
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Nối quan hệ giữa các bảng sau khi đã đọc hết tệp dữ liệu.
     * Cách làm:
     * 1. Đọc những quan hệ đã ghi nhận trong các bước trước.
     * 2. Gắn cột nguồn với bảng hoặc cột được tham chiếu.
     * 3. Thêm các đường nối giữa bảng gốc và bảng xem vào sơ đồ.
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
