<?php

declare(strict_types=1);

namespace App\GitHub;

use App\Shared\ProcessException;
use App\Shared\ProcessRunner;

// Chạy lệnh `gh` qua ProcessRunner (tắt prompt tương tác và màu ANSI).
final class GhRunner
{
    private ProcessRunner $processRunner;

    public function __construct(
        private string $ghPath,
        private int $defaultTimeout = 30,
        ?ProcessRunner $processRunner = null,
    ) {
        $this->processRunner = $processRunner ?? new ProcessRunner();
    }

    /**
     * @param list<string> $args
     * @throws GhException khi không chạy được hoặc quá thời gian chờ
     */
    public function run(array $args, ?string $cwd = null, ?int $timeout = null): GhResult
    {
        try {
            $result = $this->processRunner->run(
                $this->ghPath,
                $args,
                $cwd,
                $timeout ?? $this->defaultTimeout,
                [
                    'LC_ALL' => 'C',
                    'GH_PROMPT_DISABLED' => '1',
                    'NO_COLOR' => '1',
                ],
                'gh',
            );
        } catch (ProcessException $ex) {
            throw new GhException($ex->getMessage(), $ex->exitCode, $ex->stderr, $ex);
        }

        return new GhResult($result->stdout, $result->stderr, $result->exitCode);
    }
}
