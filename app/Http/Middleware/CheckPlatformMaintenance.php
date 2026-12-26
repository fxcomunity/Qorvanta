<?php

namespace App\Http\Middleware;

use App\Services\PlatformControlService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares global announcements with views and enforces Maintenance Mode for non-admin/owner users.
 */
class CheckPlatformMaintenance
{
    public function __construct(
        private readonly PlatformControlService $platformControl,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $controls = $this->platformControl->all();
        $maintenance = $controls['maintenance'];
        $announcement = $controls['announcement'];

        View::share('globalAnnouncement', $announcement);
        View::share('platformMaintenance', $maintenance);

        if (! ($maintenance['enabled'] ?? false)) {
            return $next($request);
        }

        // Allow health check, auth endpoints, and Admin/Owner routes so admins are never locked out.
        if (
            $request->is('up')
            || $request->is('login')
            || $request->is('logout')
            || $request->is('auth/jwt-login')
            || $request->is('admin')
            || $request->is('admin/*')
        ) {
            return $next($request);
        }

        $user = $request->user();
        if ($user !== null && $user->isAdminOrOwner()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'maintenance' => true,
                'message' => $maintenance['message'] ?? 'Platform is under maintenance.',
            ], 503);
        }

        return response()->view('errors.maintenance', [
            'message' => $maintenance['message'] ?? 'Sistem sedang dalam pemeliharaan.',
            'announcement' => $announcement,
        ], 503);
    }
}
