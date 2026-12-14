import { type ImgHTMLAttributes } from 'react';

export default function AppLogoIcon({ className, alt = 'Logo Yayasan Pendidikan Putra Harapan', ...props }: ImgHTMLAttributes<HTMLImageElement>) {
    return (
        <img
            src="/images/logo.png"
            alt={alt}
            className={className ?? 'h-9 w-9 object-contain'}
            {...props}
        />
    );
}
