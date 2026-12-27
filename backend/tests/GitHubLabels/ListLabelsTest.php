<?php

declare(strict_types=1);
namespace Tests\GitHubLabels;
require_once __DIR__ . '/../GitHubIssues/IssueFixture.php';
use App\GitHub\Labels\ListLabels;
use PHPUnit\Framework\TestCase;
final class ListLabelsTest extends TestCase
{
    use \Tests\GitHubIssues\IssueFixture;
    public function testAllPagesAndArchivedColorsAreNormalized(): void
    {
        for ($i = 0; $i < 100; $i++) $this->labels['label-' . $i] = ['name' => 'label-' . $i, 'color' => 'bad-color', 'description' => null];
        $result = (new ListLabels($this->access))->run('owner', 'repo');
        self::assertCount(102, $result['labels']);self::assertTrue($result['labels'][1]['archived']);self::assertSame('6e7681', $result['labels'][2]['color']);
        self::assertStringNotContainsString('test-token', json_encode($result));
    }
}
