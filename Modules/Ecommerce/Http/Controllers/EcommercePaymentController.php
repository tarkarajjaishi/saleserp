<?php

namespace Modules\Ecommerce\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use App\Services\Payment\MpesaService;
use App\Services\Payment\MtnMoMoService;

class EcommercePaymentController extends Controller
{
    /**
     * M-Pesa Endpoints
     */
    public function mpesaPush(Request $request, MpesaService $mpesaService)
    {
        return response()->json(['success' => false, 'message' => 'M-Pesa Ecommerce checkout is disabled until order-linked verification is implemented.'], 503);
    }

    public function mpesaQr(Request $request, MpesaService $mpesaService)
    {
        return response()->json(['success' => false, 'message' => 'M-Pesa QR settlement is not supported.'], 503);
    }

    public function mpesaStatus(Request $request, MpesaService $mpesaService)
    {
        return response()->json(['success' => false, 'message' => 'M-Pesa Ecommerce payment status is unavailable.'], 503);
    }

    /**
     * MTN MoMo Endpoints
     */
    public function momoPush(Request $request, MtnMoMoService $momoService)
    {
        return $momoService->push($request);
    }

    public function momoQr(Request $request, MtnMoMoService $momoService)
    {
        return $momoService->generateUssdQr($request);
    }

    public function momoStatus(Request $request, MtnMoMoService $momoService)
    {
        return $momoService->queryStatus($request);
    }

    /**
     * PayHere Endpoints
     */
    public function payherePush(Request $request, \App\Services\Payment\PayHereService $payhereService)
    {
        return $payhereService->push($request);
    }

    public function payhereStatus(Request $request, \App\Services\Payment\PayHereService $payhereService)
    {
        return $payhereService->queryStatus($request);
    }
}
