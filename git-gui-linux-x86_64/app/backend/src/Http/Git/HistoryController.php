<?php

declare(strict_types=1);

namespace App\Http\Git;

use App\Git\Blame\BlameLine;
use App\Git\Blame\ReadLineAuthors;
use App\Git\Diff\CompareChanges;
use App\Git\History\LogEntry;
use App\Git\History\ReadCommitHistory;
use App\Http\EndpointController;
use App\Http\HttpException;

final class HistoryController extends EndpointController
{
    public const ROUTES = [
        '/api/log' => 'log',
        '/api/diff' => 'diff',
        '/api/blame' => 'blame',
    ];

    public function log(): array
    {
        $this->context->request->requireMethod('GET');
        $entries = (new ReadCommitHistory($this->context->repository()))->run(
            $this->context->request->queryInt('limit', 20),
            $this->context->request->queryInt('skip', 0),
            $this->context->request->query('revision'),
            $this->context->request->query('path'),
        );

        return ['commits' => array_map(static fn (LogEntry $entry): array => $entry->toArray(), $entries)];
    }

    public function diff(): array
    {
        $this->context->request->requireMethod('GET');

        return ['diff' => (new CompareChanges($this->context->repository()))->run(
            $this->context->request->query('mode') ?? 'worktree',
            $this->context->request->query('from'),
            $this->context->request->query('to'),
            $this->context->request->query('path'),
        )->toArray()];
    }

    public function blame(): array
    {
        $this->context->request->requireMethod('GET');
        $file = $this->context->request->query('file');
        if ($file === null) {
            throw new HttpException('Thiếu tham số file.');
        }

        $lines = (new ReadLineAuthors($this->context->repository()))->run(
            $file,
            $this->context->request->queryIntOrNull('lineStart'),
            $this->context->request->queryIntOrNull('lineEnd'),
            $this->context->request->query('revision'),
        );

        return ['lines' => array_map(static fn (BlameLine $line): array => $line->toArray(), $lines)];
    }
}
