<?php

declare(strict_types=1);

namespace Lack\PdfDoc\Test;

use Dompdf\Dompdf;
use Dompdf\Frame;
use Lack\PdfDoc\Core\DocumentParser;
use Lack\PdfDoc\Letter\LetterConfig;
use Lack\PdfDoc\Letter\LetterDocument;
use Lack\PdfDoc\Resource\ImageSource;
use Lack\PdfDoc\SimpleDocument;
use Lack\PdfDoc\Template\TemplateDocument;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DocumentParserTest extends TestCase
{
    public function testProducesUtf8HtmlAndCssMargins(): void
    {
        $html = (new DocumentParser())->parse((new SimpleDocument())->markdown('Grüße'));

        self::assertStringStartsWith('<!DOCTYPE html>', $html);
        self::assertStringContainsString('<meta charset="UTF-8">', $html);
        self::assertStringContainsString('@page { margin: 15mm 15mm 15mm 15mm; }', $html);
        self::assertStringContainsString('font-family: "dejavu sans"', $html);
        self::assertStringContainsString('Grüße', $html);
    }

    public function testLetterMarginsFooterAndOptionalLogo(): void
    {
        $config = LetterConfig::fromArray([
            'layout' => ['pageTop' => '12mm', 'pageRight' => '18mm', 'pageBottom' => '24mm'],
            'footer' => ['company' => 'Example GmbH'],
        ]);
        $html = (new DocumentParser())->parse((new LetterDocument($config))->markdown('Brief'));

        self::assertStringContainsString('@page { margin: 12mm 18mm 24mm 20mm; }', $html);
        self::assertStringContainsString('<footer class="page-footer">', $html);
        self::assertStringContainsString('Example GmbH', $html);
        self::assertStringNotContainsString('<img src=""', $html);
    }

    public function testPageMarginsSurviveDompdfReflowOnEveryPage(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'lack-pdf-doc-margins-');
        self::assertIsString($file);

        try {
            file_put_contents($file, '{{ content }}');
            $document = TemplateDocument::fromTemplateFile($file, configOverrides: [
                'layout' => [
                    'pageTop' => '20mm',
                    'pageRight' => '16mm',
                    'pageBottom' => '18mm',
                    'pageLeft' => '14mm',
                ],
            ])->markdown("First page\n\n<div style=\"page-break-before: always\">Second page</div>");

            $pdf = new Dompdf();
            $pdf->setPaper('A4');
            $pdf->loadHtml((new DocumentParser())->parse($document), 'UTF-8');
            $bounds = [];
            $pdf->setCallbacks([[
                'event' => 'begin_page_reflow',
                'f' => static function (Frame $frame) use (&$bounds): void {
                    $bounds[] = $frame->get_containing_block();
                },
            ]]);
            $pdf->render();

            self::assertCount(2, $bounds);
            $pt = 72 / 25.4;
            foreach ($bounds as $box) {
                self::assertEqualsWithDelta(14 * $pt, $box['x'], 0.1);
                self::assertEqualsWithDelta(20 * $pt, $box['y'], 0.1);
                self::assertEqualsWithDelta($pdf->getCanvas()->get_width() - 30 * $pt, $box['w'], 0.1);
                self::assertEqualsWithDelta($pdf->getCanvas()->get_height() - 38 * $pt, $box['h'], 0.1);
            }
        } finally {
            unlink($file);
        }
    }

    public function testResolvesRegisteredImages(): void
    {
        $data = 'data:image/png;base64,iVBORw0KGgo=';
        $document = (new SimpleDocument())
            ->image('logo', ImageSource::dataUrl($data))
            ->html('<img src="image:logo">');

        $html = (new DocumentParser())->parse($document);

        self::assertStringContainsString('src="' . $data . '"', $html);
        self::assertStringNotContainsString('src="image:logo"', $html);
    }

    public function testRejectsDirectFileImageReferences(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PDF images require a registered image alias');
        (new DocumentParser())->parse((new SimpleDocument())->html('<img src="file:///private.png">'));
    }

    public function testEmbeddedPhpIsNotExecuted(): void
    {
        $marker = sys_get_temp_dir() . '/lack-pdf-doc-' . bin2hex(random_bytes(12));
        $script = 'file_put_contents(' . var_export($marker, true) . ', "executed");';
        try {
            $pdf = (new SimpleDocument())
                ->html('<p>Document</p><script type="text/php">' . $script . '</script>')
                ->toPdf();
            self::assertStringStartsWith('%PDF-', $pdf);
            self::assertFileDoesNotExist($marker);
        } finally {
            if (is_file($marker)) {
                unlink($marker);
            }
        }
    }
}
