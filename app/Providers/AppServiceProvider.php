<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Đảm bảo tài khoản admin luôn tồn tại mọi lúc app chạy,
        // kể cả khi DB bị reset/refresh mà quên chạy seeder.
        $this->ensureAdminExists();
    }

    /**
     * Idempotently create/restore the built-in admin account.
     */
    private function ensureAdminExists(): void
    {
        try {
            User::updateOrCreate(
                ['email' => 'admin@lol-simulator.local'],
                [
                    'name' => 'Administrator',
                    'password' => Hash::make('password'),
                    'role' => User::ROLE_ADMIN,
                ]
            );
        } catch (\Throwable) {
            // DB chưa migrate (vd: lần đầu `artisan migrate` chưa chạy) — bỏ qua,
            // các request sau sẽ thử lại.
        }
    }
}
