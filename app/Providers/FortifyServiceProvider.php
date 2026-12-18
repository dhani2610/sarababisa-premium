<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Actions\Fortify\CreateNewUser;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Contracts\LoginResponse;
use App\Actions\Fortify\UpdateUserProfileInformation;

class FortifyServiceProvider extends ServiceProvider
{

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->instance(LoginResponse::class, new class implements LoginResponse
        {
            public function toResponse($request)
            {
                return redirect()->route('hak-akses');
            }
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::authenticateUsing(function (Request $request) {
            $login = $request->input(Fortify::username());
            $password = (string) $request->input('password');
            $cabangId = $request->input('cabang_id');

            $candidates = User::withoutGlobalScopes()->where(function ($q) use ($login) {
                $q->where(Fortify::username(), $login)
                  ->orWhere('email', $login);
            })->get();

            if (!empty($cabangId)) {
                $branchCandidates = $candidates->filter(function ($user) use ($cabangId) {
                    return $user->role === 'Kepala Toko'
                        || (int) $user->id === 1
                        || (int) $user->cabang_id === (int) $cabangId
                        || $user->cabangs()->where('cabangs.id', $cabangId)->exists();
                });

                $matched = $branchCandidates->first(function ($user) use ($password) {
                    return Hash::check($password, $user->password);
                });

                if ($matched && (int) $matched->cabang_id !== (int) $cabangId) {
                    $matched->cabang_id = (int) $cabangId;
                    $matched->save();
                }

                return $matched;
            }

            return $candidates->first(function ($user) use ($password) {
                return Hash::check($password, $user->password);
            });
        });

        RateLimiter::for('login', function (Request $request) {
            $email = (string) $request->email;

            return Limit::perMinute(5)->by($email . $request->ip());
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
