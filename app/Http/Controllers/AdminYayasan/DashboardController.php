<?php

namespace App\Http\Controllers\AdminYayasan;

use App\Http\Controllers\Controller;
use App\Models\EducationUnit;
use App\Models\Role;
use App\Services\DashboardSummaryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardSummaryService $summaryService) {}

    public function __invoke(Request $request): Response
    {
        $units = EducationUnit::query()
            ->withCount(['teachers', 'students', 'classrooms'])
            ->orderBy('id')
            ->get();

        $roles = Role::query()
            ->withCount('users')
            ->orderBy('id')
            ->get();

        return Inertia::render('dashboards/admin-yayasan', [
            'units' => $units,
            'roleSummaries' => $roles,
            ...$this->summaryService->forAdminYayasan($request),
        ]);
    }
}
