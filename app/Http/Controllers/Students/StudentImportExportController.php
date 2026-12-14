<?php

namespace App\Http\Controllers\Students;

use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Students\ImportStudentPreviewRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\StudentStatusHistory;
use App\Services\MasterData\MdmRepository;
use App\Support\MasterDataScope;
use App\Support\StudentQueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentImportExportController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('create', Student::class);

        return Inertia::render('students/import', [
            'previewRows' => $request->session()->get('student_import_preview', []),
            'importReport' => $request->session()->get('student_import_report'),
        ]);
    }

    public function template(): StreamedResponse
    {
        $this->authorize('create', Student::class);

        $headers = [
            'nis',
            'nisn',
            'full_name',
            'gender',
            'birth_place',
            'birth_date',
            'religion',
            'address',
            'phone',
            'email',
            'unit_code',
            'academic_year',
            'classroom_name',
            'status',
            'father_name',
            'mother_name',
            'guardian_name',
            'parent_phone',
            'parent_address',
        ];

        return response()->streamDownload(function () use ($headers): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);
            fputcsv($handle, [
                '202607999',
                '0123999888',
                'Contoh Nama Siswa',
                'L',
                'Purwokerto',
                '2013-05-14',
                'Islam',
                'Purwokerto Selatan',
                '081234567890',
                'contoh.siswa@putraharapan.sch.id',
                'SMP',
                '2026/2027',
                'VII-A',
                'aktif',
                'Nama Ayah',
                'Nama Ibu',
                '',
                '081298765432',
                'Purwokerto Selatan',
            ]);
            fclose($handle);
        }, 'template-impor-siswa.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(ImportStudentPreviewRequest $request): RedirectResponse
    {
        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $path = $request->file('file')->getRealPath();

        $handle = fopen($path, 'r');
        if ($handle === false) {
            return back()->with('error', 'File CSV tidak dapat dibaca.');
        }

        // Lewati UTF-8 BOM jika ada
        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return back()->with('error', 'File CSV kosong.');
        }

        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $headerRow = array_map(
            static fn ($col): string => strtolower(trim((string) $col)),
            str_getcsv($firstLine)
        );

        $unitsByCode = EducationUnit::query()->get()->keyBy(fn (EducationUnit $u) => strtoupper($u->code));
        $yearsByName = AcademicYear::query()->get()->groupBy('name');
        $existingNis = Student::withTrashed()->pluck('nis')->filter()->map(fn ($v) => strtolower((string) $v))->flip();
        $existingNisn = Student::withTrashed()->pluck('nisn')->filter()->map(fn ($v) => strtolower((string) $v))->flip();
        $existingEmail = Student::withTrashed()->pluck('email')->filter()->map(fn ($v) => strtolower((string) $v))->flip();

        $seenNis = [];
        $seenNisn = [];
        $seenEmail = [];
        $previewRows = [];
        $rowNumber = 1;

        while (($rawRow = fgetcsv($handle)) !== false) {
            $rowNumber++;
            if ($rawRow === [null] || count(array_filter($rawRow, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($headerRow as $index => $colName) {
                $assoc[$colName] = isset($rawRow[$index]) ? trim((string) $rawRow[$index]) : '';
            }

            $errors = [];
            $nis = $assoc['nis'] ?? '';
            $nisn = ($assoc['nisn'] ?? '') !== '' ? $assoc['nisn'] : null;
            $fullName = $assoc['full_name'] ?? '';
            $gender = strtoupper($assoc['gender'] ?? '');
            $email = ($assoc['email'] ?? '') !== '' ? strtolower($assoc['email']) : null;
            $unitCode = strtoupper($assoc['unit_code'] ?? '');
            $academicYearName = $assoc['academic_year'] ?? '';
            $classroomName = $assoc['classroom_name'] ?? '';
            $status = strtolower($assoc['status'] ?? 'aktif') ?: 'aktif';

            if ($nis === '') {
                $errors[] = 'NIS wajib diisi.';
            } elseif ($existingNis->has(strtolower($nis)) || isset($seenNis[strtolower($nis)])) {
                $errors[] = "NIS {$nis} duplikat atau sudah terdaftar.";
            }

            if ($nisn !== null && ($existingNisn->has(strtolower($nisn)) || isset($seenNisn[strtolower($nisn)]))) {
                $errors[] = "NISN {$nisn} duplikat atau sudah terdaftar.";
            }

            if ($fullName === '') {
                $errors[] = 'Nama lengkap wajib diisi.';
            }

            if (! in_array($gender, ['L', 'P'], true)) {
                $errors[] = 'Jenis kelamin harus L atau P.';
            }

            if ($email !== null) {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Format email tidak valid.';
                } elseif ($existingEmail->has($email) || isset($seenEmail[$email])) {
                    $errors[] = "Email {$email} duplikat atau sudah terdaftar.";
                }
            }

            if (! in_array($status, StudentStatus::values(), true)) {
                $errors[] = "Status {$status} tidak valid.";
            }

            /** @var EducationUnit|null $unit */
            $unit = $unitsByCode->get($unitCode);
            if ($unit === null) {
                $errors[] = "Kode unit '{$unitCode}' tidak ditemukan.";
            } elseif (! $isFoundationAdmin && (int) $user->education_unit_id !== (int) $unit->id) {
                $errors[] = "Anda tidak memiliki kewenangan mengimpor ke unit {$unit->code}.";
            }

            $academicYear = null;
            if ($academicYearName !== '' && $unit !== null) {
                $matchingYears = $yearsByName->get($academicYearName, collect());
                $academicYear = $matchingYears->firstWhere('education_unit_id', $unit->id)
                    ?? $matchingYears->firstWhere('education_unit_id', null);

                if ($academicYear === null) {
                    $errors[] = "Tahun ajaran '{$academicYearName}' tidak ditemukan.";
                }
            }

            $classroom = null;
            if ($classroomName !== '' && $unit !== null) {
                $classroom = Classroom::query()
                    ->where('education_unit_id', $unit->id)
                    ->where('name', $classroomName)
                    ->when($academicYear !== null, fn ($q) => $q->where('academic_year_id', $academicYear->id))
                    ->first();

                if ($classroom === null) {
                    $errors[] = "Kelas '{$classroomName}' tidak ditemukan pada unit {$unit->code}.";
                }
            }

            if ($nis !== '') {
                $seenNis[strtolower($nis)] = true;
            }
            if ($nisn !== null) {
                $seenNisn[strtolower($nisn)] = true;
            }
            if ($email !== null) {
                $seenEmail[$email] = true;
            }

            $previewRows[] = [
                'row_number' => $rowNumber,
                'is_valid' => $errors === [],
                'errors' => $errors,
                'data' => [
                    'nis' => $nis,
                    'nisn' => $nisn,
                    'full_name' => $fullName,
                    'gender' => $gender,
                    'birth_place' => ($assoc['birth_place'] ?? '') ?: null,
                    'birth_date' => ($assoc['birth_date'] ?? '') ?: null,
                    'religion' => ($assoc['religion'] ?? '') ?: null,
                    'address' => ($assoc['address'] ?? '') ?: null,
                    'phone' => ($assoc['phone'] ?? '') ?: null,
                    'email' => $email,
                    'unit_code' => $unitCode,
                    'education_unit_id' => $unit?->id,
                    'entry_academic_year_id' => $academicYear?->id,
                    'academic_year_name' => $academicYearName,
                    'classroom_id' => $classroom?->id,
                    'classroom_name' => $classroomName,
                    'status' => $status,
                    'father_name' => ($assoc['father_name'] ?? '') ?: null,
                    'mother_name' => ($assoc['mother_name'] ?? '') ?: null,
                    'guardian_name' => ($assoc['guardian_name'] ?? '') ?: null,
                    'parent_phone' => ($assoc['parent_phone'] ?? '') ?: null,
                    'parent_address' => ($assoc['parent_address'] ?? '') ?: null,
                ],
            ];
        }

        fclose($handle);

        $request->session()->put('student_import_preview', $previewRows);

        return redirect()
            ->route('students.import.index')
            ->with('success', 'File CSV selesai divalidasi. Periksa pratinjau di bawah sebelum konfirmasi impor.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $this->authorize('create', Student::class);

        $previewRows = $request->session()->get('student_import_preview', []);

        if ($previewRows === []) {
            return back()->with('error', 'Tidak ada data pratinjau impor yang siap diproses.');
        }

        $user = $request->user();
        $isFoundationAdmin = MasterDataScope::isFoundationAdmin($user);
        $succeeded = 0;
        $failed = [];

        DB::transaction(function () use ($previewRows, $user, $isFoundationAdmin, &$succeeded, &$failed): void {
            foreach ($previewRows as $row) {
                if (! ($row['is_valid'] ?? false)) {
                    $failed[] = [
                        'row_number' => $row['row_number'],
                        'nis' => $row['data']['nis'] ?? '-',
                        'reason' => implode(' ', $row['errors'] ?? ['Baris tidak valid']),
                    ];

                    continue;
                }

                $d = $row['data'];
                $unitId = (int) ($d['education_unit_id'] ?? 0);

                if (! $isFoundationAdmin && (int) $user->education_unit_id !== $unitId) {
                    $failed[] = [
                        'row_number' => $row['row_number'],
                        'nis' => $d['nis'],
                        'reason' => 'Unit pendidikan di luar kewenangan Admin Sekolah.',
                    ];

                    continue;
                }

                if (Student::withTrashed()->where('nis', $d['nis'])->exists()) {
                    $failed[] = [
                        'row_number' => $row['row_number'],
                        'nis' => $d['nis'],
                        'reason' => 'NIS sudah terdaftar saat proses simpan.',
                    ];

                    continue;
                }

                $student = Student::create([
                    'education_unit_id' => $unitId,
                    'classroom_id' => $d['classroom_id'] ?? null,
                    'entry_academic_year_id' => $d['entry_academic_year_id'] ?? null,
                    'full_name' => $d['full_name'],
                    'nis' => $d['nis'],
                    'nisn' => $d['nisn'] ?? null,
                    'gender' => $d['gender'],
                    'birth_place' => $d['birth_place'] ?? null,
                    'birth_date' => $d['birth_date'] ?? null,
                    'religion' => $d['religion'] ?? null,
                    'address' => $d['address'] ?? null,
                    'phone' => $d['phone'] ?? null,
                    'email' => $d['email'] ?? null,
                    'status' => $d['status'],
                ]);

                if (
                    ! empty($d['father_name'])
                    || ! empty($d['mother_name'])
                    || ! empty($d['guardian_name'])
                    || ! empty($d['parent_phone'])
                    || ! empty($d['parent_address'])
                ) {
                    StudentGuardian::create([
                        'student_id' => $student->id,
                        'father_name' => $d['father_name'] ?? null,
                        'mother_name' => $d['mother_name'] ?? null,
                        'guardian_name' => $d['guardian_name'] ?? null,
                        'phone' => $d['parent_phone'] ?? null,
                        'address' => $d['parent_address'] ?? null,
                    ]);
                }

                StudentStatusHistory::create([
                    'student_id' => $student->id,
                    'previous_status' => null,
                    'new_status' => $student->status,
                    'changed_by' => $user->id,
                    'reason' => 'Impor data siswa via CSV',
                    'effective_date' => now()->toDateString(),
                ]);

                $succeeded++;
            }
        });

        $request->session()->forget('student_import_preview');

        return redirect()
            ->route('students.import.index')
            ->with('success', "Proses impor selesai: {$succeeded} baris berhasil, ".count($failed).' baris dilewati/gagal.')
            ->with('student_import_report', [
                'succeeded' => $succeeded,
                'failed_count' => count($failed),
                'failed_rows' => $failed,
            ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Student::class);

        $students = app(MdmRepository::class)->isLiveMode()
            ? StudentQueryBuilder::filterCollectionFromMdm($request)
            : StudentQueryBuilder::build($request)
                ->with('guardian')
                ->get();

        return response()->streamDownload(function () use ($students): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'NIS',
                'NISN',
                'Nama Lengkap',
                'Jenis Kelamin',
                'Unit Pendidikan',
                'Kelas',
                'Tahun Ajaran Masuk',
                'Status',
                'Telepon',
                'Email',
                'Alamat',
                'Nama Ayah',
                'Nama Ibu',
                'Telepon Orang Tua/Wali',
            ]);

            foreach ($students as $student) {
                fputcsv($handle, [
                    $student->nis,
                    $student->nisn,
                    $student->full_name,
                    $student->gender,
                    $student->educationUnit?->name,
                    $student->classroom?->name,
                    $student->entryAcademicYear?->name ?? $student->classroom?->academic_year,
                    $student->statusLabel(),
                    $student->phone,
                    $student->email,
                    $student->address,
                    $student->guardian?->father_name,
                    $student->guardian?->mother_name,
                    $student->guardian?->phone,
                ]);
            }

            fclose($handle);
        }, 'data-siswa-putra-harapan.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
