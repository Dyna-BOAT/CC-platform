<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

$source = $argv[1] ?? dirname(__DIR__).'/docs/AI_CONSTRUCTION_DOCUMENT_INTELLIGENCE_PLAN.md';
$target = $argv[2] ?? dirname(__DIR__).'/docs/AI_CONSTRUCTION_DOCUMENT_INTELLIGENCE_PLAN.docx';

$markdown = file_get_contents($source);
if ($markdown === false) {
    throw new RuntimeException('Markdown plan nije pronađen.');
}

$word = new PhpWord();
$word->setDefaultFontName('Arial');
$word->setDefaultFontSize(10);
$section = $word->addSection([
    'marginTop' => 900,
    'marginBottom' => 900,
    'marginLeft' => 1000,
    'marginRight' => 1000,
]);

$word->addTitleStyle(1, ['name' => 'Arial', 'size' => 20, 'bold' => true, 'color' => '17365D'], ['alignment' => Jc::CENTER]);
$word->addTitleStyle(2, ['name' => 'Arial', 'size' => 15, 'bold' => true, 'color' => '1F4E79'], ['spaceBefore' => 240, 'spaceAfter' => 100]);
$word->addTitleStyle(3, ['name' => 'Arial', 'size' => 12, 'bold' => true, 'color' => '365F91'], ['spaceBefore' => 180, 'spaceAfter' => 80]);

$inCode = false;
$lines = preg_split('/\R/', $markdown) ?: [];

foreach ($lines as $line) {
    $trimmed = trim($line);

    if (str_starts_with($trimmed, '```')) {
        $inCode = ! $inCode;
        continue;
    }

    if ($inCode) {
        $section->addText($line, ['name' => 'Courier New', 'size' => 8, 'color' => '444444'], ['spaceAfter' => 0]);
        continue;
    }

    if ($trimmed === '' || $trimmed === '---') {
        continue;
    }

    if (str_starts_with($trimmed, '# ')) {
        $section->addTitle(trim(substr($trimmed, 2)), 1);
        continue;
    }

    if (str_starts_with($trimmed, '## ')) {
        $section->addTitle(trim(substr($trimmed, 3)), 2);
        continue;
    }

    if (str_starts_with($trimmed, '### ')) {
        $section->addTitle(trim(substr($trimmed, 4)), 3);
        continue;
    }

    if (preg_match('/^\d+\.\s+(.*)$/', $trimmed, $matches)) {
        $section->addListItem(stripMarkdown($matches[1]), 0, ['name' => 'Arial', 'size' => 10], ['listType' => 7]);
        continue;
    }

    if (str_starts_with($trimmed, '- ')) {
        $section->addListItem(stripMarkdown(substr($trimmed, 2)), 0, ['name' => 'Arial', 'size' => 10], ['listType' => 3]);
        continue;
    }

    if (str_starts_with($trimmed, '> ')) {
        $section->addText(stripMarkdown(substr($trimmed, 2)), ['italic' => true, 'color' => '365F91'], ['indentation' => ['left' => 360], 'spaceAfter' => 100]);
        continue;
    }

    if (str_starts_with($trimmed, '|')) {
        $section->addText(stripMarkdown($trimmed), ['name' => 'Arial', 'size' => 9], ['spaceAfter' => 20]);
        continue;
    }

    $section->addText(stripMarkdown($trimmed), ['name' => 'Arial', 'size' => 10], ['spaceAfter' => 90]);
}

$writer = IOFactory::createWriter($word, 'Word2007');
$writer->save($target);
echo $target.PHP_EOL;

function stripMarkdown(string $value): string
{
    $value = preg_replace('/\[([^\]]+)\]\([^\)]+\)/', '$1', $value) ?? $value;
    $value = preg_replace('/\*\*([^*]+)\*\*/', '$1', $value) ?? $value;
    $value = preg_replace('/`([^`]+)`/', '$1', $value) ?? $value;

    return trim($value);
}
