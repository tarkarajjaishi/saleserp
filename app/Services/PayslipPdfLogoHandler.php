<?php

namespace App\Services;

use Dskripchenko\PhpPdf\Element\Image;
use Dskripchenko\PhpPdf\Html\ElementHandler;
use Dskripchenko\PhpPdf\Html\HtmlContext;
use Dskripchenko\PhpPdf\Image\PdfImage;

final class PayslipPdfLogoHandler implements ElementHandler
{
    public const SOURCE = 'payslip-logo';

    private const WIDTH_PT = 147.4;

    public function __construct(private readonly PdfImage $image)
    {
    }

    /**
     * Replace repeated data URIs with one private in-memory image object.
     *
     * @return array{0: array, 1: ?self}
     */
    public static function prepare(array $documents): array
    {
        $dataUri = $documents[0]['company']['pdf_logo'] ?? null;
        if (!is_string($dataUri) || !preg_match('@^data:image/[^;]+;base64,(.+)$@', $dataUri, $match)) {
            return [$documents, null];
        }

        $bytes = base64_decode($match[1], true);
        if ($bytes === false) {
            return [$documents, null];
        }

        try {
            $handler = new self(PdfImage::fromBytes($bytes));
        } catch (\Throwable) {
            return [$documents, null];
        }

        foreach ($documents as &$document) {
            if (($document['company']['pdf_logo'] ?? null) === $dataUri) {
                $document['company']['pdf_logo'] = self::SOURCE;
            }
        }
        unset($document);

        return [$documents, $handler];
    }

    public function handle(\DOMElement $element, HtmlContext $context): ?array
    {
        if (strtolower($element->tagName) !== 'img' || $element->getAttribute('src') !== self::SOURCE) {
            return null;
        }

        return [new Image($this->image, widthPt: self::WIDTH_PT, altText: '')];
    }
}
