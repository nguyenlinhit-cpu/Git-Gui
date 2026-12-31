<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "danh bạ tra cứu đích đến" (resolver) của dự án.
 * Khi `ExtractReferencesService` tìm thấy một chuỗi tham chiếu trong code — ví
 * dụ `../utils/helper`, `App\DataAccess\GitRepository`, hay `/api/status` — thì
 * đó mới chỉ là một "địa chỉ viết tay". File này sẽ lập chỉ mục toàn bộ các
 * file, class PHP và định nghĩa route `/api/...` của dự án, rồi tra cứu xem
 * chuỗi tham chiếu đó thực sự trỏ tới file thật nào trong dự án.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: `AnalyzeCodebaseService::resolveCodeDependencies()`.
 * - Gọi tới:
 *   + `PathUtils::basename()`, `PathUtils::dirname()`, `PathUtils::normalizePath()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Trong `__construct()`, duyệt toàn bộ danh sách file để dựng 6 bảng tra cứu nhanh:
 *         đường dẫn chính xác, đường dẫn chữ thường, tên file (basename), tên đầy đủ class PHP (FQCN),
 *         tên ngắn class PHP và bảng route `/api/...` định nghĩa trong PHP.
 * Bước 2: Khi nhận yêu cầu `resolve($sourcePath, $ref)`, tùy loại tham chiếu:
 *         - `'route'`: Tra trực tiếp trong bảng route PHP.
 *         - `'symbol'`: Khớp FQCN -> khớp theo chuẩn PSR-4 -> khớp tên class ngắn (ưu tiên cùng thư mục/cùng nhánh).
 *         - `'path'`: Thử đường dẫn tương đối -> từ gốc dự án -> thử thêm tiền tố phổ biến (`public/`, `src/`, `app/`...) -> khớp hậu tố đường dẫn -> khớp tên file duy nhất.
 * ============================================================================
 */

namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;

// Resolves file paths, PHP PSR-4 symbols, and PHP API routes to project files.
final class ResolveReferenceService
{
    private const PATH_EXTENSIONS = ['.js', '.ts', '.jsx', '.tsx', '.mjs', '.php', '.css', '.scss', '.html', '.json'];
    private const PARTIAL_EXTENSIONS = ['', '.scss', '.sass', '.css'];
    private const INDEX_FILES = ['index.js', 'index.ts', 'index.php', 'index.html', 'index.css'];
    private const COMMON_PREFIXES = ['public', 'src', 'app', 'web', 'www', 'assets'];

    /** @var array<string, true> */
    private array $pathSet = [];

    /** @var array<string, string> */
    private array $lowerPathMap = [];

    /** @var array<string, list<string>> */
    private array $byBasename = [];

    /** @var array<string, string> */
    private array $byPhpFqcn = [];

    /** @var array<string, list<string>> */
    private array $byPhpClass = [];

    /** @var array<string, array{path: string, handler: ?string}> */
    private array $byPhpRoute = [];

    /**
     * Chức năng: Khởi tạo bộ tra cứu và lập sẵn các bảng chỉ mục đường dẫn, tên file, class/namespace PHP và route API cho toàn bộ file trong dự án.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $files (danh sách file đã chuẩn hóa gồm `path`, `lang`, `content`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo đối tượng).
     * Gọi đến đâu: PathUtils::basename(), $this->indexPhpFile().
     * Cách hoạt động:
     * - Bước 1: Duyệt từng file, ghi nhận đường dẫn chuẩn vào `$pathSet`, bản chữ thường vào `$lowerPathMap` (hỗ trợ hệ thống không phân biệt hoa thường), và gom theo tên file vào `$byBasename`.
     * - Bước 2: Nếu là file PHP có nội dung, gọi `indexPhpFile()` để quét namespace, class/interface/trait/enum và định nghĩa route `/api/...`.
     *
     * @param list<array{path: string, lang?: string, content?: string}> $files
     */
    public function __construct(array $files)
    {
        foreach ($files as $f) {
            $path = (string) ($f['path'] ?? '');
            if ($path === '') {
                continue;
            }
            $this->pathSet[$path] = true;
            $this->lowerPathMap[strtolower($path)] = $path;

            $base = strtolower(PathUtils::basename($path));
            $this->byBasename[$base][] = $path;

            $content = (string) ($f['content'] ?? '');
            if (($f['lang'] ?? '') === 'php' && $content !== '') {
                $this->indexPhpFile($path, $content);
            }
        }
    }

    /**
     * Chức năng: Tìm file đích (hoặc thông tin file + hàm xử lý route) trong dự án tương ứng với một tham chiếu xuất phát từ `$sourcePath`.
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $sourcePath: Đường dẫn của file nguồn chứa lời gọi/import.
     *   + $ref: Mảng gồm `'kind'` (`'route'`, `'symbol'`, hoặc `'path'`) và `'raw'` (chuỗi đích đã làm sạch).
     * - Đầu ra:
     *   + Mảng `['path' => ..., 'handler' => ...]` nếu khớp `'route'`.
     *   + Chuỗi đường dẫn file đích nếu khớp `'symbol'` hoặc `'path'`.
     *   + `null` nếu không tìm thấy file nào phù hợp trong dự án.
     * Gọi đến đâu: $this->resolvePhpSymbol(), PathUtils::dirname(), $this->tryCandidates(), PathUtils::normalizePath(), PathUtils::basename().
     * Cách hoạt động:
     * - Bước 1: Nếu `kind === 'route'` -> chuẩn hóa chữ thường, bỏ dấu `/` cuối rồi tra trong `$this->byPhpRoute`.
     * - Bước 2: Nếu `kind === 'symbol'` -> giao cho `resolvePhpSymbol()`.
     * - Bước 3: Với `kind === 'path'`, thử lần lượt theo thứ tự ưu tiên từ chính xác nhất đến dự phòng:
     *   (a) Đường dẫn tương đối so với thư mục chứa file nguồn (nếu không bắt đầu bằng `/`).
     *   (b) Đường dẫn tính từ thư mục gốc dự án.
     *   (c) Thử ghép thêm các thư mục gốc web phổ biến (`public/`, `src/`, `app/`, `web/`, `www/`, `assets/`).
     *   (d) Tìm file có hậu tố đường dẫn kết thúc trùng khớp (`/$normRaw`).
     *   (e) Nếu chỉ có duy nhất 1 file trong cả dự án trùng đúng tên file (`basename`), chọn luôn file đó.
     *
     * @param array{kind: string, raw: string} $ref
     * @return array{path: string, handler: ?string}|string|null
     */
    public function resolve(string $sourcePath, array $ref): array|string|null
    {
        $kind = $ref['kind'];
        $raw = $ref['raw'];

        if ($kind === 'route') {
            $key = rtrim(strtolower($raw), '/');
            return $this->byPhpRoute[$key] ?? null;
        }

        if ($kind === 'symbol') {
            return $this->resolvePhpSymbol($sourcePath, $raw);
        }

        // Thử 1: Tìm theo đường dẫn tương đối tính từ thư mục của file nguồn (ví dụ ./utils.js, ../css/main.css)
        $srcDir = PathUtils::dirname($sourcePath);
        if (!str_starts_with($raw, '/')) {
            $rel = $this->tryCandidates($srcDir !== '' ? "{$srcDir}/{$raw}" : $raw);
            if ($rel !== null) {
                return $rel;
            }
        }

        // Thử 2: Tìm tính từ thư mục gốc dự án
        $trimmedRoot = ltrim($raw, '/');
        $fromRoot = $this->tryCandidates($trimmedRoot);
        if ($fromRoot !== null) {
            return $fromRoot;
        }

        // Thử 3: Ghép thêm các thư mục gốc phổ biến của ứng dụng web (public/, src/, app/, assets/...)
        foreach (self::COMMON_PREFIXES as $prefix) {
            $prefixed = $this->tryCandidates("{$prefix}/{$trimmedRoot}");
            if ($prefixed !== null) {
                return $prefixed;
            }
        }

        // Thử 4 (dự phòng): Khớp theo phần đuôi đường dẫn hoặc tên file nếu là duy nhất trong dự án
        $normRaw = strtolower(PathUtils::normalizePath($raw));
        if ($normRaw !== '') {
            $suffix = '/' . $normRaw;
            foreach ($this->pathSet as $p => $_) {
                if (str_ends_with(strtolower($p), $suffix)) {
                    return $p;
                }
            }
            $bMatches = $this->byBasename[PathUtils::basename($normRaw)] ?? [];
            if (count($bMatches) === 1) {
                return $bMatches[0];
            }
        }

        return null;
    }

    /**
     * Chức năng: Đọc một file PHP để lập chỉ mục các class/interface/trait/enum (theo cả tên đầy đủ có namespace lẫn tên ngắn) và các định nghĩa route API (`/api/...`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $path (đường dẫn file PHP), $content (nội dung mã PHP).
     * - Đầu ra: Không trả về giá trị; ghi chỉ mục vào `$this->byPhpFqcn`, `$this->byPhpClass` và `$this->byPhpRoute`.
     * Gọi đến đâu: PathUtils::basename(), hàm PHP `preg_match()`, `preg_match_all()`.
     * Cách hoạt động:
     * - Bước 1: Tìm khai báo `namespace ...;` của file (nếu có).
     * - Bước 2: Tìm mọi khai báo `class`, `interface`, `trait`, `enum`, ghép với namespace để lưu vào `$byPhpFqcn` và lưu tên ngắn vào `$byPhpClass`.
     * - Bước 3: Lấy luôn tên file không đuôi `.php` (stem) bổ sung vào `$byPhpClass` theo chuẩn PSR-4.
     * - Bước 4: Quét 2 kiểu khai báo route PHP phổ biến: bảng ánh xạ `'/api/...' => 'handler'` và rẽ nhánh `case '/api/...'` / `=== '/api/...'` để lưu vào `$byPhpRoute`.
     */
    private function indexPhpFile(string $path, string $content): void
    {
        $namespace = preg_match('/^\s*namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $content, $nsMatch)
            ? $nsMatch[1]
            : '';

        if (preg_match_all('/\b(?:class|interface|trait|enum)\s+([A-Za-z_][A-Za-z0-9_]*)/', $content, $classMatches)) {
            foreach ($classMatches[1] as $cls) {
                $fqcn = strtolower($namespace !== '' ? "{$namespace}\\{$cls}" : $cls);
                $this->byPhpFqcn[$fqcn] = $path;
                $clsLower = strtolower($cls);
                $this->byPhpClass[$clsLower][] = $path;
            }
        }

        // Bổ sung tên file gốc (bỏ .php) làm khóa dự phòng cho các file tuân thủ chuẩn đặt tên PSR-4
        $stem = strtolower((string) preg_replace('/\.php$/i', '', PathUtils::basename($path)));
        if (!isset($this->byPhpClass[$stem]) || !in_array($path, $this->byPhpClass[$stem], true)) {
            $this->byPhpClass[$stem][] = $path;
        }

        // PHP route definitions: '/api/status' => 'status' or case '/api/status':
        if (preg_match_all('/[\'"](\/api\/[A-Za-z0-9_\/-]+)[\'"]\s*=>\s*[\'"]([A-Za-z0-9_@:\\\\-]+)[\'"]/', $content, $routeMatches, PREG_SET_ORDER)) {
            foreach ($routeMatches as $m) {
                $routeKey = rtrim(strtolower($m[1]), '/');
                if (!isset($this->byPhpRoute[$routeKey])) {
                    $this->byPhpRoute[$routeKey] = ['path' => $path, 'handler' => $m[2]];
                }
            }
        }
        if (preg_match_all('/(?:case|===|==)\s*[\'"](\/api\/[A-Za-z0-9_\/-]+)[\'"]/', $content, $caseMatches, PREG_SET_ORDER)) {
            foreach ($caseMatches as $m) {
                $routeKey = rtrim(strtolower($m[1]), '/');
                if (!isset($this->byPhpRoute[$routeKey])) {
                    $this->byPhpRoute[$routeKey] = ['path' => $path, 'handler' => null];
                }
            }
        }
    }

    /**
     * Chức năng: Giải quyết tên một class/namespace PHP (ví dụ `App\DataAccess\GitRepository` hoặc `Container`) thành đường dẫn file PHP thực tế chứa nó.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $sourcePath (đường dẫn file gọi — dùng để ưu tiên file gần nhất nếu trùng tên class), $raw (tên class/FQCN).
     * - Đầu ra: Chuỗi đường dẫn file PHP tương ứng, hoặc `null` nếu không tìm thấy (ví dụ class có sẵn của PHP như `RuntimeException`).
     * Gọi đến đâu: PathUtils::dirname(), hàm PHP `ltrim()`, `str_replace()`, `explode()`.
     * Cách hoạt động:
     * - Bước 1: Bỏ dấu `\` ở đầu (nếu có), tra chính xác tên đầy đủ (FQCN) trong `$this->byPhpFqcn`.
     * - Bước 2: Nếu chưa thấy, đổi `\` thành `/` kèm đuôi `.php` (kiểu PSR-4, ví dụ `DataAccess/GitRepository.php`) rồi tìm file có đường dẫn khớp đuôi tương ứng.
     * - Bước 3: Nếu vẫn chưa thấy, tách tên class ngắn cuối cùng và tra trong `$this->byPhpClass`:
     *   + Nếu có đúng 1 file -> trả về luôn.
     *   + Nếu có nhiều file trùng tên class -> ưu tiên file cùng thư mục với `$sourcePath`, tiếp theo là cùng thư mục gốc cấp 1, cuối cùng mới lấy file đầu tiên.
     */
    private function resolvePhpSymbol(string $sourcePath, string $raw): ?string
    {
        $normSym = ltrim($raw, '\\');
        $lowerSym = strtolower($normSym);
        // Ưu tiên 1: Khớp chính xác tên đầy đủ kèm namespace (FQCN)
        if (isset($this->byPhpFqcn[$lowerSym])) {
            return $this->byPhpFqcn[$lowerSym];
        }

        // Ưu tiên 2: Ánh xạ namespace sang đường dẫn thư mục theo quy ước PSR-4 (Foo\Bar -> Foo/Bar.php)
        $lowerSlash = strtolower(str_replace('\\', '/', $normSym) . '.php');
        foreach ($this->pathSet as $p => $_) {
            $lowerP = strtolower($p);
            if ($lowerP === $lowerSlash || str_ends_with($lowerP, '/' . $lowerSlash)) {
                return $p;
            }
        }

        // Ưu tiên 3: Khớp theo tên class ngắn; nếu nhiều file trùng tên thì chọn file nằm gần file nguồn nhất
        $parts = explode('\\', $normSym);
        $shortName = strtolower(end($parts) ?: '');
        $matches = $this->byPhpClass[$shortName] ?? [];
        if (count($matches) === 1) {
            return $matches[0];
        }
        if (count($matches) > 1) {
            $srcDir = PathUtils::dirname($sourcePath);
            foreach ($matches as $m) {
                if (PathUtils::dirname($m) === $srcDir) {
                    return $m;
                }
            }
            $srcTop = explode('/', $sourcePath, 2)[0];
            foreach ($matches as $m) {
                if (explode('/', $m, 2)[0] === $srcTop) {
                    return $m;
                }
            }
            return $matches[0];
        }

        return null;
    }

    /**
     * Chức năng: Thử khớp một đường dẫn ứng viên với các file có thật trong dự án, tự động thử thêm các phần mở rộng phổ biến (`.js`, `.ts`, `.php`, `.css`...), quy ước SCSS partial (`_file.scss`), và file `index.*` trong thư mục.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $basePath (đường dẫn ứng viên chưa cần đầy đủ đuôi file).
     * - Đầu ra: Đường dẫn chính xác của file khớp trong dự án, hoặc `null` nếu không khớp ứng viên nào.
     * Gọi đến đâu: PathUtils::normalizePath(), PathUtils::dirname(), PathUtils::basename(), các hằng số `PATH_EXTENSIONS`, `PARTIAL_EXTENSIONS`, `INDEX_FILES`.
     * Cách hoạt động:
     * - Bước 1: Chuẩn hóa `$basePath`; kiểm tra khớp chính xác (có và không phân biệt hoa thường).
     * - Bước 2: Thử ghép lần lượt các đuôi file phổ biến trong `PATH_EXTENSIONS` (ví dụ `import './utils'` -> `utils.js` hoặc `utils.ts`).
     * - Bước 3: Thử quy ước file partial của Sass/SCSS có dấu gạch dưới `_` ở đầu tên (ví dụ `@import 'tokens'` -> `_tokens.scss`).
     * - Bước 4: Thử coi `$basePath` là thư mục chứa file `index.js`, `index.ts`, `index.php`, `index.html`, `index.css`.
     */
    private function tryCandidates(string $basePath): ?string
    {
        $clean = PathUtils::normalizePath($basePath);
        if ($clean === '') {
            return null;
        }
        if (isset($this->pathSet[$clean])) {
            return $clean;
        }
        $lowerClean = strtolower($clean);
        if (isset($this->lowerPathMap[$lowerClean])) {
            return $this->lowerPathMap[$lowerClean];
        }

        // Thử ghép thêm các phần mở rộng quen thuộc khi code import không ghi đuôi file
        foreach (self::PATH_EXTENSIONS as $ext) {
            $cand = $clean . $ext;
            if (isset($this->pathSet[$cand])) {
                return $cand;
            }
            $lowerCand = strtolower($cand);
            if (isset($this->lowerPathMap[$lowerCand])) {
                return $this->lowerPathMap[$lowerCand];
            }
        }

        // Thử quy ước SCSS/Sass partial có dấu '_' ở đầu tên file (ví dụ _variables.scss)
        $dir = PathUtils::dirname($clean);
        $base = PathUtils::basename($clean);
        foreach (self::PARTIAL_EXTENSIONS as $ext) {
            $partial = PathUtils::normalizePath(($dir !== '' ? $dir . '/' : '') . '_' . $base . $ext);
            if (isset($this->pathSet[$partial])) {
                return $partial;
            }
        }

        // Thử tìm file index mặc định bên trong thư mục (ví dụ import './components' -> components/index.js)
        foreach (self::INDEX_FILES as $idx) {
            $cand = PathUtils::normalizePath("{$clean}/{$idx}");
            if (isset($this->pathSet[$cand])) {
                return $cand;
            }
        }

        return null;
    }
}
