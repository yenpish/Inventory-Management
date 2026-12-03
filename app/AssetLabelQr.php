<?php

namespace App;

use App\Models\Equipment;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class AssetLabelQr
{
    public function url(Equipment $equipment): string
    {
        return rtrim(config('app.url'), '/').route('equipment.show', $equipment, absolute: false);
    }

    public function image(Equipment $equipment): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(256, 4), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($this->url($equipment), 'UTF-8', ErrorCorrectionLevel::M()));
    }
}
