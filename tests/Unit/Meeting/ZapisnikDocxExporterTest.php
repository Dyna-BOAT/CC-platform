<?php

namespace Tests\Unit\Meeting;

use App\Models\MeetingZapisnik;
use App\Services\Meeting\ZapisnikDocxExporter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ZapisnikDocxExporterTest extends TestCase
{
    public function test_parse_theme_sections_accepts_numbered_and_colon_headings(): void
    {
        $exporter = new ZapisnikDocxExporter();
        $parsed = $exporter->parseThemeSections(
            "1. BZR\n- Kacige na objektu A & B\n\nFINANSIJE:\nProjekat X:\n- Uplata < rok"
        );

        $this->assertStringContainsString('Kacige na objektu A & B', $parsed['BZR'] ?? '');
        $this->assertStringContainsString('Uplata < rok', $parsed['FINANSIJE'] ?? '');
    }

    public function test_export_with_angle_bracket_participants_is_valid_docx(): void
    {
        $zapisnik = new MeetingZapisnik([
            'title' => 'Koordinacioni sastanak na gradilištu',
            'meeting_type' => 'koordinacioni',
            'meeting_number' => '008/26',
            'meeting_date' => '2026-08-11',
            'storage_location' => 'Server',
            'participants' => 'Ana Anić <ana@example.com>; Marko <marko@firma.rs>',
            'agenda' => "1. BZR\n2. FINANSIJE",
            'conclusions' => "BZR\n- Kacige na objektu A & B\n\nFINANSIJE\nProjekat X:\n- Uplata < rok",
            'action_items' => 'FINANSIJE — Ana — poslati situaciju — rok: 20.08.2026',
            'transcript' => 'Tok sastanka sačuvan.',
        ]);
        $zapisnik->id = 8;

        $path = (new ZapisnikDocxExporter())->exportToTempFile($zapisnik);
        $this->assertFileExists($path);

        try {
            $xml = $this->documentXml($path);
            $this->assertNotFalse(simplexml_load_string($xml));
            $this->assertStringNotContainsString('${', $xml);
            $this->assertStringContainsString('Kacige na objektu', $xml);
            $this->assertStringContainsString('ana@example.com', $xml);
            $this->assertStringContainsString('&amp;', $xml);
            $this->assertTrue(
                str_contains($xml, '&lt;ana@example.com&gt;')
                || str_contains($xml, 'ana@example.com')
            );
        } finally {
            @unlink($path);
        }
    }

    public function test_export_appends_attachments_section_at_end_of_word_document(): void
    {
        $dir = 'meeting-zapisnici/test/prilozi';
        Storage::disk('local')->makeDirectory($dir);
        $imagePath = $dir.'/test-prilog.png';
        Storage::disk('local')->put($imagePath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a4l8AAAAASUVORK5CYII='));

        $zapisnik = new MeetingZapisnik([
            'title' => 'Interni sastanak',
            'meeting_type' => 'interni',
            'meeting_date' => '2026-08-11',
            'agenda' => 'Tema 1',
            'conclusions' => 'Zaključak 1',
            'action_items' => 'Aktivnost 1',
            'attachments' => [[
                'disk_path' => $imagePath,
                'name' => 'test-prilog.png',
                'mime' => 'image/png',
            ]],
        ]);

        $path = (new ZapisnikDocxExporter())->exportToTempFile($zapisnik);

        try {
            $xml = $this->documentXml($path);
            $this->assertStringContainsString('Prilozi', $xml);
            $this->assertStringContainsString('test-prilog.png', $xml);
        } finally {
            @unlink($path);
            Storage::disk('local')->delete($imagePath);
            Storage::disk('local')->deleteDirectory('meeting-zapisnici/test');
        }
    }

    private function documentXml(string $path): string
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertIsString($xml);

        return $xml;
    }
}
