<?php

declare(strict_types=1);

namespace Tests;

use App\CodeAnalysis\AnalyzeCodebaseService;
use App\CodeAnalysis\Export\BuildWebExportService;
use App\CodeAnalysis\Demo\GetDemoCodebaseService;
use App\CodeAnalysis\Scan\ScanDirectoryService;
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Machine\Directories\DirectoryException;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;

final class CodebaseAnalysisTest extends TestCase
{
    public function testDemoAnalysisProducesNodesAndDependencies(): void
    {
        $files = (new GetDemoCodebaseService())->getFiles();
        $graph = (new AnalyzeCodebaseService())->analyze($files, 'demo-php-web');

        self::assertSame('demo-php-web', $graph['projectName']);
        self::assertGreaterThan(0, $graph['stats']['totalFiles']);
        self::assertGreaterThan(0, $graph['stats']['totalFolders']);
        self::assertGreaterThan(0, $graph['stats']['totalDependencies']);
    }

    public function testWebExportBundlesDomainAssetsAndRejectsMissingAssets(): void
    {
        $graph = (new AnalyzeCodebaseService())->analyze([
            ['path' => 'index.php', 'content' => "<?php\nrequire 'app.php';\n", 'size' => 26, 'isBinary' => false],
            ['path' => 'app.php', 'content' => "<?php\necho 'ok';\n", 'size' => 17, 'isBinary' => false],
        ], 'mini');

        $assetsDir = sys_get_temp_dir() . '/git-gui-export-assets-' . bin2hex(random_bytes(4));
        mkdir($assetsDir, 0777, true);
        $assetFiles = [
            'ui/base.css' => 'body { margin: 0; }',
            'explorer/explorer.css' => '.tree { display: block; }',
            'inspector/inspector.css' => '.inspector { display: none; }',
            'ui/overlays.css' => '.toast { opacity: 0; }',
            'graph/node_styles.js' => 'export const LANG_STYLE = { php: { label: "PHP" } };',
            'graph/compute_layout_service.js' => 'export function initializeHierarchicalLayout() {}',
            'graph/step_physics_service.js' => 'export function stepClusterPhysics() {}',
            'graph/draw_nodes_service.js' => 'export function drawLeafNode() {}',
            'graph/render_canvas_service.js' => 'export function renderConstellationCanvas() {}',
            'graph/render_minimap_service.js' => 'export function renderMinimap() {}',
            'graph/constellation_graph.js' => "import { LANG_STYLE } from './node_styles.js';\nexport class ConstellationGraph {}",
            'explorer/render_explorer_ui.js' => 'export function renderExplorerTree() {}',
            'inspector/render_code_viewer_ui.js' => 'export function renderCodeViewer() {}',
            'inspector/render_inspector_ui.js' => 'export function renderNodeInspector() {}',
        ];
        foreach ($assetFiles as $name => $content) {
            $parent = dirname($assetsDir . '/' . $name);
            if (!is_dir($parent)) {
                mkdir($parent, 0777, true);
            }
            file_put_contents($assetsDir . '/' . $name, $content);
        }

        try {
            $bundle = (new BuildWebExportService($assetsDir))->build($graph);

            self::assertStringContainsString('<!DOCTYPE html>', $bundle['singleHtml']);
            self::assertStringContainsString('class ConstellationGraph', $bundle['singleHtml']);
            self::assertStringNotContainsString("import { LANG_STYLE }", $bundle['files']['diagram.js']);
            self::assertArrayHasKey('index.html', $bundle['files']);
            self::assertArrayHasKey('styles.css', $bundle['files']);
            self::assertArrayHasKey('diagram.js', $bundle['files']);

            $this->expectException(\RuntimeException::class);
            (new BuildWebExportService($assetsDir . '/missing'))->build($graph);
        } finally {
            foreach (array_keys($assetFiles) as $name) {
                @unlink($assetsDir . '/' . $name);
            }
            foreach (['ui', 'explorer', 'inspector', 'graph'] as $folder) {
                @rmdir($assetsDir . '/' . $folder);
            }
            @rmdir($assetsDir);
        }
    }

    public function testApiControllerDemoScanAndGuard(): void
    {
        $tmpDir = sys_get_temp_dir() . '/git-gui-analysis-test-' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/src', 0777, true);
        file_put_contents($tmpDir . '/src/index.php', "<?php\nrequire_once __DIR__ . '/helper.php';\n");
        file_put_contents($tmpDir . '/src/helper.php', "<?php\nfunction hello(): string { return 'hi'; }\n");

        try {
            $guard = new PathGuard([$tmpDir]);

            // GET /api/analysis/demo
            $demo = $this->controller(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/analysis/demo'], []), $guard)
                ->analysisDemo();
            self::assertArrayHasKey('graph', $demo);
            self::assertGreaterThan(0, $demo['graph']['stats']['totalFiles']);

            // GET /api/analysis/scan (allowed directory)
            $scanned = $this->controller(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/analysis/scan'], ['dir' => $tmpDir]), $guard)
                ->analysisScan();
            self::assertSame(2, $scanned['graph']['stats']['totalFiles']);
            self::assertSame(1, $scanned['graph']['stats']['totalDependencies']);

            // GET /api/analysis/scan (missing dir -> 400)
            try {
                $this->controller(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/analysis/scan'], []), $guard)
                    ->analysisScan();
                self::fail('Phải báo lỗi 400 khi thiếu dir.');
            } catch (HttpException $ex) {
                self::assertSame(400, $ex->status);
            }

            // GET /api/analysis/scan (disallowed dir -> DirectoryException)
            $outside = dirname($tmpDir);
            $this->expectException(DirectoryException::class);
            $this->controller(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/analysis/scan'], ['dir' => $outside]), $guard)
                ->analysisScan();
        } finally {
            @unlink($tmpDir . '/src/index.php');
            @unlink($tmpDir . '/src/helper.php');
            @rmdir($tmpDir . '/src');
            @rmdir($tmpDir);
        }
    }

    public function testScanSkipsRustBuildOutputAndMarksUndecodableFilesBinary(): void
    {
        $tmpDir = sys_get_temp_dir() . '/git-gui-analysis-binary-' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/target/generated', 0777, true);
        file_put_contents($tmpDir . '/src.php', "<?php echo 'ok';\n");
        file_put_contents($tmpDir . '/legacy.txt', "text with invalid byte \xff");
        file_put_contents($tmpDir . '/program', "\x7fELF\0binary");
        file_put_contents($tmpDir . '/target/generated/ignored.php', "<?php echo 'ignored';");

        try {
            $scan = (new ScanDirectoryService())->scan($tmpDir);
            $files = array_column($scan['files'], null, 'path');
            self::assertArrayHasKey('src.php', $files);
            self::assertArrayNotHasKey('target/generated/ignored.php', $files);
            self::assertTrue($files['legacy.txt']['isBinary']);
            self::assertSame('', $files['legacy.txt']['content']);
            self::assertTrue($files['program']['isBinary']);
            $graph = (new AnalyzeCodebaseService())->analyze($scan['files'], $scan['projectName'], $scan['folders']);
            self::assertJson(json_encode(['ok' => true, 'graph' => $graph], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } finally {
            @unlink($tmpDir . '/src.php');
            @unlink($tmpDir . '/legacy.txt');
            @unlink($tmpDir . '/program');
            @unlink($tmpDir . '/target/generated/ignored.php');
            @rmdir($tmpDir . '/target/generated');
            @rmdir($tmpDir . '/target');
            @rmdir($tmpDir);
        }
    }

    public function testJsonResponseSubstitutesMalformedUtf8InsteadOfReturningAnEmptyBody(): void
    {
        ob_start();
        JsonResponse::send(['content' => "invalid \xff text"]);
        $body = ob_get_clean();

        self::assertIsString($body);
        self::assertJson($body);
        self::assertStringContainsString("invalid � text", $body);
    }

    public function testApiControllerAnalyzeAndExportValidation(): void
    {
        $guard = new PathGuard([sys_get_temp_dir()]);
        $payload = json_encode([
            'projectName' => 'sample',
            'files' => [
                ['path' => 'a.js', 'content' => "import './b.js';\n", 'size' => 17, 'isBinary' => false],
                ['path' => 'b.js', 'content' => "export const x = 1;\n", 'size' => 20, 'isBinary' => false],
            ],
            'extraFolders' => ['empty'],
        ], JSON_THROW_ON_ERROR);

        $analyzed = $this->controller(new Request(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/analysis/analyze'], [], $payload), $guard)
            ->analysisAnalyze();
        self::assertSame('sample', $analyzed['graph']['projectName']);
        self::assertSame(2, $analyzed['graph']['stats']['totalFiles']);

        $exported = $this->controller(new Request(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/analysis/export'], [], $payload), $guard)
            ->analysisExport();
        self::assertStringContainsString('sample', $exported['singleHtml']);
        self::assertStringContainsString('ConstellationGraph', $exported['files']['diagram.js']);

        // Invalid payload -> 400
        foreach (['/api/analysis/analyze' => 'analysisAnalyze', '/api/analysis/export' => 'analysisExport'] as $uri => $action) {
            try {
                $this->controller(new Request(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => $uri], [], '{}'), $guard)
                    ->{$action}();
                self::fail("Phải báo lỗi 400 khi thiếu files cho {$uri}.");
            } catch (HttpException $ex) {
                self::assertSame(400, $ex->status);
            }
        }
    }

    public function testRequestAllowsLargerBodyOnlyWhenRequested(): void
    {
        $largePayload = '{"pad":"' . str_repeat('a', Request::MAX_BODY + 100) . '"}';
        $request = new Request(['REQUEST_METHOD' => 'POST'], [], $largePayload);

        try {
            $request->json();
            self::fail('Mặc định phải chặn body vượt quá 1 MB.');
        } catch (HttpException $ex) {
            self::assertSame(413, $ex->status);
        }

        $parsed = $request->json(Request::MAX_ANALYSIS_BODY);
        self::assertSame(Request::MAX_BODY + 100, strlen((string) $parsed['pad']));
    }

    private function controller(Request $request, PathGuard $guard): ApiController
    {
        return new ApiController(
            $request,
            $guard,
            new GitLocator([]),
            new GitRunner('git', 5),
            sys_get_temp_dir(),
        );
    }
}
