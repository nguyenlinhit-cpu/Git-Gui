<?php
/**
 * Làm gì: Tìm tệp trong dự án tương ứng với đường dẫn hoặc tên được gọi trong mã nguồn.
 * Dùng đến:
 * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
 */


declare(strict_types=1);



namespace App\CodeAnalysis\References;

use App\CodeAnalysis\Paths\PathUtils;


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
     * Làm gì: Chuẩn bị các phần hỗ trợ để tìm tệp trong dự án tương ứng với đường dẫn hoặc tên được gọi trong mã nguồn.
     * Cách làm:
     * 1. Nhận và giữ những thông tin hoặc phần hỗ trợ được nơi gọi cung cấp.
     * 2. Chuẩn bị trạng thái ban đầu để các lần xử lý sau dùng chung.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Tìm tệp thật mà một đường dẫn hoặc lời gọi đang trỏ tới.
     * Cách làm:
     * 1. Làm sạch tên cần tìm và xem loại lời.
     * 2. Thử tên phần xử lý, địa chỉ gọi và vị trí tương đối với tệp nguồn.
     * 3. Chọn tệp tìm được hoặc ghi nhận chưa xác định được nơi đến.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Ghi nhớ tên phần xử lý và địa chỉ gọi do một tệp PHP khai báo.
     * Cách làm:
     * 1. Đọc nhóm tên và những phần xử lý được khai báo trong tệp.
     * 2. Ghi cả tên đầy đủ lẫn tên ngắn để tra cứu.
     * 3. Đọc các địa chỉ gọi được khai báo và gắn với tệp xử lý.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Tìm tệp PHP chứa tên phần xử lý đang được.
     * Cách làm:
     * 1. Ưu tiên tên đầy đủ đã biết.
     * 2. Nếu chưa có thì thử tên ngắn và vị trí theo cấu trúc thư mục của dự án.
     * 3. Chỉ chọn khi tìm thấy tệp phù hợp.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
     * Làm gì: Thử những cách viết đường dẫn thường gặp để tìm tệp thật.
     * Cách làm:
     * 1. Thử đúng đường dẫn được cung cấp trước.
     * 2. Thử thêm đuôi tệp hoặc tên tệp mặc định trong thư mục.
     * 3. Chọn vị trí có thật, không tự tạo tệp mới.
     * Dùng đến:
     * - backend/src/CodeAnalysis/Paths/PathUtils.php: làm sạch đường dẫn, nhận biết loại tệp và giữ đúng vị trí dòng khi đọc mã nguồn.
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
