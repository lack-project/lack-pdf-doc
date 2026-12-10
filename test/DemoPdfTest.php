<?php

declare(strict_types=1);

namespace Lack\PdfDoc\Test;

use Lack\PdfDoc\SimpleDocument;
use Lack\PdfDoc\Letter\LetterDocument;
use Lack\PdfDoc\Template\TemplateDocument;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DemoPdfTest extends TestCase
{
    private const OUTPUT_DIR = __DIR__ . '/../demo/generated';

    public static function setUpBeforeClass(): void
    {
        if (!is_dir(self::OUTPUT_DIR) && !mkdir(self::OUTPUT_DIR, 0777, true) && !is_dir(self::OUTPUT_DIR)) {
            throw new RuntimeException('Unable to create demo PDF output directory.');
        }
    }

    public function testGeneratesSimpleDocumentDemo(): void
    {
        $pdf = (new SimpleDocument())
            ->markdown(<<<'MARKDOWN'
# Demo-Dokument

Dieses PDF wird bei jedem Testlauf mit festen Beispieldaten erzeugt.

- Markdown-Überschrift
- Fließtext
- Aufzählung

**Stand der Beispieldaten:** 14.09.2026
MARKDOWN)
            ->toPdf();

        $this->writePdf('simple-document.pdf', $pdf);
    }

    public function testGeneratesLetterDemo(): void
    {
        $document = (new LetterDocument())
            ->recipientAddress("Erika Mustermann\nBeispielweg 10\n45130 Essen")
            ->markdown("# Ihr Schreiben\n\nVielen Dank für Ihre Nachricht.");
        $this->writePdf('letter.pdf', $document->toPdf());
    }

    public function testGeneratesInheritedTemplateDemo(): void
    {
        $dir = __DIR__ . '/../examples/templates';
        $document = TemplateDocument::fromTemplateFile($dir . '/letter.template.html', safe: true)
            ->fromMarkdownFile($dir . '/letter.md');

        $this->writePdf('letter-front-matter.pdf', $document->toPdf());
    }

    public function testGeneratesSvgImageDemo(): void
    {
        $document = (new SimpleDocument())
            ->imageBytes('star', '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20">'
                . '<polygon points="10,1 19,19 1,19" fill="#f5d343"/></svg>', 'image/svg+xml')
            ->html('<h1>SVG-Ressource</h1><img src="image:star" style="width:10mm">');
        $this->writePdf('svg-image.pdf', $document->toPdf());
    }

    public function testGeneratesWatermarkOnMultipageDocument(): void
    {
        $document = (new SimpleDocument())
            ->html('<p>First page</p><p style="page-break-before:always">Second page</p>')
            ->watermark('Anonymisierte Vorabversion');

        self::assertSame('Anonymisierte Vorabversion', $document->getWatermark()['text']);
        $pdf = $document->toPdf();
        self::assertSame(2, preg_match_all('#/Type\s*/Page\b#', $pdf));
        $this->writePdf('watermark.pdf', $pdf);

        $document->watermark('');
        self::assertNull($document->getWatermark());
    }

    private function writePdf(string $filename, string $pdf): void
    {
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertGreaterThan(1000, strlen($pdf));

        $path = self::OUTPUT_DIR . '/' . $filename;
        if (file_put_contents($path, $pdf) === false) {
            throw new RuntimeException('Unable to write demo PDF: ' . $path);
        }

        self::assertFileExists($path);
        self::assertGreaterThan(1000, filesize($path));
    }
}
