<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    // リダイレクト先を一般ユーザーと管理者でそれぞれ設定
    protected function redirectTo(Request $request): ?string
    {
        if ($request->expectsJson()) {
            return null;
        }

        if (
            $request->is(
                'admin/*',
                'stamp_correction_request/approve/*',
                'export'
            )
        ) {
            return url('/admin/login');
        }

        return route('login');
    }
}
