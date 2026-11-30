<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Requests\AdminLoginRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);

        $this->app->bind(FortifyLoginRequest::class, function ($app) {
            $requestClass = $app['request']->is('admin/login')
                ? AdminLoginRequest::class
                : LoginRequest::class;

            $request = $requestClass::createFrom(
                $app['request'],
                new $requestClass
            );

            $request->setContainer($app);
            $request->setRedirector($app->make('redirect'));

            $request->validateResolved();

            return $request;
        });

        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(
                Str::lower($request->input(Fortify::username())).'|'.$request->ip()
            );

            return Limit::perMinute(5)->by($throttleKey);
        });

        // 一般ユーザー・管理者の認証処理
        Fortify::authenticateUsing(function (Request $request) {
            $isAdminLogin = $request->is('admin/login');

            $user = User::where('email', $request->email)
                ->where('admin_status', $isAdminLogin ? 1 : 0)
                ->first();

            if ($user && Hash::check($request->password, $user->password)) {
                return $user;
            }

            return null;
        });
        // 認証ビューの設定
        Fortify::loginView(function () {
            return view('user.user-login');
        });

        Fortify::registerView(function () {
            return view('user.register');
        });

        Fortify::verifyEmailView(function () {
            return view('auth.verify-email');
        });
    }
}
