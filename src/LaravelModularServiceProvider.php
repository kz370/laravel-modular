<?php

namespace Kz370\LaravelModular;

use Illuminate\Support\ServiceProvider;
use Kz370\LaravelModular\Commands\ModuleMakeCommand;
use Kz370\LaravelModular\Commands\ModuleRenameCommand;
use Kz370\LaravelModular\Commands\ModuleListCommand;
use Kz370\LaravelModular\Support\ModuleAnalyzer;
use Kz370\LaravelModular\Support\ModuleGenerator;

class LaravelModularServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/laravel-modular.php',
            'laravel-modular'
        );

        $this->mergeConfigFrom(
            __DIR__ . '/../config/modules.php',
            'modules'
        );

        $this->app->singleton(ModuleAnalyzer::class, function ($app) {
            return new ModuleAnalyzer(
                $app['files'],
                $app['config']->get('laravel-modular')
            );
        });

        $this->app->singleton(ModuleGenerator::class, function ($app) {
            return new ModuleGenerator(
                $app['files'],
                $app['config']->get('laravel-modular'),
                $app->make(ModuleAnalyzer::class)
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ModuleMakeCommand::class,
                ModuleRenameCommand::class,
                ModuleListCommand::class,
            ]);

            $this->publishes([
                __DIR__ . '/../config/laravel-modular.php' => config_path('laravel-modular.php'),
            ], 'laravel-modular-config');

            $this->publishes([
                __DIR__ . '/../stubs' => base_path('stubs/laravel-modular'),
            ], 'laravel-modular-stubs');
        }
    }

    /**
     * Check if Filament is installed.
     */
    public static function hasFilament(): bool
    {
        return class_exists(\Filament\Panel::class);
    }

    /**
     * Get the package config.
     */
    public static function config(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return config('laravel-modular');
        }

        return config("laravel-modular.{$key}", $default);
    }
}
