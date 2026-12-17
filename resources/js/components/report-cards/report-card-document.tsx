import { Fragment } from 'react';

export interface ReportCardSubjectRow {
    subject_id: number;
    code: string;
    name: string;
    subject_group: string;
    sort_order: number;
    final_score: number | null;
    kkm: number;
    is_passed: boolean | null;
    predicate_grade: string | null;
    predicate_label: string | null;
    description: string | null;
}

export interface ReportCardDocumentData {
    meta: {
        report_card_id: number | null;
        status: string;
        status_label: string;
        version: number;
        is_test_data: boolean;
        published_at: string | null;
        published_by_name: string | null;
    };
    template: {
        id: number | null;
        name: string;
        version_number: number;
        school_level: string;
        foundation_name: string;
        school_name: string;
        school_address: string;
        school_phone: string;
        logo_path: string;
        report_title: string;
        subtitle: string | null;
        issue_place: string;
        issue_date: string;
        principal_name: string;
        principal_nip: string | null;
        show_nisn: boolean;
        show_birth_info: boolean;
        show_gender: boolean;
        show_phase: boolean;
        show_student_address: boolean;
        show_predicate: boolean;
        show_grade_description: boolean;
        show_subject_groups: boolean;
        show_extracurricular: boolean;
        show_attendance: boolean;
        show_homeroom_notes: boolean;
        show_promotion_decision: boolean;
        show_parent_signature: boolean;
    };
    academic_period: {
        academic_year_id: number;
        academic_year_name: string;
        semester_id: number;
        semester_name: string;
        semester_type: string;
    };
    student: {
        id: number;
        full_name: string;
        nis: string;
        nisn: string;
        birth_info: string;
        gender_label: string;
        address: string;
        school_name: string;
        unit_code: string;
        unit_level: string;
        classroom_name: string;
        grade_level: string;
        phase_label: string;
        homeroom_teacher_name: string;
        guardian_name: string | null;
    };
    subjects: ReportCardSubjectRow[];
    academic_summary: {
        total_subjects: number;
        graded_subjects: number;
        average_score: number | null;
        passed_count: number;
    };
    extracurriculars: Array<{
        id: number;
        name: string;
        participation_note: string;
        predicate: string;
        description: string;
        coach_name: string;
    }>;
    attendance: {
        hadir_count: number;
        sakit_count: number;
        izin_count: number;
        alpa_count: number;
        valid_days_count: number;
        attendance_percentage: number | null;
        has_data: boolean;
    };
    notes: {
        homeroom_notes: string | null;
        homeroom_recommendation: string | null;
        other_notes: string | null;
    };
    promotion: {
        status: string;
        status_label: string;
        note: string | null;
    };
    completeness: {
        total_subjects: number;
        graded_subjects: number;
        grades_complete: boolean;
        attendance_available: boolean;
        homeroom_notes_filled: boolean;
        missing_items: string[];
        is_ready_to_publish: boolean;
    };
}

/**
 * Dokumen Rapor 1 Halaman A4 (Portrait) yang selaras dengan output PDF DomPDF.
 */
export function ReportCardDocument({ document }: { document: ReportCardDocumentData }) {
    const {
        meta,
        template: tpl,
        academic_period: period,
        student: stu,
        subjects,
        academic_summary: summary,
        extracurriculars,
        attendance,
        notes,
        promotion,
    } = document;

    const colCount = 4 + (tpl.show_predicate ? 1 : 0) + (tpl.show_grade_description ? 1 : 0);

    const groupedMap = subjects.reduce<Record<string, ReportCardSubjectRow[]>>((acc, item) => {
        const key = item.subject_group || 'Mata Pelajaran';
        if (!acc[key]) {
            acc[key] = [];
        }
        acc[key].push(item);
        return acc;
    }, {});

    let runningNumber = 1;
    const isDense = subjects.length >= 9 || tpl.show_grade_description || extracurriculars.length >= 3;
    const isVeryDense = subjects.length >= 13;
    const cellPad = isVeryDense ? 'px-1.5 py-0.5' : isDense ? 'px-1.5 py-0.5' : 'px-2 py-1';
    const tableText = isVeryDense ? 'text-[10px] leading-tight' : isDense ? 'text-[10.5px] leading-snug' : 'text-[11px]';
    const sectionGap = isVeryDense ? 'space-y-2' : isDense ? 'space-y-2.5' : 'space-y-3';
    const sigGap = isVeryDense ? 'h-8 print:h-8' : isDense ? 'h-10 print:h-9' : 'h-12 print:h-10';

    return (
        <>
            <style>{'@media print { @page { size: A4 portrait; margin: 8mm; } }'}</style>
            <article className="mx-auto flex w-full max-w-[210mm] flex-col justify-between rounded-lg border border-black bg-white p-5 text-black shadow-[0_8px_24px_rgba(0,0,0,0.08)] sm:p-6 print:max-w-none print:break-inside-avoid print:rounded-none print:border-0 print:p-0 print:shadow-none">
                <div className={sectionGap}>
                    {/* Kop Rapor */}
                    <div className="flex items-center justify-between gap-3 border-b-2 border-black pb-2">
                        <div className="flex h-11 w-11 shrink-0 items-center justify-center sm:h-12 sm:w-12">
                            <img
                                src={tpl.logo_path || '/images/logo.png'}
                                alt="Logo Yayasan Pendidikan Putra Harapan"
                                className="h-11 w-11 object-contain sm:h-12 sm:w-12"
                            />
                        </div>
                        <div className="flex-1 text-center">
                            <p className="text-[10px] font-bold tracking-wider text-black uppercase">
                                {tpl.foundation_name}
                            </p>
                            <h2 className="text-sm font-bold text-black sm:text-base">{tpl.school_name}</h2>
                            <p className="text-[10px] text-neutral-700">
                                {tpl.school_address}
                                {tpl.school_phone ? ` • Telp. ${tpl.school_phone}` : ''}
                            </p>
                        </div>
                        <div className="hidden w-11 shrink-0 sm:block sm:w-12" aria-hidden="true" />
                    </div>

                {/* Judul Rapor */}
                <div className="rounded border border-black bg-neutral-100 px-3 py-1.5 text-center">
                    <h3 className="text-xs font-bold tracking-wide text-black uppercase sm:text-sm">
                        {tpl.report_title}
                    </h3>
                    <p className="text-[10px] font-medium text-black">
                        {tpl.subtitle ? `${tpl.subtitle} • ` : ''}
                        Tahun Akademik {period.academic_year_name} • {period.semester_name}
                    </p>
                </div>

                {/* Identitas Peserta Didik */}
                <div>
                    <h4 className="mb-1.5 border-l-3 border-black pl-2 text-[11px] font-bold tracking-wider text-black uppercase">
                        Identitas Peserta Didik
                    </h4>
                    <div className="overflow-x-auto">
                        <table className={`w-full border-collapse ${tableText}`}>
                            <tbody>
                                <tr className="border-b border-neutral-400">
                                    <td className="w-[17%] py-1 font-semibold text-neutral-700">Nama Lengkap</td>
                                    <td className="w-[2%] py-1 text-neutral-700">:</td>
                                    <td className="w-[31%] py-1 font-bold text-black">{stu.full_name}</td>
                                    <td className="w-[17%] py-1 font-semibold text-neutral-700">Nama Sekolah</td>
                                    <td className="w-[2%] py-1 text-neutral-700">:</td>
                                    <td className="w-[31%] py-1">{stu.school_name}</td>
                                </tr>
                                <tr className="border-b border-neutral-400">
                                    <td className="py-1 font-semibold text-neutral-700">
                                        NIS {tpl.show_nisn ? '/ NISN' : ''}
                                    </td>
                                    <td className="py-1 text-neutral-700">:</td>
                                    <td className="py-1">
                                        {stu.nis} {tpl.show_nisn ? `/ ${stu.nisn}` : ''}
                                    </td>
                                    <td className="py-1 font-semibold text-neutral-700">Kelas</td>
                                    <td className="py-1 text-neutral-700">:</td>
                                    <td className="py-1 font-bold text-black">{stu.classroom_name}</td>
                                </tr>
                                {(tpl.show_birth_info || tpl.show_phase) && (
                                    <tr className="border-b border-neutral-400">
                                        <td className="py-1 font-semibold text-neutral-700">
                                            {tpl.show_birth_info ? 'Tempat, Tgl Lahir' : ''}
                                        </td>
                                        <td className="py-1 text-neutral-700">{tpl.show_birth_info ? ':' : ''}</td>
                                        <td className="py-1">{tpl.show_birth_info ? stu.birth_info : ''}</td>
                                        <td className="py-1 font-semibold text-neutral-700">
                                            {tpl.show_phase ? 'Fase / Tingkat' : ''}
                                        </td>
                                        <td className="py-1 text-neutral-700">{tpl.show_phase ? ':' : ''}</td>
                                        <td className="py-1">{tpl.show_phase ? stu.phase_label : ''}</td>
                                    </tr>
                                )}
                                <tr className="border-b border-neutral-400">
                                    <td className="py-1 font-semibold text-neutral-700">
                                        {tpl.show_gender ? 'Jenis Kelamin' : ''}
                                    </td>
                                    <td className="py-1 text-neutral-700">{tpl.show_gender ? ':' : ''}</td>
                                    <td className="py-1">{tpl.show_gender ? stu.gender_label : ''}</td>
                                    <td className="py-1 font-semibold text-neutral-700">Wali Kelas</td>
                                    <td className="py-1 text-neutral-700">:</td>
                                    <td className="py-1">{stu.homeroom_teacher_name}</td>
                                </tr>
                                {tpl.show_student_address && (
                                    <tr className="border-b border-neutral-400">
                                        <td className="py-1 font-semibold text-neutral-700">Alamat Siswa</td>
                                        <td className="py-1 text-neutral-700">:</td>
                                        <td className="py-1" colSpan={4}>
                                            {stu.address}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Hasil Belajar Akademik */}
                <div>
                    <h4 className="mb-1.5 border-l-3 border-black pl-2 text-[11px] font-bold tracking-wider text-black uppercase">
                        Hasil Belajar Akademik
                    </h4>
                    <div className="overflow-x-auto">
                        <table className={`w-full border-collapse ${tableText}`}>
                            <thead>
                                <tr className="bg-neutral-100 text-black">
                                    <th className="w-8 border border-black px-1.5 py-1 text-center font-bold">No.</th>
                                    <th className="border border-black px-2 py-1 text-left font-bold">
                                        Mata Pelajaran
                                    </th>
                                    <th className="w-16 border border-black px-1.5 py-1 text-center font-bold">
                                        Nilai
                                    </th>
                                    <th className="w-14 border border-black px-1.5 py-1 text-center font-bold">
                                        KKM
                                    </th>
                                    {tpl.show_predicate && (
                                        <th className="w-16 border border-black px-1.5 py-1 text-center font-bold">
                                            Predikat
                                        </th>
                                    )}
                                    {tpl.show_grade_description && (
                                        <th className="border border-black px-2 py-1 text-left font-bold">
                                            Deskripsi Capaian Pembelajaran
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {subjects.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={colCount}
                                            className="border border-black px-2 py-3 text-center text-neutral-700 italic"
                                        >
                                            Belum ada daftar mata pelajaran yang terdaftar pada kelas dan unit ini.
                                        </td>
                                    </tr>
                                ) : tpl.show_subject_groups ? (
                                    Object.entries(groupedMap).map(([groupName, groupItems]) => (
                                        <Fragment key={groupName}>
                                             <tr className="bg-neutral-100 font-bold text-black">
                                                <td colSpan={colCount} className={`border border-black ${cellPad}`}>
                                                    {groupName}
                                                </td>
                                            </tr>
                                            {groupItems.map((sub) => {
                                                const no = runningNumber++;
                                                return (
                                                    <tr key={sub.subject_id} className="even:bg-white">
                                                        <td className={`border border-black text-center ${cellPad}`}>
                                                            {no}
                                                        </td>
                                                        <td className={`border border-black font-semibold ${cellPad}`}>
                                                            {sub.name}
                                                        </td>
                                                        <td className={`border border-black text-center font-bold ${cellPad}`}>
                                                            {sub.final_score !== null ? (
                                                                sub.final_score.toFixed(2)
                                                            ) : (
                                                                <span className="font-normal text-neutral-600 italic">
                                                                    Belum Diinput
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="border border-black px-1.5 py-1 text-center">
                                                            {sub.kkm.toFixed(2)}
                                                        </td>
                                                        {tpl.show_predicate && (
                                                            <td className="border border-black px-1.5 py-1 text-center">
                                                                {sub.predicate_grade ? (
                                                                    <span className="inline-block rounded border border-black bg-neutral-100 px-1.5 py-0.5 text-[10px] font-bold text-black">
                                                                        {sub.predicate_grade}
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-neutral-600">-</span>
                                                                )}
                                                            </td>
                                                        )}
                                                        {tpl.show_grade_description && (
                                                            <td className="border border-black px-2 py-1 text-slate-700">
                                                                {sub.description || '-'}
                                                            </td>
                                                        )}
                                                    </tr>
                                                );
                                            })}
                                        </Fragment>
                                    ))
                                ) : (
                                    subjects.map((sub, idx) => (
                                        <tr key={sub.subject_id} className="even:bg-white">
                                            <td className="border border-black px-1.5 py-1 text-center">
                                                {idx + 1}
                                            </td>
                                            <td className="border border-black px-2 py-1 font-semibold">
                                                {sub.name}
                                            </td>
                                            <td className="border border-black px-1.5 py-1 text-center font-bold">
                                                {sub.final_score !== null ? (
                                                    sub.final_score.toFixed(2)
                                                ) : (
                                                    <span className="font-normal text-neutral-600 italic">
                                                        Belum Diinput
                                                    </span>
                                                )}
                                            </td>
                                            <td className="border border-black px-1.5 py-1 text-center">
                                                {sub.kkm.toFixed(2)}
                                            </td>
                                            {tpl.show_predicate && (
                                                <td className="border border-black px-1.5 py-1 text-center">
                                                    {sub.predicate_grade ? (
                                                        <span className="inline-block rounded border border-black bg-neutral-100 px-1.5 py-0.5 text-[10px] font-bold text-black">
                                                            {sub.predicate_grade}
                                                        </span>
                                                    ) : (
                                                        <span className="text-neutral-600">-</span>
                                                    )}
                                                </td>
                                            )}
                                            {tpl.show_grade_description && (
                                                <td className="border border-black px-2 py-1 text-slate-700">
                                                    {sub.description || '-'}
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2 rounded border border-black bg-neutral-50 px-2.5 py-1 text-[11px]">
                        <span>
                            <strong>Ringkasan:</strong> {summary.graded_subjects}/{summary.total_subjects} mapel dinilai
                            • {summary.passed_count} tuntas KKM
                        </span>
                        <span>
                            <strong>Rata-rata Nilai:</strong>{' '}
                            {summary.average_score !== null ? summary.average_score.toFixed(2) : 'Belum Tersedia'}
                        </span>
                    </div>
                </div>

                {/* Ekstrakurikuler & Kehadiran Berdampingan */}
                {(tpl.show_extracurricular || tpl.show_attendance) && (
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-12 print:grid-cols-12">
                        {tpl.show_extracurricular && (
                            <div className={tpl.show_attendance ? 'md:col-span-7 print:col-span-7' : 'md:col-span-12'}>
                                <h4 className="mb-1.5 border-l-3 border-black pl-2 text-[11px] font-bold tracking-wider text-black uppercase">
                                    Kegiatan Ekstrakurikuler
                                </h4>
                                <div className="overflow-x-auto">
                                    <table className="w-full border-collapse text-[11px]">
                                        <thead>
                                            <tr className="bg-neutral-100 text-black">
                                                <th className="w-8 border border-black px-1.5 py-1 text-center font-bold">
                                                    No
                                                </th>
                                                <th className="border border-black px-2 py-1 text-left font-bold">
                                                    Kegiatan
                                                </th>
                                                <th className="w-20 border border-black px-1.5 py-1 text-center font-bold">
                                                    Predikat
                                                </th>
                                                <th className="border border-black px-2 py-1 text-left font-bold">
                                                    Keterangan &amp; Pembina
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {extracurriculars.length === 0 ? (
                                                <tr>
                                                    <td
                                                        colSpan={4}
                                                        className="border border-black px-2 py-2.5 text-center text-neutral-700 italic"
                                                    >
                                                        Belum ada ekstrakurikuler yang diikuti.
                                                    </td>
                                                </tr>
                                            ) : (
                                                extracurriculars.map((ext, idx) => (
                                                    <tr key={ext.id} className="even:bg-white">
                                                        <td className="border border-black px-1.5 py-1 text-center">
                                                            {idx + 1}
                                                        </td>
                                                        <td className="border border-black px-2 py-1 font-semibold">
                                                            {ext.name}
                                                        </td>
                                                        <td className="border border-black px-1.5 py-1 text-center font-semibold">
                                                            {ext.predicate}
                                                        </td>
                                                        <td className="border border-black px-2 py-1">
                                                            {ext.description !== '-'
                                                                ? ext.description
                                                                : ext.participation_note}{' '}
                                                            <span className="text-neutral-700">({ext.coach_name})</span>
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}

                        {tpl.show_attendance && (
                            <div
                                className={
                                    tpl.show_extracurricular ? 'md:col-span-5 print:col-span-5' : 'md:col-span-12'
                                }
                            >
                                <h4 className="mb-1.5 border-l-3 border-black pl-2 text-[11px] font-bold tracking-wider text-black uppercase">
                                    Rekapitulasi Kehadiran
                                </h4>
                                {!attendance.has_data ? (
                                    <div className="rounded border border-black bg-neutral-50 px-2.5 py-2 text-[11px] text-neutral-700 italic">
                                        Data absensi semester ini belum tersedia.
                                    </div>
                                ) : (
                                    <table className="w-full border-collapse text-[11px]">
                                        <thead>
                                            <tr className="bg-neutral-100 text-black">
                                                <th className="border border-black px-2 py-1 text-left font-bold">
                                                    Keterangan
                                                </th>
                                                <th className="w-28 border border-black px-2 py-1 text-center font-bold">
                                                    Jumlah
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td className="border border-black px-2 py-1">Sakit</td>
                                                <td className="border border-black px-2 py-1 text-center">
                                                    {attendance.sakit_count} hari
                                                </td>
                                            </tr>
                                            <tr>
                                                <td className="border border-black px-2 py-1">Izin</td>
                                                <td className="border border-black px-2 py-1 text-center">
                                                    {attendance.izin_count} hari
                                                </td>
                                            </tr>
                                            <tr>
                                                <td className="border border-black px-2 py-1">
                                                    Tanpa Keterangan (Alpa)
                                                </td>
                                                <td className="border border-black px-2 py-1 text-center">
                                                    {attendance.alpa_count} hari
                                                </td>
                                            </tr>
                                            <tr>
                                                <td className="border border-black px-2 py-1">
                                                    <strong>Total Hadir</strong> ({attendance.valid_days_count} hr)
                                                </td>
                                                <td className="border border-black px-2 py-1 text-center font-bold text-black">
                                                    {attendance.hadir_count} ({attendance.attendance_percentage ?? '-'}%)
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                )}
                            </div>
                        )}
                    </div>
                )}

                {/* Catatan Wali Kelas & Keputusan */}
                {tpl.show_homeroom_notes && (
                    <div>
                        <h4 className="mb-1 border-l-3 border-black pl-2 text-[11px] font-bold tracking-wider text-black uppercase">
                            Catatan Wali Kelas
                        </h4>
                        <div className="space-y-1 rounded border border-black bg-white px-2.5 py-2 text-[11px]">
                            {notes.homeroom_notes ? (
                                <p className="whitespace-pre-line text-black">{notes.homeroom_notes}</p>
                            ) : (
                                <p className="text-neutral-600 italic">Belum diisi oleh wali kelas.</p>
                            )}
                            {notes.homeroom_recommendation && (
                                <p className="text-black">
                                    <strong>Saran / Arahan:</strong> {notes.homeroom_recommendation}
                                </p>
                            )}
                            {notes.other_notes && (
                                <p className="text-black">
                                    <strong>Catatan Tambahan:</strong> {notes.other_notes}
                                </p>
                            )}
                        </div>
                    </div>
                )}

                {tpl.show_promotion_decision && (
                    <div className="rounded border border-black bg-neutral-50 px-2.5 py-1.5 text-[11px]">
                        <strong>Keputusan Sekolah: </strong>
                        {promotion.status === 'belum_ditetapkan' ? (
                            <span className="text-neutral-700 italic">
                                Belum ditetapkan oleh pihak sekolah yang berwenang.
                            </span>
                        ) : (
                            <span>
                                {promotion.status_label}
                                {promotion.note ? ` — ${promotion.note}` : ''}
                            </span>
                        )}
                    </div>
                )}

                {/* Pengesahan 3 Kolom dalam 1 Halaman */}
                <div className="grid grid-cols-1 gap-3 pt-2 text-center text-[11px] sm:grid-cols-3 print:break-inside-avoid print:grid-cols-3">
                    {tpl.show_parent_signature ? (
                        <div>
                            <p>Mengetahui,</p>
                            <p>Orang Tua / Wali</p>
                            <div className={sigGap} />
                            <p className="font-bold underline">
                                {stu.guardian_name || '..............................'}
                            </p>
                        </div>
                    ) : (
                        <div />
                    )}

                    <div>
                        <p className="hidden sm:block">&nbsp;</p>
                        <p>Wali Kelas {stu.classroom_name}</p>
                        <div className={sigGap} />
                        <p className="font-bold underline">{stu.homeroom_teacher_name}</p>
                    </div>

                    <div>
                        <p>
                            {tpl.issue_place}, {tpl.issue_date}
                        </p>
                        <p>Kepala Sekolah</p>
                        <div className={sigGap} />
                        <p className="font-bold underline">{tpl.principal_name}</p>
                        {tpl.principal_nip && <p className="text-[10px] text-neutral-700">NIP. {tpl.principal_nip}</p>}
                    </div>
                </div>
            </div>

            <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-black pt-1.5 text-[10px] text-neutral-700">
                <span>
                    {tpl.school_name} • {period.academic_year_name} ({period.semester_name})
                </span>
                <span>
                    Status: {meta.status_label} (Versi {meta.version})
                </span>
                <span>Halaman 1 dari 1</span>
            </div>
        </article>
        </>
    );
}
