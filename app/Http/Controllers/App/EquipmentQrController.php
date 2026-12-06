<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Support\Audit\AuditLogger;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

final class EquipmentQrController extends Controller
{
    public function show(Equipment $equipment): Response
    {
        $this->authorize('view', $equipment);

        $writer = new Writer(new ImageRenderer(new RendererStyle(256), new SvgImageBackEnd));
        $svg = $writer->writeString(url('/q/'.$equipment->qr_token));

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function regenerate(Equipment $equipment, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('regenerateQr', $equipment);
        $equipment->setAttribute('qr_token', bin2hex(random_bytes(16)));
        $equipment->save();
        $audit->log('equipment.qr_regenerated', 'Regenerated an equipment QR token.', $equipment);

        return back()->with('success', 'QR code regenerated. The previous code no longer works.');
    }
}
