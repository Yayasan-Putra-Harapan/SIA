import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2 } from 'lucide-react';

export function FlashBanner() {
    const { flash } = usePage<SharedData>().props;
    const success = flash?.success;
    const error = flash?.error;

    if (!success && !error) {
        return null;
    }

    return (
        <div className="space-y-2">
            {success && (
                <div className="flex items-center gap-2.5 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm font-medium text-sky-900 shadow-xs dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-100">
                    <CheckCircle2 className="h-4 w-4 shrink-0 text-sky-600 dark:text-sky-400" />
                    <span>{success}</span>
                </div>
            )}
            {error && (
                <div className="flex items-center gap-2.5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-900 shadow-xs dark:border-red-900 dark:bg-red-950/60 dark:text-red-100">
                    <AlertCircle className="h-4 w-4 shrink-0 text-red-600 dark:text-red-400" />
                    <span>{error}</span>
                </div>
            )}
        </div>
    );
}
