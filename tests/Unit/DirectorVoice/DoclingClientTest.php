<?php

namespace Tests\Unit\DirectorVoice;

use App\Services\AI\Docling\DoclingClient;
use App\Services\AI\Docling\DoclingException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DoclingClientTest extends TestCase
{
    public function test_converts_pdf_and_returns_text_for_speech(): void
    {
        config()->set('ai.docling.enabled', true);
        config()->set('ai.docling.base_url', 'http://docling.test');

        Http::fake([
            'http://docling.test/v1/convert/file' => Http::response([
                'document' => [
                    'filename' => 'ponuda.pdf',
                    'text_content' => 'Ponuda za cement 12.000 evra.',
                    'md_content' => '# Ponuda\n\nPonuda za cement **12.000** evra.',
                ],
                'status' => 'success',
            ]),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'docling_pdf_');
        file_put_contents($path, '%PDF test');

        try {
            $result = app(DoclingClient::class)->convertFile($path, 'ponuda.pdf');
        } finally {
            @unlink($path);
        }

        $this->assertSame('Ponuda za cement 12.000 evra.', $result['text']);
        $this->assertSame('docling', $result['source']);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://docling.test/v1/convert/file'
                && str_contains($request->body(), 'to_formats');
        });
    }

    public function test_falls_back_to_markdown_when_text_empty(): void
    {
        $client = app(DoclingClient::class);
        $parsed = $client->parseResponse([
            'document' => [
                'text_content' => '',
                'md_content' => '',
            ],
        ]);

        $this->assertSame('', $parsed['text']);
        $plain = $client->markdownToPlain("## Naslov\n\n- **stavka**");
        $this->assertStringContainsString('Naslov', $plain);
        $this->assertStringContainsString('stavka', $plain);
        $this->assertStringNotContainsString('##', $plain);
        $this->assertStringNotContainsString('**', $plain);
    }

    public function test_unreachable_service_raises_docling_exception(): void
    {
        config()->set('ai.docling.enabled', true);
        config()->set('ai.docling.base_url', 'http://docling.test');

        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection refused');
        });

        $path = tempnam(sys_get_temp_dir(), 'docling_pdf_');
        file_put_contents($path, '%PDF test');

        try {
            app(DoclingClient::class)->convertFile($path, 'ponuda.pdf');
            $this->fail('Očekivana je Docling greška.');
        } catch (DoclingException $e) {
            $this->assertSame('unreachable', $e->reason);
        } finally {
            @unlink($path);
        }
    }
}
