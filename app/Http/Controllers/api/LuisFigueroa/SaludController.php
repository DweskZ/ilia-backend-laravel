<?php

namespace App\Http\Controllers\api\LuisFigueroa;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** IS-803 · Tema 4.1 · Luis Figueroa: liveness probe that also reports which instance answered. */
class SaludController extends Controller
{
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'up',
            'instance' => config('app.instance_id') ?: gethostname(),
        ]);
    }
}
