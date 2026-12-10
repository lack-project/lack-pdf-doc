<?php

declare(strict_types=1);

namespace Lack\PdfDoc\Test;

use Lack\PdfDoc\Core\DocumentParser;
use Lack\PdfDoc\Letter\LetterConfig;
use Lack\PdfDoc\Letter\LetterDocument;
use Lack\PdfDoc\Resource\ImageSource;
use Lack\PdfDoc\SimpleDocument;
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
