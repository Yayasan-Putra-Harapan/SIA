import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Plus, Save, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface QuestionDraft {
    question_text: string;
    question_type: string;
    is_required: boolean;
    category_key: string;
    optionsText: string;
}

interface CreateTracerProps {
    units: EducationUnitSummary[];
    questionTypes: Array<{ value: string; label: string }>;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tracer Study', href: '/kelola-alumni/tracer-study' },
    { title: 'Buat Periode Baru', href: '/kelola-alumni/tracer-study/buat' },
];

export default function TracerStudyAdminCreate({ units, questionTypes }: CreateTracerProps) {
    const [title, setTitle] = useState('');
    const [description, setDescription] = useState('');
    const [educationUnitId, setEducationUnitId] = useState('all');
    const [yearsText, setYearsText] = useState('');
    const [startsAt, setStartsAt] = useState('');
    const [endsAt, setEndsAt] = useState('');
    const [isActive, setIsActive] = useState(true);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const [questions, setQuestions] = useState<QuestionDraft[]>([
        {
            question_text: 'Status aktivitas Anda saat ini setelah lulus?',
            question_type: 'single_choice',
            is_required: true,
            category_key: 'employment_status',
            optionsText: 'Bekerja, Melanjutkan Kuliah, Wirausaha, Mencari Kerja, Lainnya',
        },
        {
            question_text: 'Nama instansi, perusahaan, atau perguruan tinggi saat ini',
            question_type: 'short_text',
            is_required: false,
            category_key: 'institution_name',
            optionsText: '',
        },
        {
            question_text: 'Tingkat kesesuaian pendidikan dengan bidang kerja / studi saat ini (1-5)',
            question_type: 'rating_scale',
            is_required: false,
            category_key: 'relevance_scale',
            optionsText: '',
        },
    ]);

    const addQuestion = () => {
        setQuestions((prev) => [
            ...prev,
            {
                question_text: '',
                question_type: 'short_text',
                is_required: false,
                category_key: '',
                optionsText: '',
            },
        ]);
    };

    const removeQuestion = (index: number) => {
        setQuestions((prev) => prev.filter((_, idx) => idx !== index));
    };

    const updateQuestion = (index: number, patch: Partial<QuestionDraft>) => {
        setQuestions((prev) => prev.map((q, idx) => (idx === index ? { ...q, ...patch } : q)));
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        const targetGraduationYears = yearsText
            .split(',')
            .map((y) => y.trim())
            .filter((y) => y !== '');

        const formattedQuestions = questions.map((q) => ({
            question_text: q.question_text,
            question_type: q.question_type,
            is_required: q.is_required,
            category_key: q.category_key || null,
            options: q.optionsText
                .split(',')
                .map((opt) => opt.trim())
                .filter((opt) => opt !== ''),
        }));

        router.post(
            route('alumni-admin.tracer.store'),
            {
                title,
                description: description || null,
                education_unit_id: educationUnitId !== 'all' ? Number(educationUnitId) : null,
                target_graduation_years: targetGraduationYears.length > 0 ? targetGraduationYears : null,
                starts_at: startsAt || null,
                ends_at: endsAt || null,
                is_active: isActive,
                questions: formattedQuestions,
            },
            {
                onError: (err) => setErrors(err),
                onFinish: () => setProcessing(false),
            }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Buat Periode Tracer Study" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            Buat Periode &amp; Kuesioner Tracer Study
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Susun pertanyaan fleksibel sesuai kebutuhan survei lulusan Yayasan Putra Harapan.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('alumni-admin.tracer.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Informasi Periode</CardTitle>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div className="space-y-1.5 md:col-span-2">
                                <Label htmlFor="ts-title">Judul Periode Tracer Study</Label>
                                <Input
                                    id="ts-title"
                                    value={title}
                                    onChange={(e) => setTitle(e.target.value)}
                                    placeholder="Contoh: Tracer Study Lulusan Tahun 2026"
                                    required
                                />
                                <InputError message={errors.title} />
                            </div>

                            <div className="space-y-1.5 md:col-span-2">
                                <Label htmlFor="ts-desc">Deskripsi / Pengantar</Label>
                                <Input
                                    id="ts-desc"
                                    value={description}
                                    onChange={(e) => setDescription(e.target.value)}
                                    placeholder="Tujuan pengisian kuesioner bagi alumni"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label>Cakupan Unit Pendidikan</Label>
                                <Select value={educationUnitId} onValueChange={setEducationUnitId}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Seluruh Unit Yayasan</SelectItem>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code} - {u.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="ts-years">Tahun Lulusan Sasaran (Pisahkan dengan koma)</Label>
                                <Input
                                    id="ts-years"
                                    value={yearsText}
                                    onChange={(e) => setYearsText(e.target.value)}
                                    placeholder="Kosongkan untuk semua angkatan, atau misal: 2024, 2025"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="ts-start">Tanggal Mulai (Opsional)</Label>
                                <Input
                                    id="ts-start"
                                    type="date"
                                    value={startsAt}
                                    onChange={(e) => setStartsAt(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="ts-end">Tanggal Selesai (Opsional)</Label>
                                <Input
                                    id="ts-end"
                                    type="date"
                                    value={endsAt}
                                    onChange={(e) => setEndsAt(e.target.value)}
                                />
                            </div>

                            <Label className="flex items-center gap-2 text-sm font-normal">
                                <Checkbox
                                    checked={isActive}
                                    onCheckedChange={(checked) => setIsActive(Boolean(checked))}
                                />
                                <span>Aktifkan periode ini segera untuk alumni</span>
                            </Label>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-base">Daftar Pertanyaan ({questions.length})</CardTitle>
                                <CardDescription>Tambahkan pertanyaan sesuai kebutuhan penelusuran.</CardDescription>
                            </div>
                            <Button type="button" variant="outline" onClick={addQuestion}>
                                <Plus className="mr-2 h-4 w-4 text-sky-600" />
                                Tambah Pertanyaan
                            </Button>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <InputError message={errors.questions} />
                            {questions.map((q, index) => (
                                <div
                                    key={index}
                                    className="space-y-3 rounded-xl border border-sky-100 bg-sky-50/30 p-4 dark:border-sky-900 dark:bg-slate-900/40"
                                >
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-semibold text-sky-700">Pertanyaan #{index + 1}</span>
                                        {questions.length > 1 && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                className="text-rose-600"
                                                onClick={() => removeQuestion(index)}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        )}
                                    </div>
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                        <div className="space-y-1 md:col-span-2">
                                            <Label>Teks Pertanyaan</Label>
                                            <Input
                                                value={q.question_text}
                                                onChange={(e) =>
                                                    updateQuestion(index, { question_text: e.target.value })
                                                }
                                                required
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label>Tipe Jawaban</Label>
                                            <Select
                                                value={q.question_type}
                                                onValueChange={(value) =>
                                                    updateQuestion(index, { question_type: value })
                                                }
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {questionTypes.map((qt) => (
                                                        <SelectItem key={qt.value} value={qt.value}>
                                                            {qt.label}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>

                                    {(q.question_type === 'single_choice' || q.question_type === 'multiple_choice') && (
                                        <div className="space-y-1">
                                            <Label>Opsi Pilihan (Pisahkan dengan koma)</Label>
                                            <Input
                                                value={q.optionsText}
                                                onChange={(e) =>
                                                    updateQuestion(index, { optionsText: e.target.value })
                                                }
                                                placeholder="Opsi A, Opsi B, Opsi C"
                                            />
                                        </div>
                                    )}

                                    <Label className="flex items-center gap-2 text-xs font-normal">
                                        <Checkbox
                                            checked={q.is_required}
                                            onCheckedChange={(checked) =>
                                                updateQuestion(index, { is_required: Boolean(checked) })
                                            }
                                        />
                                        <span>Wajib diisi alumni sebelum kirim final</span>
                                    </Label>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="bg-sky-600 text-white hover:bg-sky-700">
                            <Save className="mr-2 h-4 w-4" />
                            Simpan &amp; Terbitkan Periode
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
