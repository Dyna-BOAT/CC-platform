<?php

namespace App\Services\ProjectAssistant;

class ProjectAssistantIzvestajiMerger
{
    /**
     * @param  list<array<string, mixed>>  $dbReports
     * @param  list<array<string, mixed>>  $driveDocs
     * @return list<array<string, mixed>>
     */
    public function merge(array $dbReports, array $driveDocs): array
    {
        $merged = [];

        foreach ($dbReports as $report) {
            $key = md5((string) ($report['id'] ?? json_encode($report)));
            $merged[$key] = array_merge($report, ['source' => 'db']);
        }

        foreach ($driveDocs as $doc) {
            $key = md5((string) ($doc['path'] ?? $doc['name'] ?? json_encode($doc)));
            if (! isset($merged[$key])) {
                $merged[$key] = array_merge($doc, ['source' => 'drive']);
            }
        }

        return array_values($merged);
    }
}
