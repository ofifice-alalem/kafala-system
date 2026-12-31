import { useEffect, useState, type FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeOff, Moon, Sun } from 'lucide-react';
import { Alert, Button, Checkbox, FormField, IconButton, Input } from '@mirage/components';

export default function Login() {
    const [showPassword, setShowPassword] = useState(false);
    const [isDark, setIsDark] = useState(true);

    const { data, setData, post, processing, errors, reset } = useForm({
        login: '',
        password: '',
        remember: false,
    });

    useEffect(() => {
        document.documentElement.classList.toggle('dark', isDark);
    }, [isDark]);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <div className="min-h-screen bg-background text-foreground flex flex-col justify-between overflow-hidden relative selection:bg-primary selection:text-primary-foreground">
            <Head title="تسجيل الدخول" />

            {/* Full-bleed editorial background sculpture on desktop */}
            <div className="pointer-events-none select-none absolute inset-0 overflow-hidden">
                <img
                    src="/images/login-hero.jpg"
                    alt=""
                    aria-hidden="true"
                    className={`h-full w-full object-cover object-left transition-opacity duration-500 ${
                        isDark ? 'opacity-90' : 'opacity-15'
                    }`}
                />
                <div
                    aria-hidden="true"
                    className={`absolute inset-0 ${
                        isDark
                            ? 'bg-gradient-to-l from-background via-background/80 to-transparent'
                            : 'bg-gradient-to-l from-background via-background/90 to-background/60'
                    }`}
                />
                <div
                    aria-hidden="true"
                    className="absolute inset-0 bg-gradient-to-t from-background/90 via-transparent to-background/40"
                />
            </div>

            {/* Minimal editorial watermark echoing MIRAGE typography */}
            <div
                aria-hidden="true"
                dir="ltr"
                className="pointer-events-none select-none hidden lg:flex items-center justify-center fixed inset-x-0 top-1/2 -translate-y-1/2 z-0 overflow-hidden"
            >
                <span className="font-numeral font-light tracking-[0.28em] text-[15vw] leading-none text-foreground/[0.06] whitespace-nowrap">
                    KAFALA
                </span>
            </div>

            {/* Top bar */}
            <header className="relative z-10 w-full max-w-7xl mx-auto px-6 sm:px-10 py-6 flex items-center justify-between">
                <div className="flex items-center gap-4">
                    <span className="text-sm font-bold tracking-[0.18em] text-foreground">
                        كفالة
                    </span>
                    <span className="hidden sm:inline-block h-3.5 w-px bg-border" />
                    <span className="hidden sm:inline-block text-xs text-muted-foreground">
                        منظومة كفالة الأيتام
                    </span>
                </div>

                <IconButton
                    type="button"
                    label={isDark ? 'الوضع الفاتح' : 'الوضع الداكن'}
                    onClick={() => setIsDark((prev) => !prev)}
                >
                    {isDark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                </IconButton>
            </header>

            {/* Main content */}
            <main className="relative z-10 w-full max-w-7xl mx-auto px-6 sm:px-10 py-10 flex-1 flex items-center">
                <div className="w-full max-w-[380px] space-y-8">
                    <div className="space-y-2.5">
                        <h1 className="text-4xl sm:text-5xl font-extrabold tracking-tight text-foreground leading-[1.12]">
                            تسجيل الدخول
                        </h1>
                        <p className="text-sm text-muted-foreground leading-relaxed">
                            أدخل بيانات حسابك للمتابعة إلى لوحة النظام.
                        </p>
                    </div>

                    {errors.login && (
                        <Alert variant="destructive" title="تعذّر تسجيل الدخول">
                            {errors.login}
                        </Alert>
                    )}

                    <form onSubmit={handleSubmit} className="space-y-5">
                        <FormField
                            label="البريد الإلكتروني أو اسم المستخدم"
                            htmlFor="login"
                            required
                        >
                            <Input
                                id="login"
                                name="login"
                                type="text"
                                autoComplete="username"
                                value={data.login}
                                error={Boolean(errors.login)}
                                onChange={(e) => setData('login', e.target.value)}
                                placeholder="admin"
                                className="h-11 bg-card/70 backdrop-blur-sm"
                            />
                        </FormField>

                        <FormField
                            label="كلمة المرور"
                            htmlFor="password"
                            required
                            error={errors.password}
                        >
                            <div className="relative">
                                <Input
                                    id="password"
                                    name="password"
                                    type={showPassword ? 'text' : 'password'}
                                    autoComplete="current-password"
                                    value={data.password}
                                    error={Boolean(errors.password)}
                                    onChange={(e) => setData('password', e.target.value)}
                                    placeholder="••••••••"
                                    className="h-11 pe-11 bg-card/70 backdrop-blur-sm"
                                />
                                <button
                                    type="button"
                                    aria-label={showPassword ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'}
                                    onClick={() => setShowPassword((prev) => !prev)}
                                    className="absolute end-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground transition-colors"
                                >
                                    {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                                </button>
                            </div>
                        </FormField>

                        <div className="pt-0.5">
                            <Checkbox
                                checked={data.remember}
                                onChange={(checked) => setData('remember', checked)}
                                label="تذكرني"
                            />
                        </div>

                        <Button
                            type="submit"
                            variant="primary"
                            size="lg"
                            className="w-full h-11 font-bold"
                            disabled={processing}
                        >
                            {processing ? 'جارٍ الدخول...' : 'دخول'}
                        </Button>
                    </form>
                </div>
            </main>

            {/* Minimal hairline footer */}
            <footer className="relative z-10 w-full max-w-7xl mx-auto px-6 sm:px-10 py-6 border-t border-border/50 flex items-center justify-between text-xs text-muted-foreground">
                <span>منظومة كفالة الأيتام</span>
                <span className="font-numeral tracking-widest uppercase" dir="ltr">
                    KAFALA · MIRAGE
                </span>
            </footer>
        </div>
    );
}
