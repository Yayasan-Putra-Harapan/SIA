<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN_YAYASAN = 'admin_yayasan';
    case ADMIN_SEKOLAH = 'admin_sekolah';
    case GURU = 'guru';
    case SISWA = 'siswa';
    case ALUMNI = 'alumni';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN_YAYASAN => 'Admin Yayasan',
            self::ADMIN_SEKOLAH => 'Admin Sekolah',
            self::GURU => 'Guru',
            self::SISWA => 'Siswa',
            self::ALUMNI => 'Alumni',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ADMIN_YAYASAN => 'Mengelola seluruh unit pendidikan (KB, TK, SD, SMP, SMA, Boarding School), pengguna, serta pemantauan akademik, alumni, dan analisis risiko.',
            self::ADMIN_SEKOLAH => 'Mengelola data akademik, guru, siswa, kelas, dan pemantauan analisis risiko pada unit pendidikan yang ditugaskan.',
            self::GURU => 'Mengelola nilai, absensi, serta memantau siswa dan hasil analisis risiko pada kelas dan mata pelajaran yang ditugaskan.',
            self::SISWA => 'Mengakses profil pribadi, informasi kelas, nilai akademik, dan riwayat absensi.',
            self::ALUMNI => 'Mengakses dan memperbarui profil alumni, layanan legalisasi dokumen, serta tracer study.',
        };
    }

    public function dashboardRoute(): string
    {
        return match ($this) {
            self::ADMIN_YAYASAN => 'admin-yayasan.dashboard',
            self::ADMIN_SEKOLAH => 'admin-sekolah.dashboard',
            self::GURU => 'guru.dashboard',
            self::SISWA => 'siswa.dashboard',
            self::ALUMNI => 'alumni.dashboard',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
