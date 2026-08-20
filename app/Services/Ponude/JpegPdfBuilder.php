<?php

namespace App\Services\Ponude;

/**
 * Skapa PDF od JPEG stranica (bez Imagick/FPDI).
 */
class JpegPdfBuilder
{
    /**
     * @param  list<string>  $jpegs  sirovi JPEG binari
     */
    public function fromJpegBinaries(array $jpegs): string
    {
        $pages = [];
        foreach ($jpegs as $bin) {
            $bin = (string) $bin;
            if ($bin === '') {
                continue;
            }
            $info = @getimagesizefromstring($bin);
            if ($info === false || empty($info[0]) || empty($info[1])) {
                continue;
            }
            $pages[] = [
                'data' => $bin,
                'w' => (int) $info[0],
                'h' => (int) $info[1],
            ];
        }
        if ($pages === []) {
            throw new \RuntimeException('Nema stranica za PDF.');
        }

        $objects = [];
        $objects[1] = null; // Catalog
        $objects[2] = null; // Pages
        $pageIds = [];
        $n = 2;

        foreach ($pages as $page) {
            $imgId = ++$n;
            $contentId = ++$n;
            $pageId = ++$n;
            $pageIds[] = $pageId;

            $wPt = round($page['w'] * 0.75, 2);
            $hPt = round($page['h'] * 0.75, 2);
            $len = strlen($page['data']);

            $objects[$imgId] = "<< /Type /XObject /Subtype /Image /Width {$page['w']} /Height {$page['h']} "
                ."/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length {$len} >>\n"
                ."stream\n{$page['data']}\nendstream";

            $content = "q\n{$wPt} 0 0 {$hPt} 0 0 cm\n/Im0 Do\nQ\n";
            $clen = strlen($content);
            $objects[$contentId] = "<< /Length {$clen} >>\nstream\n{$content}endstream";

            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$wPt} {$hPt}] "
                ."/Resources << /XObject << /Im0 {$imgId} 0 R >> /ProcSet [/PDF /ImageC] >> "
                ."/Contents {$contentId} 0 R >>";
        }

        $kids = implode(' ', array_map(static fn ($id) => $id.' 0 R', $pageIds));
        $count = count($pageIds);
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = "<< /Type /Pages /Kids [{$kids}] /Count {$count} >>";

        ksort($objects, SORT_NUMERIC);
        $out = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($out);
            $out .= $id." 0 obj\n".$body."\nendobj\n";
        }
        $xrefPos = strlen($out);
        $maxId = max(array_keys($objects));
        $out .= 'xref\n0 '.($maxId + 1)."\n";
        $out .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $out .= "trailer\n<< /Size ".($maxId + 1)." /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $out;
    }
}
