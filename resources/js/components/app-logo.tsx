import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-9 items-center justify-center rounded-lg bg-white p-0.5 shadow-xs ring-1 ring-sky-200 dark:bg-slate-900 dark:ring-sky-800">
                <AppLogoIcon className="size-8 object-contain" />
            </div>
            <div className="ml-1.5 grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold text-slate-900 dark:text-slate-100">
                    SIA &amp; Alumni
                </span>
                <span className="truncate text-[11px] font-medium text-sky-700 dark:text-sky-300">
                    Putra Harapan
                </span>
            </div>
        </>
    );
}
