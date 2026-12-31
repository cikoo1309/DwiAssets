<?php

namespace App\Services;

use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

class QrCodeRenderer
{
    public function dataUri(string $payload): string
    {
        $qrCode = QrCode::create($payload)
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::High)
            ->setSize(240)
            ->setMargin(8);

        return (new SvgWriter)->write($qrCode)->getDataUri();
    }
}
