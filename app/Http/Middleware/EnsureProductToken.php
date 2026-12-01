<?php

namespace App\Http\Middleware;

use App\Models\Product;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProductToken
{
    /**
     * Pastikan token Sanctum yang digunakan dimiliki oleh entitas Product yang aktif.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();

        if (!$actor instanceof Product || !$actor->is_active) {
            return response()->json([
                'ok' => false,
                'message' => 'Token API tidak valid untuk akses produk aktif.',
            ], 403);
        }

        return $next($request);
    }
}
