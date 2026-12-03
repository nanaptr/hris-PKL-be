<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Employee;
use App\Models\Contract;
use App\Models\Asset;
use App\Repositories\AssetRepository;
use App\Repositories\AttendanceRepository;
use App\Repositories\ContractRepository;


use App\Repositories\EmployeeRepository;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register()
    {
        // Binding untuk AssetRepository (jika ada)
        $this->app->bind(AssetRepository::class, function ($app) {
            return new AssetRepository(); // Ganti dengan implementasi yang sesuai jika ada model
        });

        // Binding untuk EmployeeRepository
        $this->app->bind(EmployeeRepository::class, function ($app) {
            return new EmployeeRepository(new Employee());
        });

        // Binding untuk ContractRepository
        $this->app->bind(ContractRepository::class, function ($app) {
            return new ContractRepository(new Contract());
        });
        $this->app->bind(AttendanceRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Mengatasi error panjang string pada database MySQL
        Schema::defaultStringLength(191);

        // Pengaturan dari DB (tabel app_settings) menimpa config('hris.*')
        \App\Support\AppSettings::applyToConfig();

        if ($this->app->environment('local') && config('app.debug') && env('LOG_QUERIES', false)) {
            DB::listen(function ($query) {
                Log::info('Query Executed:', [
                    'sql' => $query->sql,
                    'bindings' => $query->bindings,
                    'time' => $query->time
                ]);
            });
        }
    }
}
