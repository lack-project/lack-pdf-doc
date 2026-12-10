<?php

declare(strict_types=1);

namespace Lack\PdfDoc\Core;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use RuntimeException;

final class PdfRenderer
{
    public function __construct(private readonly ?DocumentParser $parser = null)
    {
    }

    public function render(AbstractDocument $document): string
    {
        $html = ($this->parser ?? new DocumentParser())->parse($document);

        // Nur eingebettete Ressourcen zulassen. Vertrauenswürdige Dateireferenzen
        // werden vor dem Rendering durch die Template-Ladeschicht aufgelöst.
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols(['data://']);
        $options->setDefaultMediaType('print');
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        $this->renderWatermark($pdf, $document);

        return $pdf->output();
    }

    private function renderWatermark(Dompdf $pdf, AbstractDocument $document): void
    {
        $watermark = $document->getWatermark();
        if ($watermark === null) {
            return;
        }

        // Erst nach dem HTML-Layout stehen sämtliche Seiten fest.
        $pdf->getCanvas()->page_script(
            static function (int $pageNumber, int $pageCount, Canvas $canvas, FontMetrics $fonts) use ($watermark): void {
                $font = $fonts->getFont('DejaVu Sans', 'normal');
                if ($font === null) {
                    throw new RuntimeException('Dompdf watermark font DejaVu Sans is not available.');
                }

                $width = $canvas->get_width();
                $height = $canvas->get_height();
                $angle = deg2rad($watermark['angle']);
                $size = $watermark['fontSize'];

                // Text auch bei frei gewähltem Winkel innerhalb der Seite halten.
                $maxWidth = 0.8 * min(
                    $width / max(abs(cos($angle)), 0.0001),
                    $height / max(abs(sin($angle)), 0.0001),
                );
                $textWidth = $fonts->getTextWidth($watermark['text'], $font, $size);
                if ($textWidth > $maxWidth) {
                    $size *= $maxWidth / $textWidth;
                    $textWidth = $fonts->getTextWidth($watermark['text'], $font, $size);
                }
                $textHeight = $fonts->getFontHeight($font, $size);

                $canvas->save();
                // Dompdf verwendet für die Rotation das HTML-Koordinatensystem.
                $canvas->rotate(-$watermark['angle'], $width / 2, $height / 2);
                $canvas->set_opacity(0.3);
                $canvas->text(
                    ($width - $textWidth) / 2,
                    ($height - $textHeight) / 2,
                    $watermark['text'],
                    $font,
                    $size,
                    [0.65, 0.65, 0.65],
                );
                $canvas->restore();
                $canvas->set_opacity(1.0);
            },
        );
    }
}
