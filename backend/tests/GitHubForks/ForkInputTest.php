<?php

declare(strict_types=1);
namespace Tests\GitHubForks;
use App\GitHub\Forks\ForkInput;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class ForkInputTest extends TestCase
{
    public function testAcceptsAndNormalizesValidInput(): void
    {
        self::assertSame('viewer', ForkInput::login('viewer'));
        self::assertSame('project-2', ForkInput::name(' project-2 '));
        self::assertSame('Mô tả', ForkInput::description(' Mô tả '));
        self::assertSame('', ForkInput::description(''));
    }

    public function testRejectsInvalidInput(): void
    {
        foreach (['login' => ['../owner', '@user', 'email@example.com', ''], 'name' => ['..', '.', '', '../repo', str_repeat('a', 101)], 'description' => ["\xff", "bad\x00text", str_repeat('á', 351)]] as $method => $values) {
            foreach ($values as $value) {
                try { ForkInput::$method($value); self::fail('Invalid fork input accepted'); }
                catch (GitHubException $error) { self::assertSame(400, $error->status); }
            }
        }
    }
}
