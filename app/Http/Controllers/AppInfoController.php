<?php

namespace App\Http\Controllers;

use App\Support\AppVersion;
use Illuminate\Http\JsonResponse;

class AppInfoController extends Controller
{
    public function version(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => AppVersion::info(50),
        ]);
    }
}
