<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers in the language of the screen that asked.
 *
 * The web and mobile clients send the language their user chose in an `X-Locale` header, so
 * an error raised by the API (a refused action, a failed validation, a wrong code) reaches an
 * Arabic screen in Arabic. Without the header — curl, tests, an older client — the API keeps
 * its default English. The texts live in lang/ar.json and lang/ar/validation.php.
 */
class SetRequestLocale
{
    public const SUPPORTED = ['ar', 'en'];

    /**
     * The API's own language. A constant, not config('app.locale'): App::setLocale() rewrites
     * that value, so the previous request's language would become the next one's default.
     */
    public const DEFAULT = 'en';

    public function handle(Request $request, Closure $next): Response
    {
        $asked = strtolower(substr((string) $request->header('X-Locale', ''), 0, 2));
        App::setLocale(in_array($asked, self::SUPPORTED, true) ? $asked : self::DEFAULT);

        return $next($request);
    }
}
