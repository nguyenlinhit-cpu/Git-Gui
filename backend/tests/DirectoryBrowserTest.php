<?php

declare(strict_types=1);

namespace Tests;

use App\Fs\DirectoryBrowser;
use App\Fs\PathGuard;
use App\Git\GitException;
use PHPUnit\Framework\TestCase;

final class DirectoryBrowserTest extends TestCase
{
    private string $base;
    private string $root;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gitgui_browse_' . bin2hex(random_bytes(6));
        $this->root = $this->base . DIRECTORY_SEPARATOR . 'root';
        foreach (['root/b-proj', 'root/A-proj/.git', 'root/proj10', 'root/proj2', 'root/.hidden', 'outside'] as $dir) {
            mkdir($this->base . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }
        file_put_contents($this->root . DIRECTORY_SEPARATOR . 'file.txt', 'x');
        $this->root = (string) realpath($this->root);
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($this->base);
    }

    public function testWithoutPathListsAllowedRoots(): void
    {
        $listing = $this->browser()->list();

        self::assertNull($listing['path']);
        self::assertSame([$this->root], array_column($listing['entries'], 'path'));
    }

    public function testListsSubdirectoriesSortedAndFlagsRepositories(): void
    {
        $listing = $this->browser()->list($this->root);

        self::assertSame($this->root, $listing['path']);
        self::assertNull($listing['parent'], 'Ở thư mục gốc thì "lên" quay về danh sách gốc.');
        // Bỏ file và thư mục ẩn; sắp xếp tự nhiên, không phân biệt hoa thường.
        self::assertSame(['A-proj', 'b-proj', 'proj2', 'proj10'], array_column($listing['entries'], 'name'));
        self::assertSame([true, false, false, false], array_column($listing['entries'], 'isRepository'));

        $child = $this->browser()->list($this->root . DIRECTORY_SEPARATOR . 'A-proj');
        self::assertTrue($child['isRepository']);
        self::assertSame($this->root, $child['parent']);
    }

    public function testNestedRootCanGoUpToOuterRoot(): void
    {
        $inner = $this->root . DIRECTORY_SEPARATOR . 'A-proj';
        $browser = new DirectoryBrowser(new PathGuard([$inner, $this->root]));

        self::assertSame($this->root, $browser->list($inner)['parent']);
        self::assertNull($browser->list($this->root)['parent']);
    }

    public function testRejectsPathsOutsideAllowedRoots(): void
    {
        foreach ([$this->base . DIRECTORY_SEPARATOR . 'outside', $this->root . DIRECTORY_SEPARATOR . '..', '/khong/ton/tai'] as $path) {
            try {
                $this->browser()->list($path);
                self::fail('Phải từ chối: ' . $path);
            } catch (GitException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testFilesystemRootAllowsAnyDirectory(): void
    {
        if (DIRECTORY_SEPARATOR !== '/') {
            self::markTestSkipped('Chỉ áp dụng cho Linux/macOS.');
        }
        $browser = new DirectoryBrowser(new PathGuard(['/']));

        $top = $browser->list('/');
        self::assertNull($top['parent']);
        self::assertNotContains('', array_column($top['entries'], 'name'));
        foreach ($top['entries'] as $entry) {
            self::assertStringStartsNotWith('//', $entry['path']);
        }

        $deep = $browser->list($this->root);
        self::assertSame(dirname($this->root), $deep['parent']);
        self::assertContains('A-proj', array_column($deep['entries'], 'name'));
    }

    public function testPathGuardFromConfigFallsBackToDefaultRoot(): void
    {
        self::assertSame([$this->root], PathGuard::fromConfig([], $this->root)->roots());
        self::assertSame([$this->root], PathGuard::fromConfig(['allowed_roots' => 'sai-kieu'], $this->root)->roots());
        self::assertSame(
            [$this->root],
            PathGuard::fromConfig(['allowed_roots' => [$this->root, $this->root, '/khong/ton/tai']], '/')->roots(),
            'Bỏ thư mục trùng và thư mục không tồn tại.',
        );
    }

    public function testHidesSymlinksPointingOutside(): void
    {
        if (!@symlink($this->base . DIRECTORY_SEPARATOR . 'outside', $this->root . DIRECTORY_SEPARATOR . 'link-out')) {
            self::markTestSkipped('Không tạo được symlink trên hệ thống này.');
        }

        $names = array_column($this->browser()->list($this->root)['entries'], 'name');
        self::assertNotContains('link-out', $names);
    }

    private function browser(): DirectoryBrowser
    {
        return new DirectoryBrowser(new PathGuard([$this->root, $this->base . DIRECTORY_SEPARATOR . 'missing']));
    }
}
