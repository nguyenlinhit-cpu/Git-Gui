<?php
/**
 * Làm gì: Tính tỷ lệ ngôn ngữ của kho GitHub, theo đúng nhánh người dùng đang xem.
 * Dùng đến:
 * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
 * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
 */


declare(strict_types=1);

namespace App\GitHub\Repository\DataAccess;

use App\GitHub\GitHubException;
use App\GitHub\Repository\RepositoryInput;

final class ReadLanguageStatistics
{
    private static ?array $languageCatalogCache = null;

    /**
     * Làm gì: Chuẩn bị nơi đọc GitHub và giữ thông tin đăng nhập cần.
     */
    public function __construct(private readonly RepositoryGateway $gateway)
    {
    }

    /**
     * Làm gì: Tính tỷ lệ ngôn ngữ theo nhánh đang được xem.
     * Cách làm:
     * 1. Với nhánh khác nhánh mặc định, thử tính từ danh sách tệp của đúng bản lưu.
     * 2. Nếu chưa tính được thì đọc thống kê ngôn ngữ do GitHub cung cấp.
     * 3. Bỏ số liệu không hợp lệ rồi tính tỷ lệ, thứ tự và màu hiển thị.
     * Dùng đến:
     * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
     */
    public function run(
        string $token,
        string $owner,
        string $repo,
        string $activeBranch,
        string $defaultBranch,
        ?string $commitSha = null,
    ): array {
        if ($activeBranch !== $defaultBranch) {
            $treeLangs = $this->fetchLanguagesFromTree($token, $owner, $repo, $commitSha ?? $activeBranch);
            if ($treeLangs !== null) {
                return $treeLangs;
            }
        }

        try {
            $raw = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}/languages");
        } catch (GitHubException) {
            return [];
        }
        if (array_is_list($raw) || $raw === []) {
            return [];
        }

        $clean = [];
        foreach ($raw as $lang => $bytes) {
            if (is_string($lang) && is_numeric($bytes) && (int) $bytes > 0) {
                $clean[$lang] = (int) $bytes;
            }
        }

        return self::formatLanguageStats($clean);
    }

    /**
     * Làm gì: Ước lượng tỷ lệ ngôn ngữ từ kích thước các tệp trong nhánh.
     * Cách làm:
     * 1. Đọc toàn bộ cây tệp của bản lưu hoặc nhánh được chọn.
     * 2. Bỏ thư mục, tệp không có kích thước và phần thư viện hoặc mã đã nén gọn.
     * 3. Nhận biết ngôn ngữ theo tên tệp, cộng kích thước và tính tỷ lệ.
     * Dùng đến:
     * - backend/src/GitHub/Repository/RepositoryInput.php: kiểm tra tên kho, nhánh, đường dẫn và tạo tên thư mục phù hợp trên máy.
     * - backend/src/GitHub/Repository/DataAccess/RepositoryGateway.php: chọn cách đọc GitHub bằng chương trình gh hoặc bằng kết nối trực tiếp đã đăng nhập.
     */
    private function fetchLanguagesFromTree(string $token, string $owner, string $repo, string $treeRef): ?array
    {
        try {
            $data = $this->gateway->apiGet($token, "repos/{$owner}/{$repo}/git/trees/" . RepositoryInput::encodeRepoPath($treeRef) . '?recursive=1');
        } catch (GitHubException) {
            return null;
        }
        $tree = $data['tree'] ?? null;
        if (!is_array($tree) || !array_is_list($tree)) {
            return null;
        }

        $bytesByLang = [];
        foreach ($tree as $node) {
            // Chỉ tính các nút kiểu 'blob' (tệp thật), bỏ qua 'tree' (thư mục) và 'commit' (submodule).
            if (!is_array($node) || ($node['type'] ?? null) !== 'blob') {
                continue;
            }
            $path = is_string($node['path'] ?? null) ? $node['path'] : '';
            $size = isset($node['size']) && is_numeric($node['size']) ? (int) $node['size'] : 0;
            if ($path === '' || $size <= 0 || self::isVendoredOrMinified($path)) {
                continue;
            }
            $lang = self::detectLanguageFromPath($path);
            if ($lang === null) {
                continue;
            }
            $bytesByLang[$lang] = ($bytesByLang[$lang] ?? 0) + $size;
        }

        return self::formatLanguageStats($bytesByLang);
    }

    /**
     * Làm gì: Nhận biết thư viện hoặc mã đã nén gọn để không làm lệch thống kê ngôn ngữ.
     * Cách làm:
     * 1. Đưa đường dẫn về cùng cách viết để so sánh.
     * 2. Kiểm tra đuôi tệp nén gọn và các thư mục thư viện hoặc kết quả build.
     */
    private static function isVendoredOrMinified(string $path): bool
    {
        $lower = strtolower(str_replace('\\', '/', $path));
        if (str_ends_with($lower, '.min.js') || str_ends_with($lower, '.min.css')) {
            return true;
        }
        foreach (['vendor/', 'node_modules/', 'bower_components/', 'dist/', 'target/'] as $ignored) {
            if (str_starts_with($lower, $ignored) || str_contains($lower, '/' . $ignored)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Làm gì: Tìm ngôn ngữ lập trình phù hợp với tên một tệp.
     * Cách làm:
     * 1. Đọc danh sách tên và đuôi tệp đã biết.
     * 2. Ưu tiên tên đặc biệt, sau đó thử đuôi ghép và đuôi thông thường.
     */
    private static function detectLanguageFromPath(string $path): ?string
    {
        $catalog = self::languageCatalog();
        $base = strtolower(basename($path));
        if ($base === '') {
            return null;
        }

        if (isset($catalog['filenames'][$base])) {
            return $catalog['filenames'][$base];
        }
        if (str_starts_with($base, 'dockerfile.')) {
            return 'Dockerfile';
        }
        if (str_starts_with($base, 'makefile.')) {
            return 'Makefile';
        }

        // Kiểm tra phần mở rộng kép trước (ví dụ: .blade.php, .zig.zon, .rs.in)
        $offset = strpos($base, '.');
        while ($offset !== false) {
            $suffix = substr($base, $offset + 1);
            if (str_contains($suffix, '.') && isset($catalog['compoundExtensions'][$suffix])) {
                return $catalog['compoundExtensions'][$suffix];
            }
            $offset = strpos($base, '.', $offset + 1);
        }

        $dot = strrpos($base, '.');
        if ($dot === false) {
            return null;
        }
        $ext = substr($base, $dot + 1);

        return $catalog['extensions'][$ext] ?? null;
    }

    /**
     * Làm gì: Đọc danh sách tên tệp, đuôi tệp và màu ngôn ngữ từ dữ liệu đi kèm.
     * Cách làm:
     * 1. Dùng lại kết quả nếu đã đọc trong lần xử lý này.
     * 2. Đọc tệp dữ liệu và kiểm tra các nhóm thông tin cần thiết.
     * 3. Ghi nhớ kết quả hợp lệ, hoặc danh sách trống nếu dữ liệu không dùng được.
     */
    private static function languageCatalog(): array
    {
        if (self::$languageCatalogCache !== null) {
            return self::$languageCatalogCache;
        }

        $empty = ['colors' => [], 'filenames' => [], 'compoundExtensions' => [], 'extensions' => []];
        $path = dirname(__DIR__) . '/github-languages.json';
        $raw = is_file($path) ? @file_get_contents($path) : false;
        if (!is_string($raw) || $raw === '') {
            return self::$languageCatalogCache = $empty;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::$languageCatalogCache = $empty;
        }

        self::$languageCatalogCache = [
            'colors' => is_array($decoded['colors'] ?? null) ? $decoded['colors'] : [],
            'filenames' => is_array($decoded['filenames'] ?? null) ? $decoded['filenames'] : [],
            'compoundExtensions' => is_array($decoded['compoundExtensions'] ?? null) ? $decoded['compoundExtensions'] : [],
            'extensions' => is_array($decoded['extensions'] ?? null) ? $decoded['extensions'] : [],
        ];

        return self::$languageCatalogCache;
    }

    /**
     * Làm gì: Đổi tổng kích thước theo ngôn ngữ thành tỷ lệ và màu để hiển thị.
     * Cách làm:
     * 1. Cộng kích thước và bỏ trường hợp tổng bằng không.
     * 2. Xếp ngôn ngữ theo kích thước giảm dần.
     * 3. Tính tỷ lệ phần trăm và chọn màu tương ứng.
     */
    private static function formatLanguageStats(array $bytesByLang): array
    {
        $total = array_sum($bytesByLang);
        if ($total <= 0) {
            return [];
        }
        arsort($bytesByLang);
        $colors = self::languageCatalog()['colors'];

        $list = [];
        foreach ($bytesByLang as $lang => $bytes) {
            $pct = round(($bytes / $total) * 100, 1);
            $list[] = [
                'name' => $lang,
                'bytes' => $bytes,
                'percent' => $pct > 0.0 ? $pct : 0.1,
                'color' => $colors[$lang] ?? null,
            ];
        }

        return $list;
    }
}
