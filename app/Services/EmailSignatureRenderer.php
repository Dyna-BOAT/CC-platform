<?php

namespace App\Services;

use App\Models\EmailSignatureTemplate;
use App\Models\User;

class EmailSignatureRenderer
{
    private const DEFAULT_GREETING = 'S poštovanjem,';

    /** Zajednička širina bloka potpisa i velike slike. */
    public const CONTENT_WIDTH_PX = 520;

    /** Logo (gornja slika). */
    public const LOGO_WIDTH_PX = 280;

    private const DEFAULT_COMPANY_NAME = 'STRUCTURA CONCEPT doo';

    private const DEFAULT_COMPANY_ADDRESS = 'Južni bulevar 84, 11000 Belgrade';

    private const DEFAULT_COMPANY_WEBSITE = 'www.structuraconcept.com';

    private const FONT_STACK = '"Segoe UI", Tahoma, Arial, "Helvetica Neue", Helvetica, sans-serif';

    private const DEFAULT_ACCENT = '#7B3F9E';

    public static function fontFamilyCss(): string
    {
        return self::FONT_STACK;
    }

    private function blockStyle(): string
    {
        return $this->contentWidthStyle() . $this->baseTextStyle();
    }

    private function contentWidthStyle(): string
    {
        return 'max-width:' . self::CONTENT_WIDTH_PX . 'px;width:100%;';
    }

    private function logoImageStyle(): string
    {
        return 'max-width:' . self::LOGO_WIDTH_PX . 'px;width:100%;height:auto;display:block;border:0;outline:none;text-decoration:none;';
    }

    private function heroImageStyle(): string
    {
        return 'max-width:' . self::CONTENT_WIDTH_PX . 'px;width:100%;height:auto;display:block;border:0;outline:none;text-decoration:none;';
    }

    private function baseTextStyle(): string
    {
        return 'font-family:' . self::FONT_STACK . ';font-size:13px;line-height:1.5;color:#212529;';
    }

    /**
     * Redosled: logo → nalog → firma → HR → naslov → tekst → learn more → velika slika.
     * Pozdrav (email_greeting) ide ispred potpisa u MailService, ne ovde.
     */
    public function renderHtml(?User $user, ?EmailSignatureTemplate $template = null): string
    {
        $template = $template ?: EmailSignatureTemplate::active();
        if (!$user && !$template) {
            return '';
        }

        $accent = self::DEFAULT_ACCENT;
        $headerUrl = $template ? $template->headerImageUrl() : null;
        $footerUrl = $template ? $template->footerImageUrl() : null;
        $bodyTitle = $template ? trim((string) $template->body_title) : '';
        $body = $template ? trim((string) $template->body_html) : '';
        $linkText = $template ? trim((string) $template->learn_more_text) : '';
        $linkUrl = $template ? trim((string) $template->learn_more_url) : '';

        $html = '<div lang="sr" style="margin-top:18px;padding-top:12px;border-top:1px solid #e9ecef;'
            . $this->blockStyle() . '">';

        // 1. Logo
        if ($headerUrl) {
            $safe = e($headerUrl);
            $html .= '<div style="margin:0 0 12px 0;' . $this->contentWidthStyle() . '">'
                . '<img src="' . $safe . '" alt="Structura Concept" style="' . $this->logoImageStyle() . '" />'
                . '</div>';
        }

        // 2. Lični deo iz naloga
        if ($user) {
            $userBlock = $this->renderUserContactHtml($user, $accent);
            if ($userBlock !== '') {
                $html .= $userBlock;
            } elseif (trim((string) ($user->email_signature ?? '')) !== '') {
                $html .= '<div style="margin:0 0 12px 0;white-space:normal;' . $this->contentWidthStyle() . '">'
                    . nl2br(e(trim($user->email_signature)), false)
                    . '</div>';
            }
        }

        // 3. Podaci o firmi (jedan red)
        $companyBlock = $this->renderCompanyLineHtml($template, $accent);
        if ($companyBlock !== '') {
            $html .= $companyBlock;
        }

        // 4. HR pre mesečnog sadržaja
        if ($bodyTitle !== '' || $body !== '' || $linkUrl !== '' || $footerUrl) {
            $html .= '<div style="margin:14px 0;' . $this->contentWidthStyle() . '">'
                . '<div style="border-top:1px solid #bdbdbd;height:0;line-height:0;font-size:0;">&nbsp;</div>'
                . '</div>';
        }

        // 5. Naslov mesečnog teksta
        if ($bodyTitle !== '') {
            $html .= '<div style="margin:0 0 8px 0;font-size:14px;font-weight:700;line-height:1.4;'
                . $this->contentWidthStyle() . $this->baseTextStyle() . '">'
                . e($bodyTitle)
                . '</div>';
        }

        // 6. Tekst
        if ($body !== '') {
            $html .= '<div style="margin:0 0 12px 0;' . $this->contentWidthStyle() . $this->baseTextStyle() . '">'
                . $this->sanitizeBody($body)
                . '</div>';
        }

        // 7. Learn more (pre velike slike)
        if ($linkUrl !== '') {
            $html .= $this->renderLearnMoreHtml($linkText, $linkUrl, $accent);
        }

        // 8. Velika slika
        if ($footerUrl) {
            $safe = e($footerUrl);
            $html .= '<div style="margin:0;' . $this->contentWidthStyle() . '">'
                . '<img src="' . $safe . '" alt="" style="' . $this->heroImageStyle() . '" />'
                . '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    public function renderPlain(?User $user, ?EmailSignatureTemplate $template = null): string
    {
        $template = $template ?: EmailSignatureTemplate::active();
        if (!$user && !$template) {
            return '';
        }

        $sections = [];

        if ($user) {
            $contact = $this->renderUserContactPlain($user);
            if ($contact !== '') {
                $sections[] = $contact;
            } elseif (trim((string) ($user->email_signature ?? '')) !== '') {
                $sections[] = trim($user->email_signature);
            }
        }

        if ($template) {
            $companyPlain = $this->renderCompanyLinePlain($template);
            if ($companyPlain !== '') {
                $sections[] = $companyPlain;
            }

            $bodyTitle = trim((string) $template->body_title);
            if ($bodyTitle !== '') {
                $sections[] = $bodyTitle;
            }

            $body = trim((string) $template->body_html);
            if ($body !== '') {
                $plain = strip_tags(preg_replace('~<br\s*/?\s*>~i', "\n", $body) ?? $body);
                $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $sections[] = trim($plain);
            }

            $linkUrl = trim((string) $template->learn_more_url);
            if ($linkUrl !== '') {
                $linkText = trim((string) $template->learn_more_text);
                $label = $linkText !== '' ? $linkText : 'Learn more:';
                if (!str_ends_with($label, ':')) {
                    $label .= ':';
                }
                $sections[] = $label . ' ' . $linkUrl;
            }
        }

        if ($sections === []) {
            return '';
        }

        return "\n\n--\n" . implode("\n\n", $sections);
    }

    /**
     * Pozdrav za ubacivanje pre potpisa u telo mejla (van bloka potpisa).
     */
    public function renderGreetingHtml(?User $user): string
    {
        $greeting = $this->resolveGreeting($user);
        if ($greeting === '') {
            return '';
        }

        return '<div style="margin:12px 0 0 0;' . $this->blockStyle() . '">'
            . nl2br(e($greeting), false)
            . '</div>';
    }

    public function renderGreetingPlain(?User $user): string
    {
        $greeting = $this->resolveGreeting($user);

        return $greeting !== '' ? $greeting : '';
    }

    private function renderCompanyLineHtml(?EmailSignatureTemplate $template, string $accent): string
    {
        $name = trim((string) ($template?->company_name ?? '')) ?: self::DEFAULT_COMPANY_NAME;
        $address = trim((string) ($template?->company_address ?? '')) ?: self::DEFAULT_COMPANY_ADDRESS;
        $website = trim((string) ($template?->company_website ?? '')) ?: self::DEFAULT_COMPANY_WEBSITE;
        $websiteUrl = $this->normalizeWebsiteUrl($website);

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" '
            . 'style="margin:0 0 12px 0;border-collapse:collapse;table-layout:fixed;' . $this->blockStyle() . '">'
            . '<tr>'
            . '<td style="width:33%;padding:0 8px 0 0;vertical-align:top;font-weight:600;">' . e($name) . '</td>'
            . '<td style="width:34%;padding:0 8px;vertical-align:top;text-align:center;">' . e($address) . '</td>'
            . '<td style="width:33%;padding:0 0 0 8px;vertical-align:top;text-align:right;">'
            . '<a href="' . e($websiteUrl) . '" target="_blank" rel="noopener noreferrer" '
            . 'style="color:' . e($accent) . ';text-decoration:underline;">' . e($website) . '</a>'
            . '</td>'
            . '</tr>'
            . '</table>';
    }

    private function renderCompanyLinePlain(?EmailSignatureTemplate $template): string
    {
        $name = trim((string) ($template?->company_name ?? '')) ?: self::DEFAULT_COMPANY_NAME;
        $address = trim((string) ($template?->company_address ?? '')) ?: self::DEFAULT_COMPANY_ADDRESS;
        $website = trim((string) ($template?->company_website ?? '')) ?: self::DEFAULT_COMPANY_WEBSITE;

        return $name . '          ' . $address . '          ' . $website;
    }

    private function renderLearnMoreHtml(string $linkText, string $linkUrl, string $accent): string
    {
        $safeUrl = e($linkUrl);
        $label = $linkText !== '' ? $linkText : 'Learn more:';
        if (!str_ends_with($label, ':')) {
            $label .= ':';
        }

        $href = e($this->normalizeWebsiteUrl($linkUrl));
        $displayUrl = e($linkUrl);

        return '<div style="margin:0 0 12px 0;' . $this->contentWidthStyle() . $this->baseTextStyle() . '">'
            . '<span style="color:#212529;">' . e($label) . '</span> '
            . '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" '
            . 'style="color:' . e($accent) . ';text-decoration:underline;">' . $displayUrl . '</a>'
            . '</div>';
    }

    private function normalizeWebsiteUrl(string $website): string
    {
        $website = trim($website);
        if ($website === '') {
            return 'https://structuraconcept.com';
        }
        if (preg_match('~^https?://~i', $website)) {
            return $website;
        }

        return 'https://' . ltrim($website, '/');
    }

    public function renderUserContactHtml(User $user, string $accent = self::DEFAULT_ACCENT): string
    {
        $name = trim((string) ($user->name ?? ''));
        $titula = trim((string) ($user->signature_titula ?? ''));
        $phone = trim((string) ($user->signature_phone ?? ''));
        $email = trim((string) ($user->email ?? ''));

        if ($name === '' && $titula === '' && $phone === '' && $email === '') {
            return '';
        }

        $cells = [];
        if ($name !== '') {
            $cells[] = '<td style="padding:4px 12px 4px 0;vertical-align:top;white-space:nowrap;">'
                . $this->formatNameHtml($name)
                . '</td>';
        }
        if ($titula !== '') {
            $cells[] = '<td style="padding:4px 12px 4px 0;vertical-align:top;">' . e($titula) . '</td>';
        }
        if ($phone !== '') {
            $cells[] = '<td style="padding:4px 12px 4px 0;vertical-align:top;white-space:nowrap;">'
                . $this->formatPhoneHtml($phone)
                . '</td>';
        }
        if ($email !== '') {
            $safeEmail = e($email);
            $cells[] = '<td style="padding:4px 0;vertical-align:top;">'
                . '<a href="mailto:' . $safeEmail . '" style="color:' . e($accent) . ';text-decoration:underline;">'
                . $safeEmail . '</a></td>';
        }

        if ($cells === []) {
            return '';
        }

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" '
            . 'style="margin:0 0 12px 0;border-collapse:collapse;' . $this->blockStyle() . '">'
            . '<tr>' . implode('', $cells) . '</tr>'
            . '</table>';
    }

    private function renderUserContactPlain(User $user): string
    {
        $parts = array_filter([
            trim((string) ($user->name ?? '')),
            trim((string) ($user->signature_titula ?? '')),
            trim((string) ($user->signature_phone ?? '')),
            trim((string) ($user->email ?? '')),
        ], fn ($v) => $v !== '');

        return implode(' | ', $parts);
    }

    private function formatNameHtml(string $name): string
    {
        $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts || count($parts) === 0) {
            return '<strong>' . e($name) . '</strong>';
        }

        $first = array_shift($parts);
        $rest = implode(' ', $parts);
        $html = '<span style="background-color:#fff3cd;padding:0 2px;"><strong>' . e($first) . '</strong></span>';
        if ($rest !== '') {
            $html .= ' <strong>' . e($rest) . '</strong>';
        }

        return $html;
    }

    private function formatPhoneHtml(string $phone): string
    {
        if (preg_match('~^(\+\(\d+\)\s*)(.+)$~u', $phone, $m)) {
            return e($m[1]) . '<strong>' . e(trim($m[2])) . '</strong>';
        }

        return '<strong>' . e($phone) . '</strong>';
    }

    private function resolveGreeting(?User $user): string
    {
        $custom = $user ? trim((string) ($user->email_greeting ?? '')) : '';
        if ($custom !== '') {
            return $custom;
        }

        return self::DEFAULT_GREETING;
    }

    private function sanitizeBody(string $html): string
    {
        $allowed = '<p><br><strong><b><em><i><u><span><a><ul><ol><li>';

        return strip_tags($html, $allowed);
    }
}
