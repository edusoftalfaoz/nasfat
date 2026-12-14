<?php

use App\Http\Middleware\EnsureHasPermission;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'permission' => EnsureHasPermission::class,
        ]);

        // Paystack calls this server-to-server, so it cannot carry a CSRF token.
        // The request is authenticated by its HMAC signature instead (see PaystackWebhookController).
        $middleware->validateCsrfTokens(except: [
            'webhooks/paystack',
        ]);

        // There is no plain `login` route (Filament owns the two logins). Without this, any guest who hits a
        // protected URL gets a 500 instead of a login page. Fee links go to the student login, the rest to staff.
        $middleware->redirectGuestsTo(fn ($request) => $request->is('fees/*', 'download-result/*', 'homework/*')
            ? route('filament.student.auth.login')
            : route('filament.admin.auth.login'));

        // Behind cPanel / Cloudflare / a load balancer? Set TRUSTED_PROXIES=* (or a comma list of IPs)
        // so Laravel sees the real scheme + host and builds correct https Paystack callback URLs.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
