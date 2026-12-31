<?php

declare(strict_types=1);

namespace App\Http\CodeAnalysis;

use App\CodeAnalysis\AnalyzeCodebaseService;
use App\CodeAnalysis\Export\BuildWebExportService;
use App\CodeAnalysis\Demo\GetDemoCodebaseService;
use App\CodeAnalysis\Scan\ScanDirectoryService;
use App\Http\EndpointController;
use App\Http\HttpException;
use App\Http\Request;

final class AnalysisController extends EndpointController
{
    public const ROUTES = [
        '/api/analysis/demo' => 'analysisDemo',
        '/api/analysis/scan' => 'analysisScan',
        '/api/analysis/analyze' => 'analysisAnalyze',
        '/api/analysis/export' => 'analysisExport',
    ];

    public function analysisDemo(): array
    {
        $this->context->request->requireMethod('GET');
        $files = (new GetDemoCodebaseService())->getFiles();

        return ['graph' => (new AnalyzeCodebaseService())->analyze($files, 'demo-php-web')];
    }

    public function analysisScan(): array
    {
        $this->context->request->requireMethod('GET');
        $dir = $this->context->request->query('dir') ?? $this->context->request->query('cwd');
        if ($dir === null) {
            throw new HttpException('Thiếu tham số dir.', 400);
        }

        $resolved = $this->context->guard->resolve($dir);
        $scanned = (new ScanDirectoryService())->scan($resolved);
        $graph = (new AnalyzeCodebaseService())->analyze(
            $scanned['files'],
            $scanned['projectName'],
            $scanned['folders'],
        );

        return [
            'projectName' => $scanned['projectName'],
            'rootDir' => $scanned['rootDir'],
            'extraFolders' => $scanned['folders'],
            'truncated' => $scanned['truncated'],
            'graph' => $graph,
        ];
    }

    public function analysisAnalyze(): array
    {
        $this->context->request->requireMethod('POST');
        [$files, $projectName, $extraFolders] = $this->analysisPayload();

        return ['graph' => (new AnalyzeCodebaseService())->analyze($files, $projectName, $extraFolders)];
    }

    public function analysisExport(): array
    {
        $this->context->request->requireMethod('POST');
        [$files, $projectName, $extraFolders] = $this->analysisPayload();
        $graph = (new AnalyzeCodebaseService())->analyze($files, $projectName, $extraFolders);

        return (new BuildWebExportService())->build($graph);
    }

    private function analysisPayload(): array
    {
        $body = $this->context->request->json(Request::MAX_ANALYSIS_BODY);
        if (!isset($body['files']) || !is_array($body['files']) || !array_is_list($body['files'])) {
            throw new HttpException('Thiếu danh sách files hợp lệ.', 400);
        }

        $projectName = isset($body['projectName']) && is_string($body['projectName']) && $body['projectName'] !== ''
            ? $body['projectName']
            : 'project';
        $extraFolders = [];
        if (isset($body['extraFolders']) && is_array($body['extraFolders'])) {
            foreach ($body['extraFolders'] as $folder) {
                if (is_string($folder)) {
                    $extraFolders[] = $folder;
                }
            }
        }

        return [$body['files'], $projectName, $extraFolders];
    }
}
