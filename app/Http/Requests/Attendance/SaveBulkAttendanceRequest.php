<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Student;
use App\Services\AcademicAttendanceService;
use App\Services\MasterData\MdmRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveBulkAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return $user->can('manageForClassroom', [Attendance::class, (int) $this->input('classroom_id')]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'attendance_date' => ['required', 'date'],
            'session_type' => ['nullable', Rule::in(['harian'])],
            'session_notes' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'records.*.status' => ['required', Rule::in(AttendanceStatus::values())],
            'records.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $yearId = (int) $this->input('academic_year_id');
                $semesterId = (int) $this->input('semester_id');
                $classroomId = (int) $this->input('classroom_id');
                $attendanceDate = (string) $this->input('attendance_date');

                $repo = app(MdmRepository::class);
                $isLive = $repo->isLiveMode();

                if ($isLive) {
                    $sem = $repo->findSemester($semesterId);
                    $semesterMatchesYear = $sem !== null && (int) $sem->academic_year_id === $yearId;
                    $classroom = $repo->findClassroom($classroomId);
                } else {
                    $semesterMatchesYear = Semester::query()
                        ->whereKey($semesterId)
                        ->where('academic_year_id', $yearId)
                        ->exists();
                    $classroom = Classroom::query()->find($classroomId);
                }

                if (! $semesterMatchesYear) {
                    $validator->errors()->add('semester_id', 'Semester tidak terhubung dengan tahun ajaran yang dipilih.');
                }

                if ($classroom === null) {
                    return;
                }

                if ($attendanceDate !== '') {
                    /** @var AcademicAttendanceService $service */
                    $service = app(AcademicAttendanceService::class);
                    $holiday = $service->findHoliday($classroom->education_unit_id, $attendanceDate);
                    if ($holiday !== null) {
                        $validator->errors()->add(
                            'attendance_date',
                            "Tanggal {$attendanceDate} tercatat sebagai hari non-efektif/libur: {$holiday->title}."
                        );
                    }
                }

                $activeStudentIds = $isLive
                    ? $repo->students()
                        ->where('classroom_id', $classroomId)
                        ->where('status', StudentStatus::AKTIF->value)
                        ->pluck('id')
                        ->flip()
                    : Student::query()
                        ->where('classroom_id', $classroomId)
                        ->where('status', StudentStatus::AKTIF->value)
                        ->pluck('id')
                        ->flip();

                $seenStudentIds = [];

                foreach ((array) $this->input('records', []) as $index => $entry) {
                    $studentId = (int) ($entry['student_id'] ?? 0);

                    if (isset($seenStudentIds[$studentId])) {
                        $validator->errors()->add("records.{$index}.student_id", 'Terdapat duplikasi siswa dalam pengiriman absensi.');
                    }
                    $seenStudentIds[$studentId] = true;

                    if (! $activeStudentIds->has($studentId)) {
                        $validator->errors()->add(
                            "records.{$index}.student_id",
                            'Siswa tidak berstatus aktif pada kelas yang dipilih.'
                        );
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'academic_year_id.required' => 'Tahun ajaran wajib dipilih.',
            'semester_id.required' => 'Semester wajib dipilih.',
            'classroom_id.required' => 'Kelas wajib dipilih.',
            'attendance_date.required' => 'Tanggal absensi wajib diisi.',
            'records.required' => 'Daftar absensi siswa wajib diisi.',
            'records.*.status.required' => 'Status kehadiran setiap siswa harus dipilih (Hadir, Sakit, Izin, atau Alpa).',
            'records.*.status.in' => 'Status kehadiran tidak valid.',
        ];
    }
}
