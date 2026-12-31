<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "dự án mẫu dựng sẵn" (built-in demo) cho màn hình phân tích
 * kiến trúc mã nguồn (Codebase Constellation). Khi người dùng vừa mở giao diện
 * phân tích mà chưa chọn thư mục thật nào trên máy, ứng dụng sẽ lấy bộ mã nguồn
 * giả lập này (gồm đầy đủ PHP, JS, HTML, CSS, gọi API ngoài, gọi API nội bộ,
 * schema PostgreSQL có khóa ngoại và câu truy vấn SQL) để vẽ ngay một sơ đồ mẫu
 * sinh động giúp người dùng thấy rõ toàn bộ sức mạnh của công cụ.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: API / Controller phân tích mã nguồn khi người dùng yêu cầu tải
 *   dự án mẫu (demo) hoặc khởi động trang xem trước, sau đó truyền kết quả sang
 *   `AnalyzeCodebaseService::analyze()`.
 * - Gọi tới: Không gọi dịch vụ hay file bên ngoài nào; chỉ trả về mảng tĩnh các
 *   file mẫu định nghĩa sẵn trong bộ nhớ.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Hàm duy nhất `getFiles()` trả về danh sách ~40 file mẫu thuộc nhiều
 *         tầng kiến trúc (presentation, infrastructure, data_access, utility,
 *         assets/js, assets/css, testing).
 * Bước 2: `AnalyzeCodebaseService` sẽ phân tích danh sách này như một dự án thật
 *         để tạo ra sơ đồ chòm sao hoàn chỉnh ngay lập tức.
 * ============================================================================
 */

namespace App\CodeAnalysis\Demo;

// Built-in multi-language demo codebase (PHP, JS, HTML, CSS, APIs, PostgreSQL) for instant startup preview.
final class GetDemoCodebaseService
{
    /**
     * Chức năng: Trả về danh sách các file mã nguồn mẫu đa ngôn ngữ (PHP, HTML, JS, CSS, SQL, Bash) mô phỏng một dự án web hoàn chỉnh.
     * Đầu vào / Đầu ra:
     * - Đầu vào: Không có tham số.
     * - Đầu ra: Mảng tuần tự các phần tử `['path' => ..., 'content' => ...]` đúng định dạng đầu vào mà `AnalyzeCodebaseService::analyze()` yêu cầu.
     * Gọi đến đâu: Không gọi hàm hay lớp nào khác; trả về trực tiếp dữ liệu mẫu khai báo sẵn.
     * Cách hoạt động:
     * - Bước 1: Trả về mảng cố định gồm các nhóm file mẫu:
     *   + File PHP (`app.php`, `infrastructure/`, `presentation/`, `data_access/`, `utility/`, `testing/`): có `require_once`, `use`, `curl_init`, `pg_query`.
     *   + File SQL (`data_access/schema.sql`): định nghĩa bảng PostgreSQL `repositories` và `audit_logs` có khóa ngoại `REFERENCES`.
     *   + File HTML (`presentation/views/`): liên kết tới CSS và module JS.
     *   + File JS (`assets/js/`): có `import`, `fetch` gọi endpoint PHP nội bộ và webhook Slack bên ngoài.
     *   + File CSS (`assets/css/`): có `@import` giữa các file giao diện.
     *
     * @return list<array{path: string, content: string}>
     */
    public function getFiles(): array
    {
        return [
            [
                'path' => 'app.php',
                'content' => "<?php\nrequire_once __DIR__ . '/../../CodebaseAnalysis/presentation/router.php';\nrequire_once __DIR__ . '/../../CodebaseAnalysis/infrastructure/Container.php';\nuse App\\DataAccess\\GitRepository;\n\$container = new Container();\n",
            ],
            [
                'path' => 'infrastructure/Container.php',
                'content' => "<?php\nnamespace App\\Infrastructure;\nuse App\\DataAccess\\GitRepository;\nuse App\\Utility\\Git\\GitRunner;\nclass Container {}\n",
            ],
            ['path' => 'infrastructure/Config.php', 'content' => "<?php\nnamespace App\\Infrastructure;\nclass Config {}\n"],
            [
                'path' => 'presentation/router.php',
                'content' => "<?php\nnamespace App\\Presentation;\nuse App\\Presentation\\Api\\ApiController;\nuse App\\Presentation\\Http\\Request;\nuse App\\Presentation\\Http\\JsonResponse;\nuse App\\Presentation\\Http\\HttpException;\nuse App\\Presentation\\Desktop\\DesktopBridge;\nrequire_once __DIR__ . '/../../CodebaseAnalysis/views/index.html';\n",
            ],
            [
                'path' => 'presentation/api/ApiController.php',
                'content' => "<?php\nnamespace App\\Presentation\\Api;\nuse App\\Presentation\\Http\\Request;\nuse App\\Presentation\\Http\\JsonResponse;\nuse App\\DataAccess\\InitializeRepository;\nuse App\\DataAccess\\CompareChanges;\nuse App\\DataAccess\\ReadLineAuthors;\nclass ApiController {}\n",
            ],
            [
                'path' => 'presentation/api/StatusEndpoint.php',
                'content' => "<?php\nnamespace App\\Presentation\\Api;\nuse App\\Presentation\\Http\\JsonResponse;\nuse App\\Utility\\Models\\StatusResult;\nclass StatusEndpoint {}\n",
            ],
            [
                'path' => 'presentation/api/DiffEndpoint.php',
                'content' => "<?php\nnamespace App\\Presentation\\Api;\nuse App\\Presentation\\Http\\JsonResponse;\nuse App\\Utility\\Models\\DiffResult;\nclass DiffEndpoint {}\n",
            ],
            ['path' => 'presentation/http/Request.php', 'content' => "<?php\nnamespace App\\Presentation\\Http;\nclass Request {}\n"],
            [
                'path' => 'presentation/http/JsonResponse.php',
                'content' => "<?php\nnamespace App\\Presentation\\Http;\nuse App\\Presentation\\Http\\HttpException;\nclass JsonResponse {}\n",
            ],
            ['path' => 'presentation/http/HttpException.php', 'content' => "<?php\nnamespace App\\Presentation\\Http;\nclass HttpException {}\n"],
            [
                'path' => 'presentation/http/CorsMiddleware.php',
                'content' => "<?php\nnamespace App\\Presentation\\Http;\nuse App\\Presentation\\Http\\Request;\nuse App\\Infrastructure\\Config;\nclass CorsMiddleware {}\n",
            ],
            [
                'path' => 'presentation/desktop/DesktopBridge.php',
                'content' => "<?php\nnamespace App\\Presentation\\Desktop;\nuse App\\Utility\\Git\\GitRunner;\nuse App\\Presentation\\Api\\ApiController;\nclass DesktopBridge {}\n",
            ],
            [
                'path' => 'presentation/views/index.html',
                'content' => "<!DOCTYPE html>\n<html>\n<head>\n  <link rel=\"stylesheet\" href=\"../../assets/css/main.css\">\n  <link rel=\"stylesheet\" href=\"../../assets/css/themes/cosmic.css\">\n</head>\n<body>\n  <script type=\"module\" src=\"../../assets/js/app.js\"></script>\n</body>\n</html>",
            ],
            [
                'path' => 'presentation/views/diff.html',
                'content' => "<!DOCTYPE html>\n<html>\n<head>\n  <link rel=\"stylesheet\" href=\"../../assets/css/components/diff-viewer.css\">\n</head>\n<body>\n  <script type=\"module\" src=\"../../assets/js/components/DiffPanel.js\"></script>\n</body>\n</html>",
            ],
            [
                'path' => 'data_access/GitRepository.php',
                'content' => "<?php\nnamespace App\\DataAccess;\nuse App\\Utility\\Git\\GitRunner;\nuse App\\Utility\\Models\\GitResult;\nclass GitRepository {\n  public function findLogs(\$conn) { return pg_query(\$conn, \"SELECT * FROM audit_logs JOIN repositories USING (repo_id)\"); }\n}\n",
            ],
            [
                'path' => 'data_access/InitializeRepository.php',
                'content' => "<?php\nnamespace App\\DataAccess;\nuse App\\DataAccess\\GitRepository;\nuse App\\Utility\\Git\\GitRunner;\nclass InitializeRepository {\n  public function save(\$conn) { return pg_query(\$conn, \"INSERT INTO repositories (name) VALUES ('demo')\"); }\n}\n",
            ],
            [
                'path' => 'data_access/CompareChanges.php',
                'content' => "<?php\nnamespace App\\DataAccess;\nuse App\\DataAccess\\GitRepository;\nuse App\\Utility\\Models\\DiffResult;\nuse App\\Utility\\Models\\DiffFile;\nclass CompareChanges {}\n",
            ],
            [
                'path' => 'data_access/ReadLineAuthors.php',
                'content' => "<?php\nnamespace App\\DataAccess;\nuse App\\DataAccess\\GitRepository;\nuse App\\Utility\\Models\\BlameLine;\nclass ReadLineAuthors {}\n",
            ],
            [
                'path' => 'data_access/schema.sql',
                'content' => "CREATE TABLE repositories (\n  repo_id integer GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,\n  name varchar(120) NOT NULL\n);\n\nCREATE TABLE audit_logs (\n  log_id integer GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,\n  repo_id integer REFERENCES repositories (repo_id),\n  action varchar(60) NOT NULL\n);\n",
            ],
            [
                'path' => 'utility/git/GitRunner.php',
                'content' => "<?php\nnamespace App\\Utility\\Git;\nuse App\\Utility\\Models\\GitResult;\nuse App\\Utility\\Models\\StatusResult;\nuse App\\Utility\\Models\\DiffResult;\nuse App\\Utility\\Models\\LogEntry;\nclass GitRunner {\n  public function syncRemote() {\n    \$ch = curl_init('https://api.github.com/repos/org/project/commits');\n    return curl_exec(\$ch);\n  }\n}\n",
            ],
            ['path' => 'utility/git/CommandBuilder.php', 'content' => "<?php\nnamespace App\\Utility\\Git;\nclass CommandBuilder {}\n"],
            [
                'path' => 'utility/git/OutputParser.php',
                'content' => "<?php\nnamespace App\\Utility\\Git;\nuse App\\Utility\\Models\\StatusEntry;\nuse App\\Utility\\Models\\DiffFile;\nuse App\\Utility\\Models\\BlameLine;\nuse App\\Utility\\Models\\LogEntry;\nclass OutputParser {}\n",
            ],
            ['path' => 'utility/models/GitResult.php', 'content' => "<?php\nnamespace App\\Utility\\Models;\nclass GitResult {}\n"],
            [
                'path' => 'utility/models/StatusResult.php',
                'content' => "<?php\nnamespace App\\Utility\\Models;\nuse App\\Utility\\Models\\StatusEntry;\nclass StatusResult {}\n",
            ],
            ['path' => 'utility/models/StatusEntry.php', 'content' => "<?php\nnamespace App\\Utility\\Models;\nclass StatusEntry {}\n"],
            [
                'path' => 'utility/models/DiffResult.php',
                'content' => "<?php\nnamespace App\\Utility\\Models;\nuse App\\Utility\\Models\\DiffFile;\nclass DiffResult {}\n",
            ],
            ['path' => 'utility/models/DiffFile.php', 'content' => "<?php\nnamespace App\\Utility\\Models;\nclass DiffFile {}\n"],
            [
                'path' => 'utility/models/CommitResult.php',
                'content' => "<?php\nnamespace App\\Utility\\Models;\nuse App\\Utility\\Models\\GitResult;\nclass CommitResult {}\n",
            ],
            ['path' => 'utility/models/LogEntry.php', 'content' => "<?php\nnamespace App\\Utility\\Models;\nclass LogEntry {}\n"],
            ['path' => 'utility/models/BlameLine.php', 'content' => "<?php\nnamespace App\\Utility\\Models;\nclass BlameLine {}\n"],
            [
                'path' => 'assets/js/app.js',
                'content' => "import { ApiClient } from './services/ApiClient.js';\nimport { DiffPanel } from './components/DiffPanel.js';\nimport { SidebarTree } from './components/SidebarTree.js';\nimport { Store } from './state/Store.js';\n",
            ],
            [
                'path' => 'assets/js/services/ApiClient.js',
                'content' => "export async function fetchStatus() {\n  return fetch('/presentation/api/StatusEndpoint.php');\n}\nexport async function submitDiff(payload) {\n  return fetch('/presentation/api/DiffEndpoint.php', {\n    method: 'POST',\n    body: JSON.stringify(payload),\n  });\n}\nexport async function loadRouter() {\n  return fetch('/presentation/router.php?mode=live');\n}\nexport async function notifyWebhook(msg) {\n  return fetch('https://hooks.slack.com/services/notify', { method: 'POST', body: msg });\n}\nexport class ApiClient {}\n",
            ],
            ['path' => 'assets/js/state/Store.js', 'content' => "import { ApiClient } from '../services/ApiClient.js';\nexport class Store {}\n"],
            ['path' => 'assets/js/components/DiffPanel.js', 'content' => "import { Store } from '../state/Store.js';\nimport { formatPatch } from './PatchFormatter.js';\nexport class DiffPanel {}\n"],
            ['path' => 'assets/js/components/PatchFormatter.js', 'content' => "export function formatPatch(raw) { return raw; }\n"],
            ['path' => 'assets/js/components/SidebarTree.js', 'content' => "import { Store } from '../state/Store.js';\nexport class SidebarTree {}\n"],
            ['path' => 'assets/css/main.css', 'content' => "@import './tokens.css';\n@import './themes/cosmic.css';\n@import './components/diff-viewer.css';\n@import './components/sidebar.css';\n"],
            ['path' => 'assets/css/tokens.css', 'content' => ":root { --bg: #060a14; --accent: #38bdf8; }\n"],
            ['path' => 'assets/css/themes/cosmic.css', 'content' => "@import '../tokens.css';\nbody { background: var(--bg); }\n"],
            ['path' => 'assets/css/components/diff-viewer.css', 'content' => "@import '../tokens.css';\n.diff { font-family: monospace; }\n"],
            ['path' => 'assets/css/components/sidebar.css', 'content' => "@import '../tokens.css';\n.sidebar { width: 260px; }\n"],
            ['path' => 'testing/api-smoke-test.sh', 'content' => "#!/bin/bash\ncurl http://localhost/presentation/router.php\n"],
            ['path' => 'testing/RepositoryTest.php', 'content' => "<?php\nnamespace App\\Testing;\nuse App\\DataAccess\\GitRepository;\nuse App\\Utility\\Git\\GitRunner;\nclass RepositoryTest {}\n"],
            ['path' => 'testing/ApiControllerTest.php', 'content' => "<?php\nnamespace App\\Testing;\nuse App\\Presentation\\Api\\ApiController;\nuse App\\Presentation\\Http\\Request;\nclass ApiControllerTest {}\n"],
        ];
    }
}
