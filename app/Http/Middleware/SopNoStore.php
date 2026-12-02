<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Halaman & file SOP tidak disimpan di cache browser / proxy dan tidak diindeks, supaya isinya
 * tidak bisa dibuka lagi dari riwayat atau cache setelah keluar.
 */
class SopNoStore
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
