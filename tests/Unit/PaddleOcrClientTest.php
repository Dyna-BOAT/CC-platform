<?php

namespace Tests\Unit;

use App\Services\AI\Ocr\PaddleOcrClient;
use App\Services\AI\Ocr\PaddleOcrException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaddleOcrClientTest extends TestCase
{
    public function test_sends_page_range_and_returns_page_payloads(): void
    {
        config()->set('ai.paddleocr.enabled', true);
        config()->set('ai.paddleocr.base_url', 'http://ocr.test');

        Http::fake([
            'http://ocr.test/ocr' => Http::response([
                'text' => "--- strana 21 ---\nIskop",
                'pages_total' => 448,
                'pages_ocr' => 2,
                'char_count' => 25,
                'truncated' => true,
                'pages' => [
                    ['page' => 21, 'text' => 'Iskop', 'lines' => ['Iskop']],
                    ['page' => 22, 'text' => 'Nasipanje', 'lines' => ['Nasipanje']],
                ],
            ]),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'ocr_pdf_');
        file_put_contents($path, '%PDF test');

        try {
            $result = app(PaddleOcrClient::class)->ocrFile($path, 'normativi.pdf', [
                'start_page' => 21,
                'end_page' => 22,
                'max_pages' => 2,
                'include_pages' => true,
                'lang' => 'latin',
            ]);
        } finally {
            @unlink($path);
        }

        $this->assertSame(448, $result['pages_total']);
        $this->assertSame(21, $result['pages'][0]['page']);
        $this->assertSame('Nasipanje', $result['pages'][1]['text']);

        Http::assertSent(function (Request $request): bool {
            $body = $request->body();

            return $request->url() === 'http://ocr.test/ocr'
                && str_contains($body, 'start_page')
                && str_contains($body, '21')
                && str_contains($body, 'end_page')
                && str_contains($body, '22')
                && str_contains($body, 'include_pages');
        });
    }

    public function test_http_503_is_reported_as_temporary_busy_state(): void
    {
        config()->set('ai.paddleocr.enabled', true);
        config()->set('ai.paddleocr.base_url', 'http://ocr.test');

        Http::fake([
            'http://ocr.test/ocr' => Http::response(
                ['detail' => 'OCR je zauzet. Probaj ponovo za trenutak.'],
                503
            ),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'ocr_pdf_');
        file_put_contents($path, '%PDF test');

        try {
            app(PaddleOcrClient::class)->ocrFile($path, 'normativi.pdf');
            $this->fail('Očekivana je PaddleOCR busy greška.');
        } catch (PaddleOcrException $e) {
            $this->assertSame('busy', $e->reason);
        } finally {
            @unlink($path);
        }
    }
}
