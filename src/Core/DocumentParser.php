<?php

declare(strict_types=1);

namespace Lack\PdfDoc\Core;

use Lack\PdfDoc\Resource\ImageSource;
use Phore\Markdown\Markdown;
use RuntimeException;

final class DocumentParser
{
    public function __construct(private readonly string $templateDir = __DIR__ . '/../../templates')
    {
    }

    public function parse(AbstractDocument $document): string
    {
        $dir = rtrim($this->templateDir, '/') . '/' . $document->template();
        $html = @file_get_contents($dir . '/document.html');
        $css = @file_get_contents($dir . '/document.css');
        if ($html === false || $css === false) {
            throw new RuntimeException('PDF template files cannot be read in: ' . $dir);
        }

        // Seitenränder und CSS gemeinsam an Dompdf übergeben.
        $style = $document->styleVariables();
        foreach ($style as $name => $value) {
            $css = str_replace('{{style.' . $name . '}}', (string) $value, $css);
        }
        $css = $this->pageCss($style) . FontRegistry::resolveCssAliases($css, $document->getFonts());

        $values = array_replace($document->templateVariables(), [
            'css' => $css,
            'content' => $document->getHtml() ?? Markdown::toHtml($document->getMarkdown()),
        ]);

        $html = preg_replace_callback(
            '/\{\{([a-zA-Z0-9_.-]+)\}\}/',
            static fn(array $m): string => (string) ($values[$m[1]] ?? ''),
            $html,
        ) ?? throw new RuntimeException('Unable to render PDF template: ' . $dir);

        $html = $this->resolveImages($html, $document->getImages());

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
            . '<body>' . $html . '</body></html>';
    }

    private function pageCss(array $style): string
    {
        $margins = [];
        foreach (['pageTop', 'pageRight', 'pageBottom', 'pageLeft'] as $name) {
            $value = trim((string) ($style[$name] ?? '15mm'));
            if (!preg_match('/^(?:0|[0-9]+(?:\.[0-9]+)?(?:mm|cm|in|pt|px))$/D', $value)) {
                throw new RuntimeException('Invalid PDF page margin ' . $name . ': ' . $value);
            }
            $margins[] = $value;
        }

        // Dompdf übernimmt @page in den HTML-Root-Frame; dessen Margin nicht zurücksetzen.
        return '@page { margin: ' . implode(' ', $margins) . '; }' . "\n"
            . 'body { margin: 0; padding: 0; }' . "\n";
    }

    /** @param array<string, ImageSource> $images */
    private function resolveImages(string $html, array $images): string
    {
        return preg_replace_callback(
            '#(<img\b[^>]*?\s+src\s*=\s*)(["\'])(.*?)\2#is',
            static function (array $match) use ($images): string {
                $source = $match[3];
                if (preg_match('/^image:([a-zA-Z0-9_.-]+)$/D', $source, $alias)) {
                    $image = $images[$alias[1]] ?? null;
                    if (!$image instanceof ImageSource) {
                        throw new RuntimeException('Unknown PDF image alias: ' . $alias[1]);
                    }
                    $source = $image->resolve();
                }
                if (!preg_match('#^data:image/[a-zA-Z0-9.+-]+;base64,#D', $source)) {
                    throw new RuntimeException('PDF images require a registered image alias or base64 image data URL.');
                }

                return $match[1] . $match[2]
                    . htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $match[2];
            },
            $html,
        ) ?? throw new RuntimeException('Unable to resolve PDF image resources.');
    }
}
