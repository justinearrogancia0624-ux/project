<?php

declare(strict_types=1);

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use RobThree\Auth\Providers\Qr\IQRCodeProvider;

final class LocalTwoFactorQrProvider implements IQRCodeProvider
{
    public function getQRCodeImage(#[SensitiveParameter] string $qrText, int $size): string
    {
        // The browser scales the SVG to the size of the image element.
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
        ]);

        return (new QRCode($options))->render($qrText);
    }

    public function getMimeType(): string
    {
        return QRMarkupSVG::MIME_TYPE;
    }
}
