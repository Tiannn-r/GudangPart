<?php

namespace App\Http\Middleware;

use App\Models\Product;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProductToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() instanceof Product) {
            return response()->json([
                'ok' => false,
                'message' => 'Token API harus milik entitas Produk.',
            ], 403);
        }

        return $next($request);
    }
}
