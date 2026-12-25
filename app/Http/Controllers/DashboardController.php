<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Services\DashboardStatsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardStatsService $statsService,
    ) {}

    public function __invoke(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        return view('dashboard.index', [
            'stats' => $this->statsService->forWorkspace($request->user(), $workspace),
        ]);
    }
}
