<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GeneralUserMiddleware
{
    /**
     * 一般ユーザー以外のアクセスを拒否する。
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check() || auth()->user()->admin_status != 0) {
            abort(403);
        }

        return $next($request);
    }
}
