<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** "Avtotest" bo'limi faqat ruxsat berilgan akkauntga ochiq (`php artisan avtotest:access`). */
class EnsureAvtotestAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->canAccessAvtotest(), 403);

        return $next($request);
    }
}
