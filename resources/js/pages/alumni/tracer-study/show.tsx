import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, ClipboardList, Save, Send } from 'lucide-react';
import { useState } from 'react';

interface QuestionItem {
    id: number;
    question_text: string;
    question_type: 'single_choice' | 'multiple_choice' | 'short_text' | 'long_text' | 'date' | 'rating_scale';
    is_required: boolean;
    options: Array<{ id: number; label: string; value: string }>;
}

interface TracerStudyShowProps {
    period: {
        id: number;
        title: string;
        description: string | null;
        questions: QuestionItem[];
    };
    response: {
        id: number;
        status: 'draft' | 'submitted';
        allow_revision: boolean;
        submitted_at: string | null;
    } | null;
    initialAnswers: Record<number, string | string[]>;
    isLocked: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tracer Study', href: '/alumni/tracer-study' },
    { title: 'Pengisian Kuesioner', href: '#' },
];

export default function AlumniTracerStudyShow({
    period,
    response,
    initialAnswers,
    isLocked,
}: TracerStudyShowProps) {
    const [answers, setAnswers] = useState<Record<number, string | string[]>>(initialAnswers ?? {});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);

    const setAnswerValue = (questionId: number, value: string | string[]) => {
        setAnswers((prev) => ({ ...prev, [questionId]: value }));
    };

    const toggleMultiOption = (questionId: number, optionValue: string) => {
        const current = Array.isArray(answers[questionId]) ? (answers[questionId] as string[]) : [];
        const exists = current.includes(optionValue);
        const next = exists ? current.filter((v) => v !== optionValue) : [...current, optionValue];
        setAnswerValue(questionId, next);
    };

    const submitPayload = (action: 'draft' | 'submit') => {
        setSubmitting(true);
        setErrors({});
        router.post(
            route('alumni.tracer-study.submit', period.id),
            {
                action,
                answers,
            },
            {
                preserveScroll: true,
                onError: (err) => setErrors(err),
                onFinish: () => {
                    setSubmitting(false);
                    setConfirmOpen(false);
                },
            }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={period.title} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <ClipboardList className="h-6 w-6 text-sky-600" />
                            <span>{period.title}</span>
                        </h1>
                        {period.description && (
                            <p className="text-sm text-muted-foreground">{period.description}</p>
                        )}
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('alumni.tracer-study')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                {isLocked && (
                    <Card className="rounded-xl border-emerald-200 bg-emerald-50/60 shadow-xs dark:border-emerald-900 dark:bg-emerald-950/20">
                        <CardContent className="flex items-center gap-3 p-4 text-sm text-emerald-800 dark:text-emerald-300">
                            <CheckCircle2 className="h-5 w-5 shrink-0" />
                            <div>
                                Kuesioner ini telah Anda kirim final pada{' '}
                                <strong>{response?.submitted_at ?? '-'}</strong>. Pengisian ulang hanya tersedia apabila
                                admin membuka izin revisi.
                            </div>
                        </CardContent>
                    </Card>
                )}

                <InputError message={errors.action} />

                <div className="space-y-4">
                    {period.questions.map((question, idx) => {
                        const val = answers[question.id];
                        const errorMsg = errors[`answers.${question.id}`];

                        return (
                            <Card key={question.id} className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                                <CardHeader className="pb-3">
                                    <CardTitle className="flex items-start justify-between gap-2 text-base font-medium">
                                        <span>
                                            {idx + 1}. {question.question_text}
                                        </span>
                                        {question.is_required && (
                                            <Badge variant="outline" className="shrink-0 border-rose-200 text-rose-700">
                                                Wajib
                                            </Badge>
                                        )}
                                    </CardTitle>
                                    {question.question_type === 'rating_scale' && (
                                        <CardDescription>Skala 1 (Sangat Kurang) sampai 5 (Sangat Baik)</CardDescription>
                                    )}
                                </CardHeader>
                                <CardContent className="space-y-2">
                                    {question.question_type === 'single_choice' && (
                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                            {question.options.map((opt) => {
                                                const active = String(val ?? '') === opt.value;
                                                return (
                                                    <Button
                                                        key={opt.id}
                                                        type="button"
                                                        variant="outline"
                                                        disabled={isLocked}
                                                        className={
                                                            active
                                                                ? 'justify-start border-sky-600 bg-sky-600 text-white hover:bg-sky-700'
                                                                : 'justify-start border-slate-200'
                                                        }
                                                        onClick={() => setAnswerValue(question.id, opt.value)}
                                                    >
                                                        {opt.label}
                                                    </Button>
                                                );
                                            })}
                                        </div>
                                    )}

                                    {question.question_type === 'multiple_choice' && (
                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                            {question.options.map((opt) => {
                                                const checked =
                                                    Array.isArray(val) && val.includes(opt.value);
                                                return (
                                                    <Label
                                                        key={opt.id}
                                                        className="flex cursor-pointer items-center gap-2 rounded-lg border border-sky-100 p-2.5 text-sm font-normal"
                                                    >
                                                        <Checkbox
                                                            checked={checked}
                                                            disabled={isLocked}
                                                            onCheckedChange={() =>
                                                                toggleMultiOption(question.id, opt.value)
                                                            }
                                                        />
                                                        <span>{opt.label}</span>
                                                    </Label>
                                                );
                                            })}
                                        </div>
                                    )}

                                    {question.question_type === 'short_text' && (
                                        <Input
                                            value={typeof val === 'string' ? val : ''}
                                            disabled={isLocked}
                                            onChange={(e) => setAnswerValue(question.id, e.target.value)}
                                            placeholder="Tulis jawaban singkat..."
                                        />
                                    )}

                                    {question.question_type === 'long_text' && (
                                        <textarea
                                            className="min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50"
                                            value={typeof val === 'string' ? val : ''}
                                            disabled={isLocked}
                                            onChange={(e) => setAnswerValue(question.id, e.target.value)}
                                            placeholder="Tulis uraian jawaban..."
                                        />
                                    )}

                                    {question.question_type === 'date' && (
                                        <Input
                                            type="date"
                                            value={typeof val === 'string' ? val : ''}
                                            disabled={isLocked}
                                            onChange={(e) => setAnswerValue(question.id, e.target.value)}
                                            className="max-w-xs"
                                        />
                                    )}

                                    {question.question_type === 'rating_scale' && (
                                        <div className="flex flex-wrap gap-2">
                                            {[1, 2, 3, 4, 5].map((num) => {
                                                const active = String(val ?? '') === String(num);
                                                return (
                                                    <Button
                                                        key={num}
                                                        type="button"
                                                        variant="outline"
                                                        disabled={isLocked}
                                                        className={
                                                            active
                                                                ? 'border-sky-600 bg-sky-600 text-white hover:bg-sky-700'
                                                                : ''
                                                        }
                                                        onClick={() => setAnswerValue(question.id, String(num))}
                                                    >
                                                        {num}
                                                    </Button>
                                                );
                                            })}
                                        </div>
                                    )}

                                    <InputError message={errorMsg} />
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                {!isLocked && (
                    <div className="flex flex-wrap justify-end gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={submitting}
                            onClick={() => submitPayload('draft')}
                        >
                            <Save className="mr-2 h-4 w-4 text-sky-600" />
                            Simpan Draf
                        </Button>
                        <Button
                            type="button"
                            className="bg-sky-600 text-white hover:bg-sky-700"
                            disabled={submitting}
                            onClick={() => setConfirmOpen(true)}
                        >
                            <Send className="mr-2 h-4 w-4" />
                            Kirim Jawaban Final
                        </Button>
                    </div>
                )}

                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title="Kirim Jawaban Tracer Study Final"
                    description="Setelah dikirim final, jawaban tidak dapat diubah lagi kecuali admin membuka izin revisi. Lanjutkan pengiriman?"
                    confirmLabel="Ya, Kirim Final"
                    processing={submitting}
                    onConfirm={() => submitPayload('submit')}
                />
            </div>
        </AppLayout>
    );
}
