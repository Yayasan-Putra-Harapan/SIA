import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, History, Plus, Save, Settings, Trash2 } from 'lucide-react';
import { FormEventHandler } from 'react';

interface PredicateRule {
    min: number;
    max: number;
    grade: string;
    label: string;
}

interface SubjectConfigRow {
    subject_id: number;
    code: string;
    name: string;
    default_kkm: number;
    is_active: boolean;
    subject_group: string;
    sort_order: number;
    is_included: boolean;
    custom_description_template: string;
}

interface ReportCardTemplatePageProps {
    unit: EducationUnitSummary;
    units: EducationUnitSummary[];
    isFoundationAdmin: boolean;
    template: {
        id: number | null;
        version_number: number;
        name: string;
        foundation_name: string;
        school_name: string;
        school_address: string;
        school_phone: string;
        logo_path: string;
        report_title: string;
        subtitle: string;
        issue_place: string;
        issue_date: string;
        principal_name: string;
        principal_nip: string;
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
        predicate_rules: PredicateRule[];
        notes: string;
    };
    subjectConfigs: SubjectConfigRow[];
    versions: Array<{
        id: number;
        name: string;
        version_number: number;
        is_active: boolean;
        updated_by: string;
        updated_at: string | null;
    }>;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Rapor Peserta Didik', href: '/rapor' },
    { title: 'Pengaturan Template Rapor', href: '/rapor/template' },
];

export default function ReportCardTemplatePage({
    unit,
    units,
    isFoundationAdmin,
    template,
    subjectConfigs,
    versions,
}: ReportCardTemplatePageProps) {
    const { data, setData, put, processing, errors } = useForm({
        ...template,
        subjects: subjectConfigs,
    });

    const toggleFlag = (key: keyof typeof data, checked: boolean) => {
        setData(key, checked as never);
    };

    const moveSubject = (index: number, direction: -1 | 1) => {
        const nextIndex = index + direction;
        if (nextIndex < 0 || nextIndex >= data.subjects.length) return;

        const copy = [...data.subjects];
        const [moved] = copy.splice(index, 1);
        copy.splice(nextIndex, 0, moved);

        setData(
            'subjects',
            copy.map((item, idx) => ({
                ...item,
                sort_order: idx + 1,
            }))
        );
    };

    const updateSubjectField = <K extends keyof SubjectConfigRow>(index: number, key: K, val: SubjectConfigRow[K]) => {
        const copy = [...data.subjects];
        copy[index] = {
            ...copy[index],
            [key]: val,
        };
        setData('subjects', copy);
    };

    const updatePredicate = <K extends keyof PredicateRule>(index: number, key: K, val: PredicateRule[K]) => {
        const copy = [...data.predicate_rules];
        copy[index] = {
            ...copy[index],
            [key]: val,
        };
        setData('predicate_rules', copy);
    };

    const addPredicateRule = () => {
        setData('predicate_rules', [...data.predicate_rules, { min: 0, max: 69.99, grade: 'D', label: 'Perlu Bimbingan' }]);
    };

    const removePredicateRule = (index: number) => {
        if (data.predicate_rules.length <= 1) return;
        setData(
            'predicate_rules',
            data.predicate_rules.filter((_, i) => i !== index)
        );
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('report-cards.template.update', unit.id), {
            preserveScroll: true,
        });
    };

    const componentToggles: Array<{ key: keyof typeof data; label: string; hint: string }> = [
        { key: 'show_nisn', label: 'Tampilkan NISN', hint: 'Menampilkan nomor NISN pada tabel identitas.' },
        { key: 'show_birth_info', label: 'Tempat & Tanggal Lahir', hint: 'Menampilkan informasi kelahiran peserta didik.' },
        { key: 'show_gender', label: 'Jenis Kelamin', hint: 'Menampilkan jenis kelamin pada tabel identitas.' },
        { key: 'show_phase', label: 'Fase / Tingkat', hint: 'Menampilkan fase kurikulum atau tingkat kelas.' },
        { key: 'show_student_address', label: 'Alamat Peserta Didik', hint: 'Menampilkan alamat tempat tinggal siswa.' },
        { key: 'show_predicate', label: 'Predikat Nilai Otomatis', hint: 'Menampilkan kolom predikat sesuai rentang aturan.' },
        { key: 'show_grade_description', label: 'Deskripsi Capaian Belajar', hint: 'Menampilkan uraian capaian kompetensi nilai.' },
        { key: 'show_subject_groups', label: 'Kelompok / Peminatan Mapel', hint: 'Mengelompokkan mata pelajaran (disarankan untuk SMA).' },
        { key: 'show_extracurricular', label: 'Bagian Ekstrakurikuler', hint: 'Menampilkan daftar ekstrakurikuler yang diikuti.' },
        { key: 'show_attendance', label: 'Rekap Kehadiran Semester', hint: 'Menampilkan Sakit, Izin, Alpa, dan Hadir.' },
        { key: 'show_homeroom_notes', label: 'Catatan Wali Kelas', hint: 'Menampilkan catatan, saran, dan arahan wali kelas.' },
        { key: 'show_promotion_decision', label: 'Keputusan Kenaikan Kelas', hint: 'Menampilkan keterangan kenaikan kelas / kelulusan.' },
        { key: 'show_parent_signature', label: 'Tanda Tangan Orang Tua/Wali', hint: 'Menyediakan ruang tanda tangan wali siswa pada pengesahan.' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Pengaturan Template Rapor - ${unit.code}`} />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                                <Settings className="h-3.5 w-3.5" />
                                <span>Konfigurasi Template Rapor</span>
                            </Badge>
                            <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                {unit.code} • Versi {template.version_number}
                            </Badge>
                        </>
                    }
                    title={`Pengaturan Template Rapor — ${unit.name}`}
                    description="Sesuaikan kop surat, komponen identitas, aturan predikat, urutan & pengelompokan mata pelajaran, serta pejabat pengesahan. Perubahan template tidak mengubah rapor semester lalu yang telah terbit."
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href={route('report-cards.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Kembali ke Daftar Rapor
                            </Link>
                        </Button>
                    }
                />

                {isFoundationAdmin && (
                    <Card>
                        <CardContent className="flex flex-col gap-3 pt-5 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p className="text-sm font-semibold text-[#12618F]">Pilih Unit Pendidikan</p>
                                <p className="text-xs text-muted-foreground">
                                    Setiap jenjang (KB, TK, SD, SMP, SMA, Boarding School) memiliki template terpisah.
                                </p>
                            </div>
                            <div className="w-full sm:w-72">
                                <Select
                                    value={String(unit.id)}
                                    onValueChange={(v) =>
                                        router.get(
                                            route('report-cards.template.index'),
                                            { education_unit_id: v },
                                            { preserveState: false }
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code} — {u.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <form onSubmit={handleSubmit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                        {/* Kop, Identitas Sekolah & Pengesahan */}
                        <Card className="lg:col-span-2">
                            <CardHeader>
                                <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                    Kop Rapor, Identitas Sekolah &amp; Pejabat Pengesahan
                                </CardTitle>
                                <CardDescription>
                                    Informasi ini dicetak langsung pada Bagian A Kop Rapor dan Halaman 3 Pengesahan.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="tpl_name">Nama Template</Label>
                                        <Input
                                            id="tpl_name"
                                            value={data.name}
                                            onChange={(e) => setData('name', e.target.value)}
                                            required
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="report_title">Judul Dokumen Rapor</Label>
                                        <Input
                                            id="report_title"
                                            value={data.report_title}
                                            onChange={(e) => setData('report_title', e.target.value)}
                                            required
                                        />
                                        <InputError message={errors.report_title} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="foundation_name">Nama Yayasan</Label>
                                        <Input
                                            id="foundation_name"
                                            value={data.foundation_name}
                                            onChange={(e) => setData('foundation_name', e.target.value)}
                                            required
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="school_name">Nama Unit Sekolah</Label>
                                        <Input
                                            id="school_name"
                                            value={data.school_name}
                                            onChange={(e) => setData('school_name', e.target.value)}
                                            required
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="subtitle">Subjudul / Satuan Pendidikan</Label>
                                        <Input
                                            id="subtitle"
                                            value={data.subtitle}
                                            onChange={(e) => setData('subtitle', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="school_phone">Nomor Telepon Sekolah</Label>
                                        <Input
                                            id="school_phone"
                                            value={data.school_phone}
                                            onChange={(e) => setData('school_phone', e.target.value)}
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="school_address">Alamat Lengkap Sekolah</Label>
                                    <Input
                                        id="school_address"
                                        value={data.school_address}
                                        onChange={(e) => setData('school_address', e.target.value)}
                                    />
                                </div>

                                <div className="flex flex-col gap-3 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3.5 sm:flex-row sm:items-center">
                                    <img
                                        src={data.logo_path || '/images/logo.png'}
                                        alt="Logo Resmi Yayasan"
                                        className="h-14 w-14 shrink-0 rounded-lg border border-sky-200 bg-white object-contain p-1"
                                    />
                                    <div className="flex-1 space-y-1.5">
                                        <Label htmlFor="logo_path">Lokasi Aset Logo Yayasan</Label>
                                        <Input
                                            id="logo_path"
                                            value={data.logo_path}
                                            onChange={(e) => setData('logo_path', e.target.value)}
                                            placeholder="/images/logo.png"
                                        />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 gap-4 border-t pt-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="issue_place">Tempat Penerbitan</Label>
                                        <Input
                                            id="issue_place"
                                            value={data.issue_place}
                                            onChange={(e) => setData('issue_place', e.target.value)}
                                            required
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="issue_date">Tanggal Penerbitan Rapor</Label>
                                        <Input
                                            id="issue_date"
                                            type="date"
                                            value={data.issue_date}
                                            onChange={(e) => setData('issue_date', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="principal_name">Nama Kepala Sekolah</Label>
                                        <Input
                                            id="principal_name"
                                            value={data.principal_name}
                                            onChange={(e) => setData('principal_name', e.target.value)}
                                            placeholder="Nama kepala sekolah beserta gelar"
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="principal_nip">NIP Kepala Sekolah (Opsional)</Label>
                                        <Input
                                            id="principal_nip"
                                            value={data.principal_nip}
                                            onChange={(e) => setData('principal_nip', e.target.value)}
                                        />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Riwayat Versi Template */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-200">
                                    <History className="h-4 w-4 text-[#08A9E8]" />
                                    <span>Riwayat Versi Template</span>
                                </CardTitle>
                                <CardDescription>
                                    Jika template sudah dipakai untuk rapor terbit, penyimpanan akan membuat versi baru
                                    secara otomatis.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-xs">
                                {versions.length === 0 ? (
                                    <p className="text-muted-foreground">Belum ada versi tersimpan di database.</p>
                                ) : (
                                    versions.map((ver) => (
                                        <div
                                            key={ver.id}
                                            className="flex items-center justify-between rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/70 p-2.5"
                                        >
                                            <div>
                                                <p className="font-semibold text-[#12618F]">
                                                    Versi {ver.version_number}
                                                </p>
                                                <p className="text-muted-foreground">
                                                    {ver.updated_by} • {ver.updated_at}
                                                </p>
                                            </div>
                                            <Badge variant={ver.is_active ? 'default' : 'outline'}>
                                                {ver.is_active ? 'Aktif' : 'Arsip'}
                                            </Badge>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Komponen Rapor */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                Pengaturan Komponen Dokumen Rapor
                            </CardTitle>
                            <CardDescription>
                                Aktifkan atau nonaktifkan bagian rapor sesuai kebutuhan jenjang {unit.level.toUpperCase()}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {componentToggles.map((item) => (
                                <label
                                    key={String(item.key)}
                                    className="flex cursor-pointer items-start gap-3 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/50 p-3 transition-colors hover:bg-[#F4FAFD]"
                                >
                                    <Checkbox
                                        checked={Boolean(data[item.key])}
                                        onCheckedChange={(checked) => toggleFlag(item.key, checked === true)}
                                        className="mt-0.5"
                                    />
                                    <div className="space-y-0.5">
                                        <p className="text-sm font-semibold text-[#0F2D4A]">{item.label}</p>
                                        <p className="text-xs text-muted-foreground">{item.hint}</p>
                                    </div>
                                </label>
                            ))}
                        </CardContent>
                    </Card>

                    {/* Aturan Predikat */}
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                    Aturan Rentang Predikat Nilai
                                </CardTitle>
                                <CardDescription>
                                    Predikat ditentukan otomatis dari nilai akhir berdasarkan aturan unit sekolah.
                                </CardDescription>
                            </div>
                            <Button type="button" variant="outline" size="sm" onClick={addPredicateRule}>
                                <Plus className="mr-1.5 h-3.5 w-3.5" />
                                Tambah Rentang
                            </Button>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                {data.predicate_rules.map((rule, idx) => (
                                    <div
                                        key={idx}
                                        className="flex flex-wrap items-center gap-2 rounded-xl border border-[#DDF4FF] p-3"
                                    >
                                        <Input
                                            type="number"
                                            step="0.01"
                                            className="w-20"
                                            value={rule.min}
                                            onChange={(e) => updatePredicate(idx, 'min', Number(e.target.value))}
                                            aria-label="Nilai Minimum"
                                        />
                                        <span className="text-xs text-muted-foreground">s/d</span>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            className="w-20"
                                            value={rule.max}
                                            onChange={(e) => updatePredicate(idx, 'max', Number(e.target.value))}
                                            aria-label="Nilai Maksimum"
                                        />
                                        <Input
                                            className="w-16"
                                            value={rule.grade}
                                            onChange={(e) => updatePredicate(idx, 'grade', e.target.value)}
                                            placeholder="A"
                                            aria-label="Huruf Predikat"
                                        />
                                        <Input
                                            className="min-w-28 flex-1"
                                            value={rule.label}
                                            onChange={(e) => updatePredicate(idx, 'label', e.target.value)}
                                            placeholder="Sangat Baik"
                                            aria-label="Keterangan Predikat"
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={data.predicate_rules.length <= 1}
                                            onClick={() => removePredicateRule(idx)}
                                            title="Hapus baris"
                                        >
                                            <Trash2 className="h-4 w-4 text-rose-500" />
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Daftar & Urutan Mata Pelajaran */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                Daftar, Kelompok &amp; Urutan Mata Pelajaran Rapor
                            </CardTitle>
                            <CardDescription>
                                Atur mata pelajaran yang ditampilkan pada rapor unit {unit.code}, urutan tampil, serta
                                pengelompokan mata pelajaran (mis. untuk SMA).
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {data.subjects.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada mata pelajaran aktif pada unit ini. Tambahkan melalui Master Data → Mata
                                    Pelajaran terlebih dahulu.
                                </p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Tampil</TableHead>
                                            <TableHead>Urutan</TableHead>
                                            <TableHead>Mata Pelajaran</TableHead>
                                            <TableHead>Kelompok Mapel (Opsional)</TableHead>
                                            <TableHead>Templat Deskripsi Bawaan (Opsional)</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {data.subjects.map((sub, idx) => (
                                            <TableRow key={sub.subject_id}>
                                                <TableCell>
                                                    <Checkbox
                                                        checked={sub.is_included}
                                                        onCheckedChange={(checked) =>
                                                            updateSubjectField(idx, 'is_included', checked === true)
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex items-center gap-1">
                                                        <span className="w-6 font-mono text-xs font-semibold">
                                                            {idx + 1}
                                                        </span>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            className="h-7 w-7"
                                                            disabled={idx === 0}
                                                            onClick={() => moveSubject(idx, -1)}
                                                        >
                                                            <ArrowUp className="h-3.5 w-3.5" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            className="h-7 w-7"
                                                            disabled={idx === data.subjects.length - 1}
                                                            onClick={() => moveSubject(idx, 1)}
                                                        >
                                                            <ArrowDown className="h-3.5 w-3.5" />
                                                        </Button>
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <p className="font-semibold">{sub.name}</p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {sub.code} • KKM Default {sub.default_kkm}
                                                    </p>
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        value={sub.subject_group}
                                                        onChange={(e) =>
                                                            updateSubjectField(idx, 'subject_group', e.target.value)
                                                        }
                                                        placeholder="Mis. Kelompok Umum / Peminatan"
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        value={sub.custom_description_template}
                                                        onChange={(e) =>
                                                            updateSubjectField(
                                                                idx,
                                                                'custom_description_template',
                                                                e.target.value
                                                            )
                                                        }
                                                        placeholder="Dipakai jika catatan nilai guru kosong"
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={processing}
                            className="w-full rounded-xl bg-[#08A9E8] text-white hover:bg-[#12618F] sm:w-auto"
                        >
                            <Save className="mr-2 h-4 w-4" />
                            Simpan Pengaturan Template
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
