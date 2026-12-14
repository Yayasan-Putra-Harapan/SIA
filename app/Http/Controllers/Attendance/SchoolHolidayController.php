<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreSchoolHolidayRequest;
use App\Models\Attendance;
use App\Models\SchoolHoliday;
use App\Support\MasterDataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchoolHolidayController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('manageHolidays', Attendance::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        $holidays = SchoolHoliday::query()
            ->with(['educationUnit:id,code,name', 'createdByUser:id,name'])
            ->when(
                ! $isFoundationAdmin,
                fn ($q) => $q->where(function ($sub) use ($user): void {
                    $sub->whereNull('education_unit_id')
                        ->orWhere('education_unit_id', $user->education_unit_id ?? 0);
                })
            )
            ->orderBy('holiday_date')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('attendance/holidays', [
            'holidays' => $holidays,
            'units' => $isFoundationAdmin ? MasterDataScope::accessibleUnits($user) : [],
            'isFoundationAdmin' => $isFoundationAdmin,
            'userUnitId' => $user->education_unit_id,
        ]);
    }

    public function store(StoreSchoolHolidayRequest $request): RedirectResponse
    {
        $this->authorize('manageHolidays', Attendance::class);

        $validated = $request->validated();
        $user = $request->user();

        $scopedUnitId = MasterDataScope::resolveNullableUnitIdForAcademicYear(
            $user,
            ! empty($validated['education_unit_id']) ? (int) $validated['education_unit_id'] : null
        );

        SchoolHoliday::create([
            'education_unit_id' => $scopedUnitId,
            'holiday_date' => $validated['holiday_date'],
            'type' => $validated['type'],
            'title' => $validated['title'],
            'notes' => $validated['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        return back()->with('success', 'Hari libur / tanggal non-efektif berhasil ditambahkan.');
    }

    public function destroy(Request $request, SchoolHoliday $holiday): RedirectResponse
    {
        $this->authorize('manageHolidays', Attendance::class);

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);

        if (! $isFoundationAdmin && (int) $holiday->education_unit_id !== (int) $user->education_unit_id) {
            abort(403, 'Anda hanya dapat menghapus kalender libur milik unit sekolah Anda sendiri.');
        }

        $holiday->delete();

        return back()->with('success', 'Hari libur / tanggal non-efektif berhasil dihapus.');
    }
}
