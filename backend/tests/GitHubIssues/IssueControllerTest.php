<?php

declare(strict_types=1);
namespace Tests\GitHubIssues;
require_once __DIR__ . '/IssueFixture.php';
use App\Git\GitLocator;
use App\Git\GitRunner;
use App\Http\ApiController;
use App\Http\Request;
use App\Http\HttpException;
use App\Machine\Directories\PathGuard;
use PHPUnit\Framework\TestCase;
final class IssueControllerTest extends TestCase
{
    use IssueFixture;
    private function controller(string $method, array $body = [], array $query = []): ApiController
    {
        return new ApiController(new Request(['REQUEST_METHOD' => $method], $query + ['owner' => 'owner', 'repo' => 'repo'], json_encode($body + ['owner' => 'owner', 'repo' => 'repo'])),
            new PathGuard([$this->directory]), new GitLocator([]), new GitRunner('git'), $this->directory, githubRepositoryAccess: $this->access);
    }
    public function testIssueAndLabelRoutesAndControllers(): void
    {
        self::assertSame('githubIssueActivity', ApiController::ROUTES['/api/github/issues/activity']);
        self::assertSame('githubCreateIssueComment', ApiController::ROUTES['/api/github/issues/comment']);
        self::assertSame([], $this->controller('GET', [], ['number' => '1'])->githubIssueActivity()['items']);
        self::assertFalse($this->controller('GET', [], ['number' => '1', 'isOwner' => 'true'])->githubIssue()['issue']['isOwner']);
        self::assertSame(1, $this->controller('POST', ['number' => 1, 'body' => 'Comment'])->githubCreateIssueComment()['comment']['id']);
        self::assertSame('githubIssues', ApiController::ROUTES['/api/github/issues']);
        self::assertCount(1, $this->controller('GET')->githubIssues()['items']);
        self::assertSame('viewer', $this->controller('GET')->githubIssueOptions()['viewer']);
        self::assertSame(1, $this->controller('GET', [], ['number' => '1'])->githubIssue()['issue']['number']);
        $created = $this->controller('POST', ['title' => 'New issue'])->githubCreateIssue();
        self::assertSame('New issue', $created['issue']['title']);
        self::assertSame('closed', $this->controller('POST', ['number' => 1, 'state' => 'closed'])->githubUpdateIssue()['issue']['state']);
        self::assertStringContainsString('<strong>', $this->controller('POST', ['text' => '**Preview**'])->githubIssuePreview()['html']);
        self::assertCount(2, $this->controller('GET')->githubLabels()['labels']);
        self::assertSame('new', $this->controller('POST', ['name' => 'new', 'color' => 'abcdef'])->githubCreateLabel()['label']['name']);
        self::assertTrue($this->controller('POST', ['original' => 'new', 'name' => 'renamed', 'color' => 'abcdef', 'archived' => true])->githubUpdateLabel()['label']['archived']);
        self::assertSame('renamed', $this->controller('POST', ['name' => 'renamed'])->githubDeleteLabel()['label']['name']);
    }
    public function testMutationsRejectGetAndInvalidNumberTypes(): void
    {
        foreach (['githubCreateIssue', 'githubUpdateIssue', 'githubCreateIssueComment', 'githubIssuePreview', 'githubCreateLabel', 'githubUpdateLabel', 'githubDeleteLabel'] as $action) {
            try {$this->controller('GET')->$action();self::fail('GET mutation accepted');}
            catch (HttpException $error) {self::assertSame(405, $error->status);}
        }
        try {$this->controller('POST', ['number' => '1', 'state' => 'closed'])->githubUpdateIssue();self::fail('Invalid number type');}
        catch (HttpException $error) {self::assertSame(400, $error->status);}
        foreach ([['number' => '1', 'body' => 'Comment'], ['number' => 1, 'body' => []]] as $input) {
            try {$this->controller('POST', $input)->githubCreateIssueComment();self::fail('Invalid comment input accepted');}
            catch (HttpException $error) {self::assertSame(400, $error->status);}
        }
        self::assertSame([], $this->writes);
    }
}
