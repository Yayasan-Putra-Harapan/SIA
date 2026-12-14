import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Layers } from 'lucide-react';

interface ModulePlaceholderProps {
    title: string;
    description: string;
    scopeLabel: string;
    stageNote: string;
    backRoute: string;
}

export default function ModulePlaceholder({
    title,
    description,
    scopeLabel,
    stageNote,
    backRoute,
}: ModulePlaceholderProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: route(backRoute) },
        { title, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <Card className="mx-auto w-full max-w-2xl rounded-2xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300">
                                <Layers className="h-5 w-5" />
                            </div>
                            <Badge variant="outline" className="border-sky-200 text-sky-800 dark:border-sky-800 dark:text-sky-200">
                                {scopeLabel}
                            </Badge>
                        </div>
                        <CardTitle className="text-xl">{title}</CardTitle>
                        <CardDescription className="text-sm leading-relaxed">{description}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-5">
                        <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/50 p-4 text-sm leading-relaxed text-muted-foreground dark:border-sky-900 dark:bg-slate-900/50">
                            {stageNote}
                        </div>

                        <Button asChild variant="outline" className="border-sky-200 hover:bg-sky-50 dark:border-sky-800">
                            <Link href={route(backRoute)}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali ke Dashboard
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
