<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;


class InterfaceController extends Controller
{
 
    private const POLITIQUE = "default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; "
        ."style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; "
        ."connect-src 'self' blob:; worker-src 'self' blob:; "
        ."object-src 'none'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'";

    public function __invoke(Request $request): JsonResponse|BinaryFileResponse
    {
        $page = public_path('spa.html');

        if ($request->expectsJson() || ! is_file($page)) {
            return response()->json([
                'application' => config('app.name'),
                'api' => url('/api/v1'),
            ]);
        }

        return response()->file($page, [
            'Content-Type' => 'text/html; charset=UTF-8',
            // La page change à chaque publication ; les fichiers qu'elle charge, non (noms hachés).
            'Cache-Control' => 'no-cache, private',
            'Content-Security-Policy' => self::POLITIQUE,
        ]);
    }
}
