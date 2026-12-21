<?php

namespace App\Http\Controllers;

use App\Services\Updates\CurrentRelease;
use Illuminate\Http\JsonResponse;

class ReleaseController extends Controller
{
    public function __invoke(CurrentRelease $current): JsonResponse
    {
        return response()->json(['release' => $current->tag()])
            ->header('Cache-Control', 'no-store');
    }
}
