import { useState, type FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeOff, Moon, Phone, Sun } from 'lucide-react';
import { Alert, Button, Checkbox, FormField, IconButton, Input } from '@mirage/components';

export default function Login() {
    const [showPassword, setShowPassword] = useState(false);
    const [isDark, setIsDark] = useState(() =>
        typeof document !== 'undefined' && document.documentElement.classList.contains('dark'),
    );

    const { data, setData, post, processing, errors, reset } = useForm({
        login: '',
        password: '',
        remember: false,
    });

    const toggleTheme = () => {
        const next = !isDark;
        setIsDark(next);
        if (typeof document !== 'undefined') {
            document.documentElement.classList.toggle('dark', next);
        }
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <div className="relative min-h-screen bg-transparent text-foreground flex flex-col justify-between overflow-hidden selection:bg-primary selection:text-primary-foreground">
            <Head title="تسجيل الدخول" />

            {/* Seamless 16:9 full-bleed theme-matched scenes (arch on left, clean negative space on right) */}
            <div
                aria-hidden="true"
                className="pointer-events-none select-none fixed inset-0 z-0 overflow-hidden"
            >
                <img
                    src="/images/login-arch-light.jpg"
                    alt=""
                    className={`absolute inset-0 h-full w-full object-cover object-left transition-opacity duration-500 ${isDark ? 'opacity-0' : 'opacity-100'
                        }`}
                />
                <img
                    src="/images/login-arch-dark.jpg"
                    alt=""
                    className={`absolute inset-0 h-full w-full object-cover object-left transition-opacity duration-500 ${isDark ? 'opacity-100' : 'opacity-0'
                        }`}
                />
                {/* Subtle theme-aware overlay for crisp text readability in both modes */}
                <div
                    aria-hidden="true"
                    className={`absolute inset-0 transition-opacity duration-500 ${isDark
                        ? 'bg-gradient-to-l from-background/65 via-background/40 to-background/35'
                        : 'bg-gradient-to-l from-background/60 via-background/35 to-background/30'
                        }`}
                />
                <div
                    aria-hidden="true"
                    className="absolute inset-0 bg-gradient-to-t from-background/55 via-background/10 to-background/30"
                />
            </div>

            {/* Minimal header with subtle architectural hairline */}
            <header className="relative z-10 w-full max-w-7xl mx-auto px-6 sm:px-12 py-5 border-b border-border/35 flex items-center justify-between">
                <div className="flex items-center gap-3.5">
                    <span className="text-sm font-extrabold tracking-[0.18em] text-foreground">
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
                    onClick={toggleTheme}
                >
                    {isDark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                </IconButton>
            </header>

            {/* Balanced RTL login form anchored cleanly in the right space */}
            <main className="relative z-10 w-full max-w-7xl mx-auto px-6 sm:px-12 py-10 flex-1 flex items-center">
                <div className="w-full max-w-[400px] space-y-7">
                    <div className="space-y-2">
                        <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-foreground leading-[1.2]">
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
                                className="h-11 bg-background/70 backdrop-blur-sm border-border/90"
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
                                    className="h-11 pe-10 bg-background/70 backdrop-blur-sm border-border/90"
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

                        <div className="pt-0.5 flex items-center justify-between">
                            <Checkbox
                                checked={data.remember}
                                onChange={(checked) => setData('remember', checked)}
                                label="تذكرني"
                            />
                        </div>

                        <div className="pt-2">
                            <Button
                                type="submit"
                                variant="primary"
                                size="lg"
                                className="w-full h-11 font-bold"
                                disabled={processing}
                            >
                                {processing ? 'جارٍ الدخول...' : 'دخول'}
                            </Button>
                        </div>
                    </form>
                </div>
            </main>

            {/* Restrained architectural KAFALA signature band above footer */}
            <div
                aria-hidden="true"
                dir="ltr"
                className="relative z-10 w-full max-w-7xl mx-auto px-6 sm:px-12 py-3 border-t border-border/30 flex items-center justify-between pointer-events-none select-none overflow-hidden"
            >
                <span className="hidden md:inline-block h-px flex-1 bg-border/30" />
                <span
                    className="font-light tracking-[0.55em] ps-[0.55em] mx-auto md:mx-10 text-[clamp(2rem,5.2vw,4.5rem)] leading-none text-foreground/20 whitespace-nowrap"
                    style={{ fontFamily: "'Cormorant Garamond', Georgia, serif" }}
                >
                    KAFALA
                </span>
                <span className="hidden md:inline-block h-px flex-1 bg-border/30" />
            </div>

            {/* Corporate Footer (Taqniya Cloud signature) */}
            <footer className="relative z-10 w-full border-t border-border/60 bg-background/45 backdrop-blur-sm">
                <div className="w-full max-w-7xl mx-auto px-6 sm:px-12 py-4 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs sm:text-sm">
                    <div className="flex items-center gap-3">
                        <img
                            src="/images/taqniya-logo.png"
                            alt="تقنية السحابة"
                            className="h-8 w-8 object-contain shrink-0"
                        />
                        <span className="text-foreground/85">
                            تم التطوير والتشغيل بواسطة{' '}
                            <strong className="text-accent font-bold">تقنية السحابة</strong>
                        </span>
                        <span className="text-border hidden sm:inline">•</span>
                        <a
                            href="https://taqnniya.cloud/"
                            target="_blank"
                            rel="noreferrer"
                            dir="ltr"
                            className="hidden sm:inline font-numeral text-muted-foreground hover:text-accent transition-colors"
                        >
                            taqnniya.cloud
                        </a>
                    </div>

                    <div className="flex items-center gap-2 text-foreground/85">
                        <span className="text-muted-foreground text-xs font-medium">الدعم الفني:</span>
                        <a
                            href="tel:0921233218"
                            dir="ltr"
                            className="font-numeral font-bold text-foreground hover:text-accent inline-flex items-center gap-1.5 transition-colors tracking-wide"
                            title="الاتصال بالدعم الفني"
                        >
                            <Phone className="h-3.5 w-3.5 text-accent" />
                            <span>0921233218</span>
                        </a>
                    </div>
                </div>
            </footer>
        </div>
    );
}
