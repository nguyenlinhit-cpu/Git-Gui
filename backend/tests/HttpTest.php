<?php

declare(strict_types=1);

namespace Tests;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\RequestGuard;
use PHPUnit\Framework\TestCase;

final class HttpTest extends TestCase
{
    public function testGuardAllowsSameOriginJsonPost(): void
    {
        $this->expectNotToPerformAssertions();
        (new RequestGuard())->check($this->post(['HTTP_ORIGIN' => 'http://localhost:8000']));
        (new RequestGuard())->check($this->get('localhost:8000'));
        (new RequestGuard())->check($this->get('127.0.0.1'));
    }

    public function testGuardBlocksForeignHostOriginAndNonJson(): void
    {
        $cases = [
            'host lạ' => [$this->get('evil.example:8000'), 403],
            'origin lạ' => [$this->post(['HTTP_ORIGIN' => 'https://evil.example']), 403],
            'cùng host khác cổng' => [$this->post(['HTTP_ORIGIN' => 'http://localhost:9999']), 403],
            'POST text/plain' => [$this->post(['CONTENT_TYPE' => 'text/plain']), 415],
        ];

        foreach ($cases as $name => [$request, $status]) {
            try {
                (new RequestGuard())->check($request);
                self::fail("Phải chặn: {$name}");
            } catch (HttpException $ex) {
                self::assertSame($status, $ex->status, $name);
            }
        }
    }

    public function testRequestReadsBodyAndQuery(): void
    {
        $request = new Request(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/add?cwd=/q'],
            ['cwd' => '/q', 'limit' => '5'],
            '{"cwd":"/body","all":true,"update":"0","paths":["a.txt","b c.txt"]}',
        );

        self::assertSame('/api/add', $request->path());
        self::assertSame('/body', $request->cwd(), 'POST ưu tiên cwd trong body.');
        self::assertTrue($request->bodyBool('all'));
        self::assertFalse($request->bodyBool('update'));
        self::assertFalse($request->bodyBool('khong-co'));
        self::assertSame(['a.txt', 'b c.txt'], $request->bodyStringList('paths'));
        self::assertSame(5, $request->queryInt('limit', 20));
        self::assertSame(20, $request->queryInt('skip', 20));
    }

    public function testRequestRejectsBadInput(): void
    {
        $bad = [
            'JSON hỏng' => fn () => $this->body('{hong')->json(),
            'paths không phải mảng' => fn () => $this->body('{"paths":"a"}')->bodyStringList('paths'),
            'paths chứa số' => fn () => $this->body('{"paths":[1]}')->bodyStringList('paths'),
            'bool sai kiểu' => fn () => $this->body('{"all":"yes"}')->bodyBool('all'),
            'limit không phải số' => fn () => (new Request([], ['limit' => 'abc']))->queryInt('limit', 1),
            'sai method' => fn () => $this->body('{}')->requireMethod('GET'),
        ];

        foreach ($bad as $name => $call) {
            try {
                $call();
                self::fail("Phải báo lỗi: {$name}");
            } catch (HttpException $ex) {
                self::assertGreaterThanOrEqual(400, $ex->status, $name);
            }
        }
    }

    public function testWrongMethodReturns405WithAllowHeader(): void
    {
        try {
            (new Request(['REQUEST_METHOD' => 'DELETE'], []))->requireMethod('GET', 'POST');
            self::fail('Phải báo lỗi 405.');
        } catch (HttpException $ex) {
            self::assertSame(405, $ex->status);
            self::assertSame(['Allow' => 'GET, POST'], $ex->headers);
        }
    }

    private function get(string $host): Request
    {
        return new Request(['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => $host], []);
    }

    /**
     * @param array<string, string> $server
     */
    private function post(array $server): Request
    {
        return new Request($server + [
            'REQUEST_METHOD' => 'POST',
            'HTTP_HOST' => 'localhost:8000',
            'CONTENT_TYPE' => 'application/json',
        ], [], '{}');
    }

    private function body(string $json): Request
    {
        return new Request(['REQUEST_METHOD' => 'POST'], [], $json);
    }
}
