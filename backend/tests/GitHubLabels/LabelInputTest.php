<?php

declare(strict_types=1);
namespace Tests\GitHubLabels;
use App\GitHub\Labels\LabelInput;
use App\GitHub\GitHubException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class LabelInputTest extends TestCase
{
    public static function badInputs(): array
    {
        return [['', 'abcdef', ''], ['Valid', 'red', ''], ['Valid', 'abcdef', str_repeat('ệ', 101)], ["bad\0name", 'abcdef', ''], [str_repeat('a', 51), 'abcdef', '']];
    }
    #[DataProvider('badInputs')]
    public function testInvalidInputIsRejected(string $name, string $color, string $description): void
    {
        $this->expectException(GitHubException::class);LabelInput::payload($name, $color, $description);
    }
    public function testUnicodeDescriptionLimitCountsCharacters(): void
    {
        self::assertSame(str_repeat('ệ', 100), LabelInput::payload('Valid', '#ABCDEF', str_repeat('ệ', 100))['description']);
    }
}
