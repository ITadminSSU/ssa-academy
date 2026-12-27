<?php

namespace App\Http\Controllers;

use App\Support\PortalStudentProgressFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalStudentProgressController extends Controller
{
    public function __invoke(Request $request, PortalStudentProgressFeed $feed): JsonResponse
    {
        if (! $feed->secretMatches($request->bearerToken())) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return response()->json($feed->cached());
    }
}
