<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;
require_once __DIR__ . '/IssueFixture.php';
use App\GitHub\Issues\CreateIssue;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;
final class CreateIssueTest extends TestCase
{
    use IssueFixture;
    public function testCreatesTitleBodyLabelsAssigneesAndType(): void
    {
        $item = (new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Lỗi mới', 'body' => '**Body**', 'labels' => ['bug'], 'assignees' => ['viewer'], 'type' => 'Bug']);
        self::assertSame('Lỗi mới', $item['title']);self::assertSame('bug', $item['labels'][0]['name']);
        self::assertSame(['viewer'], $item['assignees']);self::assertSame('Bug', $item['type']);
    }
    public function testCreatesEachSupportedStatus(): void
    {
        foreach (['Draft', 'Backlog', 'Todo', 'In progress', 'In review'] as $status) {
            (new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Status', 'status' => $status]);
            self::assertSame($status, end($this->writes)['payload']['status']);
        }
    }
    public function testInvalidOrUnauthorizedStatusDoesNotWrite(): void
    {
        foreach ([null, '', 'Done', [], 'unknown'] as $status) {
            try {(new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Status', 'status' => $status]);self::fail('Invalid status accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        self::assertSame([], $this->writes);
        $this->metadata['permissions']['push'] = false;
        try {(new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Status', 'status' => 'Todo']);self::fail('Unauthorized status accepted');}
        catch (GitHubException $error) {self::assertSame(403, $error->status);}
        self::assertSame([], $this->writes);
    }
    public function testUnsupportedStatusesDoNotWrite(): void
    {
        $this->statusesAvailable = false;
        try {(new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Status', 'status' => 'Todo']);self::fail('Unsupported status accepted');}
        catch (GitHubException $error) {self::assertSame(404, $error->status);}
        self::assertSame([], $this->writes);
    }
    public function testReadAccessCanCreateWithoutMetadata(): void
    {
        $this->metadata['permissions']['push'] = false;
        self::assertSame('Allowed', (new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Allowed'])['title']);
    }
    public function testReadAccessCannotSilentlyDropSelectedMetadata(): void
    {
        $this->metadata['permissions']['push'] = false;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(403);
        (new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Title', 'labels' => ['bug']]);
    }
    public function testEmptyTitleArchivedRepoAndUnknownLabelDoNotWrite(): void
    {
        foreach ([['title' => ' '], ['title' => 'Title', 'labels' => ['missing']], ['title' => 'Title', 'labels' => ['old']], ['title' => 'Title', 'type' => 'Unknown']] as $input) {
            try {(new CreateIssue($this->repository))->run('owner', 'repo', $input);self::fail('Invalid input accepted');}
            catch (GitHubException $error) {self::assertSame(400, $error->status);}
        }
        self::assertSame([], $this->writes);
        $this->metadata['archived'] = true;
        $this->expectException(GitHubException::class);$this->expectExceptionCode(403);
        (new CreateIssue($this->repository))->run('owner', 'repo', ['title' => 'Archived']);
    }
}
