<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Workspaces\BuildVerticalOperationalReport;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class VerticalOperationalReportController extends Controller
{
    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'session_limit' => ['nullable', 'regex:/^(?:[5-9]|[1-9][0-9]{1,3}|10000|all)$/'],
        ]);

        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        return $filters;
    }

    public function store(Request $request, int $workspace, BuildVerticalOperationalReport $reports): Response
    {
        return Inertia::render(
            'verticals/store/reports/index',
            $reports->execute('store', $workspace, null, $request->user(), $this->filters($request), route('workspaces.store.reports', ['workspace' => $workspace])),
        );
    }

    public function restaurant(Request $request, int $workspace, int $branch, BuildVerticalOperationalReport $reports): Response
    {
        return Inertia::render(
            'verticals/restaurant/reports/index',
            $reports->execute('restaurant', $workspace, $branch, $request->user(), $this->filters($request), route('workspaces.restaurant.reports', ['workspace' => $workspace, 'branch' => $branch])),
        );
    }

    public function gaming(Request $request, int $workspace, int $branch, BuildVerticalOperationalReport $reports): Response
    {
        $report = $reports->execute(
            'gaming',
            $workspace,
            $branch,
            $request->user(),
            $this->filters($request),
            route('workspaces.gaming.reports', ['workspace' => $workspace, 'branch' => $branch]),
        );

        $report['verticalHomeUrl'] = route('workspaces.gaming.show', [
            'workspace' => $workspace,
            'branch' => $branch,
        ]);
        $report['verticalHomeLabel'] = 'داشبورد گیم‌نت';

        return Inertia::render('verticals/gaming/reports/index', $report);
    }

    public function hospitality(Request $request, int $workspace, int $branch, BuildVerticalOperationalReport $reports): Response
    {
        $report = $reports->execute(
            'hospitality',
            $workspace,
            $branch,
            $request->user(),
            $this->filters($request),
            route('workspaces.hospitality.reports', ['workspace' => $workspace, 'branch' => $branch]),
        );

        $report['verticalHomeUrl'] = route('workspaces.hospitality.show', [
            'workspace' => $workspace,
            'branch' => $branch,
        ]);
        $report['verticalHomeLabel'] = 'صفحه اصلی اقامت‌داری';

        return Inertia::render('verticals/hospitality/reports/index', $report);
    }
}
