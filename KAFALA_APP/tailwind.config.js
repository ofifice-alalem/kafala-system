/** @type {import('tailwindcss').Config} */
export default {
    darkMode: ['class'],
    content: [
        './resources/views/**/*.blade.php',
        './resources/js/**/*.{ts,tsx}',
        '../DESIGN_SYSTEM/PACKAGES/REACT/components/**/*.{ts,tsx}',
        '../DESIGN_SYSTEM/PACKAGES/REACT/src/**/*.{ts,tsx}',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Tajawal', 'system-ui', '-apple-system', 'sans-serif'],
                numeral: ['Chakra Petch', 'Tajawal', 'sans-serif'],
            },
            borderRadius: {
                lg: 'var(--radius)',
                md: 'var(--radius)',
                sm: 'var(--radius)',
                card: 'var(--radius-card)',
                control: 'var(--radius-control)',
                badge: 'var(--radius-badge)',
                window: 'var(--radius-window)',
            },
            colors: {
                background: 'hsl(var(--background))',
                shell: 'hsl(var(--shell))',
                foreground: 'hsl(var(--foreground))',
                card: {
                    DEFAULT: 'hsl(var(--card))',
                    foreground: 'hsl(var(--card-foreground))',
                },
                popover: {
                    DEFAULT: 'hsl(var(--popover))',
                    foreground: 'hsl(var(--popover-foreground))',
                },
                primary: {
                    DEFAULT: 'hsl(var(--primary))',
                    hover: 'hsl(var(--primary-hover))',
                    foreground: 'hsl(var(--primary-foreground))',
                    subtle: 'hsl(var(--primary-subtle))',
                    'subtle-foreground': 'hsl(var(--primary-subtle-foreground))',
                    border: 'hsl(var(--primary-border))',
                },
                secondary: {
                    DEFAULT: 'hsl(var(--secondary))',
                    foreground: 'hsl(var(--secondary-foreground))',
                },
                muted: {
                    DEFAULT: 'hsl(var(--muted))',
                    foreground: 'hsl(var(--muted-foreground))',
                },
                accent: {
                    DEFAULT: 'hsl(var(--accent))',
                    foreground: 'hsl(var(--accent-foreground))',
                },
                destructive: {
                    DEFAULT: 'hsl(var(--destructive))',
                    foreground: 'hsl(var(--destructive-foreground))',
                    subtle: 'hsl(var(--destructive-subtle))',
                    'subtle-foreground': 'hsl(var(--destructive-subtle-foreground))',
                    border: 'hsl(var(--destructive-border))',
                },
                success: {
                    DEFAULT: 'hsl(var(--success))',
                    foreground: 'hsl(var(--success-foreground))',
                    subtle: 'hsl(var(--success-subtle))',
                    'subtle-foreground': 'hsl(var(--success-subtle-foreground))',
                    border: 'hsl(var(--success-border))',
                },
                warning: {
                    DEFAULT: 'hsl(var(--warning))',
                    foreground: 'hsl(var(--warning-foreground))',
                    subtle: 'hsl(var(--warning-subtle))',
                    'subtle-foreground': 'hsl(var(--warning-subtle-foreground))',
                    border: 'hsl(var(--warning-border))',
                },
                info: {
                    DEFAULT: 'hsl(var(--info))',
                    foreground: 'hsl(var(--info-foreground))',
                    subtle: 'hsl(var(--info-subtle))',
                    'subtle-foreground': 'hsl(var(--info-subtle-foreground))',
                    border: 'hsl(var(--info-border))',
                },
                status: {
                    active: 'hsl(var(--status-active) / <alpha-value>)',
                    warning: 'hsl(var(--status-warning) / <alpha-value>)',
                    info: 'hsl(var(--status-info) / <alpha-value>)',
                    error: 'hsl(var(--status-error) / <alpha-value>)',
                    update: 'hsl(var(--status-update) / <alpha-value>)',
                },
                border: 'hsl(var(--border))',
                input: 'hsl(var(--input))',
                ring: 'hsl(var(--ring))',
                overlay: 'hsl(var(--overlay))',
                sidebar: {
                    DEFAULT: 'hsl(var(--sidebar-background))',
                    foreground: 'hsl(var(--sidebar-foreground))',
                    accent: 'hsl(var(--sidebar-accent))',
                    border: 'hsl(var(--sidebar-border))',
                },
                chart: {
                    1: 'hsl(var(--chart-1))',
                    2: 'hsl(var(--chart-2))',
                    3: 'hsl(var(--chart-3))',
                    4: 'hsl(var(--chart-4))',
                },
            },
        },
    },
    plugins: [],
};
