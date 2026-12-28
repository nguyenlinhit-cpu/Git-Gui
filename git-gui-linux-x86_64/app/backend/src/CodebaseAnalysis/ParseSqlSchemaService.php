<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Parses MySQL & PostgreSQL .sql files into DB table/view nodes, columns, PKs, and FK edges.
final class ParseSqlSchemaService
{
    /**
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

        $this->wireRelations($pendingFks, $pendingViewDeps, $dbTableMap, $ensureDbTableNode, $addDepRef);
    }

    /**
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
            $openParenIdx = $m[0][1] + strlen($m[0][0]) - 1;
            $this->parseCreateTableBody($dbTableMap[$tblKey], $text, $openParenIdx, $sqlPath, $pendingFks);
        }
    }

    /**
     * @param array<string, mixed> $tbl
     * @param list<array<string, mixed>> $pendingFks
     */
    private function parseCreateTableBody(array &$tbl, string $text, int $openParen, string $sqlPath, array &$pendingFks): void
    {
        $paren = SqlParserUtils::extractBalancedParens($text, $openParen);
        if ($paren === null) {
            return;
        }

        foreach (SqlParserUtils::splitTopLevelCommas($paren['body']) as $item) {
            $lineStr = trim($item['text']);
            if ($lineStr === '') {
                continue;
            }
            $absLine = PathUtils::lineAt($text, $openParen + 1 + $item['offset']);

            if (preg_match('/^(?:CONSTRAINT\s+\S+\s+)?PRIMARY\s+KEY\s*\(([^)]+)\)/i', $lineStr, $pkTbl)) {
                foreach (explode(',', $pkTbl[1]) as $c) {
                    $cn = SqlParserUtils::cleanSqlIdent($c);
                    if ($cn !== '' && !in_array($cn, $tbl['primaryKeys'], true)) {
                        $tbl['primaryKeys'][] = $cn;
                    }
                }
                continue;
            }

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

            if (preg_match('/^(?:CONSTRAINT|UNIQUE|CHECK|KEY|INDEX|FULLTEXT|SPATIAL)\b/i', $lineStr) === 1) {
                continue;
            }

            if (!preg_match('/^(' . SqlParserUtils::SQL_IDENT_PART . ')\s+([A-Za-z][A-Za-z0-9_\s()]*)/i', $lineStr, $colM)) {
                continue;
            }
            $colName = SqlParserUtils::cleanSqlIdent($colM[1]);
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

            $addColPattern = '/ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?(' . SqlParserUtils::SQL_IDENT_PART . ')\s+([A-Za-z][A-Za-z0-9_(),\s]*?)(?=,\s*ADD\b|;|$)/i';
            if (preg_match_all($addColPattern, $body, $colMatches, PREG_SET_ORDER)) {
                foreach ($colMatches as $cm) {
                    $colName = SqlParserUtils::cleanSqlIdent($cm[1]);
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
            if (!isset($dbTableMap[$refKey])) {
                $createdKey = $ensureDbTableNode((string) $fk['refTable'], ['dialect' => $dbTableMap[$srcKey]['dialect'] ?? 'SQL']);
                if ($createdKey === null) {
                    continue;
                }
                $refKey = $createdKey;
            }
            if ($dbTableMap[$srcKey]['id'] === $dbTableMap[$refKey]['id']) {
                continue;
            }

            $tgtName = (string) $dbTableMap[$refKey]['name'];
            $fkCol = (string) $fk['col'];
            $refCol = (string) $fk['refCol'];
            $fkLabel = $refCol !== '' ? "{$fkCol} → {$tgtName}.{$refCol}" : "{$fkCol} → {$tgtName}";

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
