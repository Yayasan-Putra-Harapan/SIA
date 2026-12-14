<?php

namespace App\Http\Controllers\AdminYayasan;

use App\Http\Controllers\Controller;
use App\Models\EducationUnit;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class FoundationOverviewController extends Controller
{
    public function units(): Response
    {
        $units = EducationUnit::query()
            ->withCount(['teachers', 'students', 'classrooms', 'alumni'])
            ->orderBy('id')
            ->get();

        return Inertia::render('admin-yayasan/units', [
            'units' => $units,
        ]);
    }

    public function users(): Response
    {
        $users = User::query()
            ->with(['role:id,name,display_name', 'educationUnit:id,code,name'])
            ->orderBy('id')
            ->get(['id', 'name', 'username', 'email', 'role_id', 'education_unit_id', 'is_active', 'created_at']);

        return Inertia::render('admin-yayasan/users', [
            'users' => $users,
        ]);
    }
}
