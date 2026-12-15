<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Services\ProcessPaymentWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint callback webhook QRIS (publik, tanpa auth & CSRF, dilindungi signature + rate limiter).
 * Wajib meneruskan RAW BODY persis seperti diterima server untuk verifikasi kriptografis.
 */
final class QrisWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessPaymentWebhook $processor): JsonResponse
    {
        /** @var array<string, string|list<string>|null> $headers */
        $headers = $request->headers->all();

        $result = $processor->handle(
            rawBody: $request->getContent(),
            headers: $headers,
        );

        return response()->json(
            ['status' => $result->status],
            $result->httpStatus,
        );
    }
}
