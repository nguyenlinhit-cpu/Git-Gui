<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;
require_once __DIR__ . '/IssueFixture.php';
use App\GitHub\Issues\PreviewMarkdown;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class PreviewMarkdownTest extends TestCase
{
    use IssueFixture;
    public function testPreviewUsesGitHubGfmAndRepositoryContext(): void
    {
        self::assertSame('<p><strong>Preview</strong></p>', (new PreviewMarkdown($this->repository))->run('owner', 'repo', '**Preview**'));
        self::assertSame(['text' => '**Preview**', 'mode' => 'gfm', 'context' => 'owner/repo'], $this->writes[0]['payload']);
    }
    public function testPreviewFailureIsReported(): void
    {
        $this->failure = 403;$this->expectException(GitHubException::class);$this->expectExceptionCode(403);
        (new PreviewMarkdown($this->repository))->run('owner', 'repo', 'text');
    }
}
