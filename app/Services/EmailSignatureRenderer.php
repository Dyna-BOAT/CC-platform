<?php

namespace App\Services;

use App\Models\EmailSignatureTemplate;

/**
 * Generise HTML i plain-text reprezentaciju trenutno aktivnog
 * "company footer" sablona koji se dodaje na kraj svakog mejla.
 */
class EmailSignatureRenderer
{
    /**
     * HTML blok sa slikama, mesecnim paragrafom i Learn-more linkom.
     * Vraca prazan string ako nema aktivnog sablona.
     */
    public function renderHtml(?EmailSignatureTemplate $template = null): string
    {
        $template = $template ?: EmailSignatureTemplate::active();
        if (!$template) {
            return '';
        }

        $headerUrl = $template->headerImageUrl();
        $footerUrl = $template->footerImageUrl();
        $body = trim((string) $template->body_html);
        $linkText = trim((string) $template->learn_more_text);
        $linkUrl = trim((string) $template->learn_more_url);

        $html = '<div style="margin-top:18px;padding-top:12px;border-top:1px solid #e9ecef;'
            . 'font-family:Segoe UI,Arial,Noto Sans,DejaVu Sans,sans-serif;font-size:13px;line-height:1.5;color:#212529;">';

        if ($headerUrl) {
            $safe = e($headerUrl);
            $html .= '<div style="margin:0 0 10px 0;">'
                . '<img src="' . $safe . '" alt="" style="max-width:520px;height:auto;display:block;border:0;outline:none;text-decoration:none;" />'
                . '</div>';
        }

        if ($body !== '') {
            $html .= '<div style="margin:0 0 10px 0;">' . $this->sanitizeBody($body) . '</div>';
        }

        if ($linkUrl !== '') {
            $safeUrl = e($linkUrl);
            $label = $linkText !== '' ? $linkText : 'Learn more';
            $html .= '<div style="margin:0 0 10px 0;">'
                . e($label) . ' '
                . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" style="color:#0d6efd;">' . $safeUrl . '</a>'
                . '</div>';
        }

        if ($footerUrl) {
            $safe = e($footerUrl);
            $html .= '<div style="margin:0;">'
                . '<img src="' . $safe . '" alt="" style="max-width:520px;height:auto;display:block;border:0;outline:none;text-decoration:none;" />'
                . '</div>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * Plain-tekst varijanta sablona za multipart/alternative.
     */
    public function renderPlain(?EmailSignatureTemplate $template = null): string
    {
        $template = $template ?: EmailSignatureTemplate::active();
        if (!$template) {
            return '';
        }

        $lines = [];
        $body = trim((string) $template->body_html);
        if ($body !== '') {
            $plain = strip_tags(preg_replace('~<br\s*/?\s*>~i', "\n", $body) ?? $body);
            $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $lines[] = trim($plain);
        }

        $linkUrl = trim((string) $template->learn_more_url);
        if ($linkUrl !== '') {
            $linkText = trim((string) $template->learn_more_text);
            $label = $linkText !== '' ? $linkText : 'Learn more';
            $lines[] = $label . ' ' . $linkUrl;
        }

        if (empty($lines)) {
            return '';
        }

        return "\n\n--\n" . implode("\n\n", $lines);
    }

    /**
     * Filtriraj nedozvoljene tagove iz body_html unosa.
     */
    private function sanitizeBody(string $html): string
    {
        // dozvoljeni inline tagovi za formatiranje paragrafa
        $allowed = '<p><br><strong><b><em><i><u><span><a><ul><ol><li>';
        return strip_tags($html, $allowed);
    }
}
