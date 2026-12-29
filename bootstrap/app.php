<?php

use App\Http\Middleware\EnsureEmployeeRole;
use App\Http\Middleware\ResolveStoredMediaUrls;
use App\Http\Middleware\SanitizeParentInput;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('notifications:billing-reminders')->hourly();
        $schedule->command('activity:purge-expired-islamic-progress')->daily();
        $schedule->command('admin:purge-recent-activities')->daily();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'employee.role' => EnsureEmployeeRole::class,
            'resolve.stored.media' => ResolveStoredMediaUrls::class,
            'sanitize.parent.input' => SanitizeParentInput::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
