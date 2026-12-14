import { FlashBanner } from '@/components/master-data/flash-banner';
import { StatusBadge } from '@/components/master-data/status-badge';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle, Pencil, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface SubjectShowProps {
    subject: {
        id: number;
        education_unit_id: number;
        code: string;
        name: string;
        default_kkm: number;
        is_active: boolean;
        teacher_assignments_count: number;
        education_unit: { id: number; code: string; name: string };
        kkm_histories: Array<{
            id: number;
            kkm: number;
            notes: string | null;
            academic_year: { id: number; name: string; is_active: boolean };
        }>;
    };
    academicYears: Array<{ id: number; name: string; education_unit_id: number | null; is_active: boolean }>;
}

export default function SubjectShow({ subject, academicYears }: SubjectShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/mata-pelajaran' },
        { title: 'Mata Pelajaran & KKM', href: '/master-data/mata-pelajaran' },
        { title: subject.code, href: '#' },
    ];

    const eligibleYears = academicYears.filter(
        (y) => y.education_unit_id === null || y.education_unit_id === subject.education_unit_id
    );

    const kkmForm = useForm({
        academic_year_id: String(eligibleYears.find((y) => y.is_active)?.id ?? eligibleYears[0]?.id ?? ''),
        kkm: String(subject.default_kkm),
        notes: '',
    });

    const submitKkm: FormEventHandler = (e) => {
        e.preventDefault();
        kkmForm.transform((d) => ({
            academic_year_id: Number(d.academic_year_id),
            kkm: Number(d.kkm),
            notes: d.notes || null,
        }));
        kkmForm.post(route('master-data.subjects.kkm.upsert', subject.id), {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Mata Pelajaran - ${subject.name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge variant="outline">{subject.education_unit.code}</Badge>
                            <Badge variant="secondary" className="font-mono text-xs">
                                {subject.code}
                            </Badge>
                            <StatusBadge active={subject.is_active} />
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">{subject.name}</h1>
                        <p className="text-sm text-muted-foreground">
                            {subject.education_unit.name} • KKM Default: {subject.default_kkm}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                            <Link href={route('master-data.subjects.edit', subject.id)}>
                                <Pencil className="mr-2 h-4 w-4" />
                                Edit Mapel
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('master-data.subjects.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-2 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Riwayat KKM per Tahun Ajaran</CardTitle>
                            <CardDescription>
                                Perubahan KKM disimpan per tahun ajaran agar interpretasi data historis tetap terjaga.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {subject.kkm_histories.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground dark:border-sky-900">
                                    Belum ada riwayat KKM per tahun ajaran. Tambahkan di panel sebelah kanan.
                                </div>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Tahun Ajaran</TableHead>
                                            <TableHead>Nilai KKM</TableHead>
                                            <TableHead>Catatan</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {subject.kkm_histories.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell className="font-medium">
                                                    {item.academic_year.name}{' '}
                                                    {item.academic_year.is_active && (
                                                        <Badge className="ml-1 bg-sky-600 text-white">Aktif</Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="secondary" className="font-semibold">
                                                        {item.kkm}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {item.notes || '-'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Atur KKM Tahun Ajaran</CardTitle>
                            <CardDescription>Tetapkan atau perbarui KKM untuk tahun ajaran tertentu.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitKkm} className="space-y-4">
                                <div className="space-y-2">
                                    <Label htmlFor="academic_year_id">Tahun Ajaran</Label>
                                    <Select
                                        value={kkmForm.data.academic_year_id}
                                        onValueChange={(val) => kkmForm.setData('academic_year_id', val)}
                                    >
                                        <SelectTrigger id="academic_year_id">
                                            <SelectValue placeholder="Pilih tahun ajaran" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {eligibleYears.map((y) => (
                                                <SelectItem key={y.id} value={String(y.id)}>
                                                    {y.name} {y.is_active ? '(Aktif)' : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={kkmForm.errors.academic_year_id} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="kkm">Nilai KKM (0–100)</Label>
                                    <Input
                                        id="kkm"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.5"
                                        value={kkmForm.data.kkm}
                                        onChange={(e) => kkmForm.setData('kkm', e.target.value)}
                                        required
                                    />
                                    <InputError message={kkmForm.errors.kkm} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="notes">Catatan (Opsional)</Label>
                                    <Input
                                        id="notes"
                                        value={kkmForm.data.notes}
                                        onChange={(e) => kkmForm.setData('notes', e.target.value)}
                                        placeholder="Contoh: Penyesuaian kurikulum"
                                    />
                                    <InputError message={kkmForm.errors.notes} />
                                </div>

                                <Button
                                    type="submit"
                                    className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                    disabled={kkmForm.processing}
                                >
                                    {kkmForm.processing ? (
                                        <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Save className="mr-2 h-4 w-4" />
                                    )}
                                    Simpan KKM
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
