<?php

namespace App\Services\AI\Drive\Extractors;

use PhpOffice\PhpWord\Element\AbstractElement;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;

class DocxTextExtractor
{
    public function supports(string $extension): bool
    {
        return in_array(strtolower($extension), ['doc', 'docx', 'odt'], true);
    }

    public function extract(string $path): string
    {
        $phpWord = WordIOFactory::load($path);
        $parts = [];

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $chunk = $this->extractElementText($element);
                if ($chunk !== '') {
                    $parts[] = $chunk;
                }
            }
        }

        return trim(implode("\n", $parts));
    }

    private function extractElementText(mixed $element): string
    {
        if ($element instanceof Text) {
            return trim($element->getText() ?? '');
        }

        if ($element instanceof TextRun) {
            $parts = [];
            foreach ($element->getElements() as $child) {
                $text = $this->extractElementText($child);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }

            return trim(implode('', $parts));
        }

        if ($element instanceof Table) {
            $rows = [];
            foreach ($element->getRows() as $row) {
                $cells = [];
                foreach ($row->getCells() as $cell) {
                    $cellParts = [];
                    foreach ($cell->getElements() as $cellElement) {
                        $text = $this->extractElementText($cellElement);
                        if ($text !== '') {
                            $cellParts[] = $text;
                        }
                    }
                    if ($cellParts !== []) {
                        $cells[] = trim(implode(' ', $cellParts));
                    }
                }
                if ($cells !== []) {
                    $rows[] = implode(' | ', $cells);
                }
            }

            return trim(implode("\n", $rows));
        }

        if ($element instanceof AbstractElement && method_exists($element, 'getElements')) {
            $parts = [];
            foreach ($element->getElements() as $child) {
                $text = $this->extractElementText($child);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }

            return trim(implode("\n", $parts));
        }

        return '';
    }
}
