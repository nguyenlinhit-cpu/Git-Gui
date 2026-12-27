<?php

declare(strict_types=1);

namespace App\CodebaseAnalysis;

// Recursively scans a local project directory into files and folder paths (preserving exact structure).
final class ScanDirectoryService
{
    public const MAX_FILES = 2000;
    public const MAX_FILE_BYTES = 512 * 1024;

    /**
     * @return array{
     *     projectName: string,
     *     rootDir: string,
     *     files: list<array{path: string, content: string, size: int, isBinary: bool}>,
     *     folders: list<string>,
     *     truncated: bool
     * }
     */
    public function scan(string $rootDir): array
    {
        if (trim($rootDir) === '') {
            throw new \InvalidArgumentException('Thiếu đường dẫn thư mục để quét');
        }

        $absRoot = realpath($rootDir);
        if ($absRoot === false || !is_dir($absRoot)) {
            throw new \RuntimeException("Không phải thư mục: {$rootDir}");
        }

        $files = [];
        $folders = [];
        $truncated = false;
        $this->walk($absRoot, $absRoot, $files, $folders, $truncated);

        return [
            'projectName' => basename($absRoot),
            'rootDir' => $absRoot,
            'files' => $files,
            'folders' => $folders,
            'truncated' => $truncated,
        ];
    }

    /**
     * @param list<array{path: string, content: string, size: int, isBinary: bool}> $files
     * @param list<string> $folders
     */
    private function walk(string $absRoot, string $currentDir, array &$files, array &$folders, bool &$truncated): void
    {
        if (count($files) >= self::MAX_FILES) {
            $truncated = true;
            return;
        }

        $entries = @scandir($currentDir);
        if (!is_array($entries)) {
            return;
        }

        $rootPrefix = rtrim($absRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $rootPrefixLen = strlen($rootPrefix);

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (count($files) >= self::MAX_FILES) {
                $truncated = true;
                return;
            }

            $fullPath = $currentDir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($fullPath)) {
                continue;
            }

            $relPath = str_replace('\\', '/', substr($fullPath, $rootPrefixLen));
            if (is_dir($fullPath)) {
                if (isset(PathUtils::IGNORED_DIRS[$entry])) {
                    continue;
                }
                if ($relPath !== '') {
                    $folders[] = $relPath;
                }
                $this->walk($absRoot, $fullPath, $files, $folders, $truncated);
            } elseif (is_file($fullPath)) {
                $size = @filesize($fullPath);
                if ($size === false) {
                    continue;
                }
                $binary = PathUtils::isBinaryFile($relPath);
                $content = '';
                if (!$binary && $size <= self::MAX_FILE_BYTES) {
                    $read = @file_get_contents($fullPath);
                    if (is_string($read)) {
                        if (str_contains($read, "\0")) {
                            $binary = true;
                        } else {
                            $content = $read;
                        }
                    }
                }
                $files[] = [
                    'path' => $relPath,
                    'content' => $content,
                    'size' => $size,
                    'isBinary' => $binary,
                ];
            }
        }
    }
}
