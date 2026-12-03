<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class FeatureConfigController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'library' => (bool) config('library.enabled'),
            'anatomy3d' => (bool) config('features.anatomy_3d'),
            'mental_tests' => (bool) config('features.mental_tests'),
        ]);
    }
}
