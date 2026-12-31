<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Http\ApiController;
use App\Http\HttpException;
use App\Http\Request;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;

final class DomainStructureTest extends TestCase
{
    public function testEveryEndpointStillRejectsUnsupportedMethodsBeforeDoingWork(): void
    {
        self::assertCount(65, ApiController::ROUTES);
        self::assertCount(65, array_unique(ApiController::ROUTES));
        foreach (ApiController::ROUTES as $path => $action) {
            $controller = new ApiController(
                new Request(['REQUEST_METHOD' => 'DELETE', 'REQUEST_URI' => $path], []),
                new PathGuard([sys_get_temp_dir()]),
                new GitLocator([]),
                new GitRunner('git'),
                sys_get_temp_dir(),
            );
            self::assertTrue(is_callable([$controller, $action]), $path);
            try {
                $controller->{$action}();
                self::fail($path . ' must reject DELETE.');
            } catch (HttpException $error) {
                self::assertSame(405, $error->status, $path);
                self::assertArrayHasKey('Allow', $error->headers, $path);
            }
        }
    }

    public function testEverySourceClassCanBeAutoloadedAtItsNewNamespace(): void
    {
        $root = dirname(__DIR__, 2) . '/src';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            self::assertIsString($source);
            self::assertSame(1, preg_match('/^namespace ([\w\\\\]+);/m', $source, $namespace));
            $class = $namespace[1] . '\\' . $file->getBasename('.php');
            self::assertTrue(class_exists($class), $class);
        }
    }

    public function testRenderedViewsReferenceExistingAssetsAndHaveUniqueIds(): void
    {
        $public = dirname(__DIR__, 3) . '/frontend/public';
        ob_start();
        try {
            require $public . '/index.php';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        self::assertIsString($html);
        preg_match_all('/\bid="([^"]+)"/', $html, $ids);
        self::assertSame(count($ids[1]), count(array_unique($ids[1])), 'View IDs must stay unique.');
        foreach (['side-explorer', 'side-changes', 'side-history', 'side-github', 'view-code',
            'view-diff', 'view-restore', 'view-analysis', 'view-github', 'browser', 'repo-modal',
            'restore-dialog', 'status-detail-dialog'] as $id) {
            self::assertContains($id, $ids[1]);
        }
        preg_match_all('/<(?:script|link)\b[^>]*(?:src|href)="([^"]+)"/', $html, $assets);
        self::assertGreaterThan(30, count($assets[1]));
        foreach ($assets[1] as $asset) {
            self::assertFileExists($public . '/' . $asset, $asset);
        }
    }
}
