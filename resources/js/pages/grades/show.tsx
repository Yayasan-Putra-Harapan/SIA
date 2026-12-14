import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface GradeShowProps {
    grade: {
        id: number;
        final_score: number;
        kkm_snapshot: number;
        is_passed: boolean;
        notes: string | null;
        student: { id: number; nis: string | null; full_name: string };
        education_unit: { code: string; name: string };
        classroom: { name: string };
        subject: { code: string; name: string };
        academic_year: { name: string };
        semester: { name: string };
        teacher: { full_name: string } | null;
        histories: Array<{
            id: number;
            previous_score: number | null;
            new_score: number;
            previous_kkm: number | null;
            new_kkm: number;
            reason: string | null;
            created_at: string;
            changed_by_user: { name: string } | null;
        }>;
    };
    scale: { min: number; max: number };
    canEdit: boolean;
}

export default function GradeShow({ grade, scale, canEdit }: GradeShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Daftar Nilai Akademik', href: '/nilai' },
        { title: grade.student.full_name, href: '#' },
    ];

    const form = useForm({
        final_score: String(grade.final_score),
        notes: grade.notes ?? '',
        reason: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            final_score: Number(d.final_score),
            notes: d.notes || null,
            reason: d.reason || null,
        }));
        form.put(route('grades.update', grade.id), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Nilai - ${grade.student.full_name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge variant="outline">{grade.education_unit.code}</Badge>
                            <Badge className={grade.is_passed ? 'bg-sky-600 text-white' : 'bg-red-600 text-white'}>
                                {grade.is_passed ? 'Tuntas' : 'Belum Tuntas'}
                            </Badge>
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            {grade.student.full_name} — {grade.subject.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelas {grade.classroom.name} • {grade.semester.name} ({grade.academic_year.name})
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('grades.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Informasi Nilai</CardTitle>
                            <CardDescription>
                                KKM historis saat nilai direkam: <strong>{grade.kkm_snapshot}</strong>
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {canEdit ? (
                                <form onSubmit={submit} className="space-y-4">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="final_score">
                                            Nilai Akhir ({scale.min}–{scale.max})
                                        </Label>
                                        <Input
                                            id="final_score"
                                            type="number"
                                            min={scale.min}
                                            max={scale.max}
                                            step="0.01"
                                            value={form.data.final_score}
                                            onChange={(e) => form.setData('final_score', e.target.value)}
                                            required
                                        />
                                        <InputError message={form.errors.final_score} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="notes">Catatan</Label>
                                        <Input
                                            id="notes"
                                            value={form.data.notes}
                                            onChange={(e) => form.setData('notes', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="reason">Alasan Perubahan</Label>
                                        <Input
                                            id="reason"
                                            value={form.data.reason}
                                            onChange={(e) => form.setData('reason', e.target.value)}
                                            placeholder="Contoh: Koreksi nilai ujian"
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                        disabled={form.processing}
                                    >
                                        {form.processing ? (
                                            <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                        ) : (
                                            <Save className="mr-2 h-4 w-4" />
                                        )}
                                        Perbarui Nilai
                                    </Button>
                                </form>
                            ) : (
                                <div className="space-y-2 text-sm">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Nilai Akhir</span>
                                        <span className="font-bold">{grade.final_score}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">KKM</span>
                                        <span>{grade.kkm_snapshot}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Catatan</span>
                                        <span>{grade.notes || '-'}</span>
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-2 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Riwayat Perubahan Nilai</CardTitle>
                            <CardDescription>Audit log perubahan nilai akhir siswa.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Waktu</TableHead>
                                        <TableHead>Nilai Lama</TableHead>
                                        <TableHead>Nilai Baru</TableHead>
                                        <TableHead>Alasan</TableHead>
                                        <TableHead>Pengubah</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {grade.histories.map((h) => (
                                        <TableRow key={h.id}>
                                            <TableCell className="text-xs">
                                                {new Date(h.created_at).toLocaleString('id-ID')}
                                            </TableCell>
                                            <TableCell>{h.previous_score ?? '-'}</TableCell>
                                            <TableCell className="font-semibold">{h.new_score}</TableCell>
                                            <TableCell>{h.reason || '-'}</TableCell>
                                            <TableCell>{h.changed_by_user?.name ?? '-'}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
