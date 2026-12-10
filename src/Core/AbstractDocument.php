<?php

declare(strict_types=1);

namespace Lack\PdfDoc\Core;

use Lack\PdfDoc\Form\InteractiveForm;
use Lack\PdfDoc\Resource\FontSource;
use Lack\PdfDoc\Resource\ImageSource;

abstract class AbstractDocument
{
    private string $markdown = '';
    private ?string $html = null;
    private array $variables = [];
    private ?InteractiveForm $form = null;
    private ?array $watermark = null;
    /** @var array<string, ImageSource> */
    private array $images = [];
    /** @var array<string, FontSource> */
    private array $fonts = [];

    final public function markdown(string $markdown): static
    {
        $this->markdown = $markdown;
        $this->html = null;
        return $this;
    }

    final public function html(string $html): static
    {
        $this->html = $html;
        $this->markdown = '';
        return $this;
    }

    final public function variables(array $variables): static
    {
        $this->variables = array_replace($this->variables, $variables);
        return $this;
    }

    final public function image(string $alias, ImageSource $source): static
    {
        $this->images[$alias] = $source;
        return $this;
    }

    final public function imageBytes(string $alias, string $bytes, string $mimeType): static
    {
        return $this->image($alias, ImageSource::bytes($bytes, $mimeType));
    }

    final public function imageFromCallback(string $alias, callable $callback, string $mimeType): static
    {
        return $this->image($alias, ImageSource::fromCallback($callback, $mimeType));
    }

    final public function font(string $alias, FontSource $source): static
    {
        $this->fonts[$alias] = $source;
        return $this;
    }

    /**
     * Draw a light, diagonal text watermark on every generated page.
     * An empty text removes the watermark.
     *
     * @param string $text Single-line watermark text.
     * @param float $angle Counter-clockwise angle in degrees.
     * @param float $fontSize Font size in points.
     * @example $document->watermark('Draft', 55, 36);
     * @see self::toPdf()
     */
    final public function watermark(string $text, float $angle = 55, float $fontSize = 36): static
    {
        if (!is_finite($angle) || !is_finite($fontSize) || $fontSize <= 0 || preg_match('/[\r\n]/', $text)) {
            throw new \InvalidArgumentException('Watermark requires single-line text, finite angle and positive font size.');
        }
        $this->watermark = $text === '' ? null : [
            'text' => $text,
            'angle' => $angle,
            'fontSize' => $fontSize,
        ];

        return $this;
    }

    /** @return array{text: string, angle: float, fontSize: float}|null */
    final public function getWatermark(): ?array
    {
        return $this->watermark;
    }

    final public function form(): InteractiveForm
    {
        return $this->form ??= new InteractiveForm();
    }

    final public function toPdf(): string
    {
        return (new PdfRenderer())->render($this);
    }

    final public function getMarkdown(): string { return $this->markdown; }
    final public function getHtml(): ?string { return $this->html; }
    final public function getDocumentVariables(): array { return $this->variables; }
    final public function getImages(): array { return $this->images; }
    final public function getFonts(): array { return $this->fonts; }
    final public function getForm(): ?InteractiveForm { return $this->form; }

    abstract public function template(): string;
    abstract public function templateVariables(): array;
    abstract public function styleVariables(): array;
}
