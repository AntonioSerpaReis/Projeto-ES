import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Tokens tirados do frame "Componentes" (1:15) do mockup Figma.
 * Os nomes das cores são os das variáveis do Figma: bg, surface, surface-2,
 * border, text, text-muted, primary, on-primary.
 *
 * @type {import('tailwindcss').Config}
 */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.{js,jsx}',
    ],

    theme: {
        extend: {
            colors: {
                bg: '#000000',
                surface: '#0f0f0f',
                'surface-2': '#1a1a1a',
                border: '#2e2e2e',
                text: '#ffffff',
                'text-muted': '#a3a3a3',
                primary: '#ffffff',
                'on-primary': '#000000',
                'chart-4': '#4a4a4a',
            },
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            fontSize: {
                // tamanhos usados no mockup (px)
                '2xs': ['10px', { lineHeight: 'normal' }],
                xs: ['11px', { lineHeight: 'normal' }],
                'xs+': ['12px', { lineHeight: 'normal' }],
                sm: ['13px', { lineHeight: 'normal' }],
                'sm+': ['14px', { lineHeight: 'normal' }],
                base: ['15px', { lineHeight: 'normal' }],
                md: ['16px', { lineHeight: 'normal' }],
                'md+': ['17px', { lineHeight: 'normal' }],
                lg: ['18px', { lineHeight: 'normal' }],
                xl: ['22px', { lineHeight: 'normal' }],
            },
            letterSpacing: {
                logo: '2.24px',
                label: '1.04px',
                tag: '1.32px',
            },
            borderRadius: {
                DEFAULT: '8px',
                card: '12px',
                menu: '14px',
                frame: '16px',
            },
            boxShadow: {
                menu: '0px 16px 40px 0px rgba(0, 0, 0, 0.7)',
            },
            maxWidth: {
                site: '1440px',
            },
        },
    },

    plugins: [forms],
};
