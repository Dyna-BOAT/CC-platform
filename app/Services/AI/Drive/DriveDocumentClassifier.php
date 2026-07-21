<?php

namespace App\Services\AI\Drive;

class DriveDocumentClassifier
{
    /**
     * @return array{document_type: string, collection_key: string}
     */
    public function classify(string $path): array
    {
        $normalized = str_replace('\\', '/', $path);

        if (preg_match('#/4\.08(\.| |/)#u', $normalized) || str_contains($normalized, 'Izveštavanje')) {
            return ['document_type' => 'site_report', 'collection_key' => 'site_reports'];
        }

        if (preg_match('#/(Ugovor|Ugovori|1\.04|1\.03)#ui', $normalized)) {
            return ['document_type' => 'contract', 'collection_key' => 'contracts'];
        }

        if (str_starts_with($normalized, '3.0 Projektovanje') || str_contains($normalized, 'Projektovanje/')) {
            return ['document_type' => 'project_doc', 'collection_key' => 'documents'];
        }

        return ['document_type' => 'drive_document', 'collection_key' => 'documents'];
    }
}
