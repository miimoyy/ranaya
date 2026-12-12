<?php

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\ResultInterface;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Writer\WriterInterface;

class QrCodeService
{
    public function png(string $data, int $size = 480): string
    {
        return $this->build($data, new PngWriter, $size)->getString();
    }

    public function svg(string $data, int $size = 480): string
    {
        return $this->build($data, new SvgWriter, $size)->getString();
    }

    public function dataUri(string $data, string $format = 'svg', int $size = 480): string
    {
        $content = $format === 'png' ? $this->png($data, $size) : $this->svg($data, $size);
        $mime = $format === 'png' ? 'image/png' : 'image/svg+xml';

        return 'data:'.$mime.';base64,'.base64_encode($content);
    }

    private function build(string $data, WriterInterface $writer, int $size): ResultInterface
    {
        return (new Builder(
            writer: $writer,
            validateResult: false,
            data: $data,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 16,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(24, 59, 54),
            backgroundColor: new Color(255, 255, 255),
        ))->build();
    }
}
