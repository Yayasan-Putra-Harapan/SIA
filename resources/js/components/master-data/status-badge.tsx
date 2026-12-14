import { Badge } from '@/components/ui/badge';

export function StatusBadge({ active }: { active: boolean }) {
    return (
        <Badge
            variant={active ? 'default' : 'outline'}
            className={
                active
                    ? 'bg-sky-600 text-white hover:bg-sky-700'
                    : 'border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-400'
            }
        >
            {active ? 'Aktif' : 'Nonaktif'}
        </Badge>
    );
}
