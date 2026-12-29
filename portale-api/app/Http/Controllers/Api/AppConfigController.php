<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppConfig;
use App\Models\Cliente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppConfigController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $config = AppConfig::payload();
        if ($request->user() instanceof Cliente && $request->user()->isEstero()) {
            $config['metodi_pagamento'] = ['stripe'];
        }

        return response()->json($config);
    }
}
