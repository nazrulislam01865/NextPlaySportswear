// Keep Tailwind brand utilities on the same canonical CSS variables used by
// handcrafted storefront CSS. Relative rgb() preserves Tailwind opacity
// modifiers such as bg-brand-red/10 without duplicating the palette here.
const themeColor = (token) => `rgb(from var(${token}) r g b / <alpha-value>)`;

export default {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './resources/**/*.vue',
        './app/View/Components/**/*.php',
    ],

    theme: {
        // Utility classes are flat at every size, including hover states.
        // Tailwind still composes its ring variables for keyboard focus.
        boxShadow: Object.fromEntries(
            ['sm', 'DEFAULT', 'md', 'lg', 'xl', '2xl', 'inner', 'soft', 'card', 'hero', 'none']
                .map((name) => [name, 'none']),
        ),
        extend: {
            // Named utilities consume the same size roles as authored CSS.
            // Preserve Tailwind's original line-height for each rung.
            fontSize: {
                xs: ['var(--nps-eyebrow)', '1rem'],
                sm: ['var(--nps-small)', '1.25rem'],
                base: ['var(--nps-body)', '1.5rem'],
                lg: ['var(--nps-lead)', '1.75rem'],
                xl: ['var(--nps-h4)', '1.75rem'],
                '2xl': ['var(--nps-h3)', '2rem'],
                '3xl': ['var(--np-customer-ui-title-mobile-size)', '2.25rem'],
                '4xl': ['calc(var(--np-type-unit) * 2.25)', '2.5rem'],
                '5xl': ['var(--np-title-1-size)', '1'],
                '6xl': ['calc(var(--np-type-unit) * 3.75)', '1'],
                '7xl': ['calc(var(--np-type-unit) * 4.5)', '1'],
                '8xl': ['calc(var(--np-type-unit) * 6)', '1'],
                '9xl': ['calc(var(--np-type-unit) * 8)', '1'],
            },
            fontFamily: {
                sans: ['var(--np-font-body)'],
                display: ['var(--np-font-heading)'],
            },

            colors: {
                brand: {
                    navy: themeColor('--np-color-primary'),
                    dark: themeColor('--np-color-primary'),
                    blue: themeColor('--np-color-primary'),
                    red: themeColor('--np-color-secondary'),
                    redDark: themeColor('--np-color-secondary-hover'),
                    ink: themeColor('--np-color-heading'),
                    body: themeColor('--np-color-body'),
                    muted: themeColor('--np-color-muted'),
                    page: themeColor('--np-color-page'),
                    soft: themeColor('--np-color-soft'),
                    border: themeColor('--np-color-border'),
                    success: themeColor('--np-color-success'),
                    warning: themeColor('--np-color-warning'),
                    error: themeColor('--np-color-error'),
                },
            },

        },
    },

    plugins: [],
};
