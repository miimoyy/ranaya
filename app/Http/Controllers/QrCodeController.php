<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class QrCodeController extends Controller
{
    public function download(Request $request, QrCodeService $qrCode, string $format): Response
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        return $this->file($business, $format, $qrCode);
    }

    public function downloadPublic(BusinessProfile $business, QrCodeService $qrCode, string $format): Response
    {
        abort_unless($business->isApproved() || $business->isSuspended(), 404);

        return $this->file($business, $format, $qrCode);
    }

    private function file(BusinessProfile $business, string $format, QrCodeService $qrCode): Response
    {
        $url = route('businesses.show', $business);
        $filename = 'ranaya-qr-'.Str::slug($business->name).'.'.$format;

        if ($format === 'png') {
            return response($qrCode->png($url), 200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }

        return response($qrCode->svg($url), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
