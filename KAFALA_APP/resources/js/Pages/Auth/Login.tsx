import type { FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Alert, Button, Card, Checkbox, FormField, Input } from '@mirage/components';

export default function Login() {
    const { data, setData, post, processing, errors, reset } = useForm({
        login: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <div className="min-h-screen bg-background text-foreground flex items-center justify-center p-4">
            <Head title="تسجيل الدخول" />
            <Card className="w-full max-w-md p-6 sm:p-8 space-y-6">
                <div className="space-y-1.5 text-center">
                    <h1 className="text-2xl font-bold tracking-tight text-foreground">
                        منظومة كفالة الأيتام
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        سجّل الدخول باستخدام البريد الإلكتروني أو اسم المستخدم
                    </p>
                </div>

                {errors.login && (
                    <Alert variant="destructive" title="تعذّر تسجيل الدخول">
                        {errors.login}
                    </Alert>
                )}

                <form onSubmit={handleSubmit} className="space-y-4">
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
                            placeholder="example@domain.com أو admin"
                        />
                    </FormField>

                    <FormField
                        label="كلمة المرور"
                        htmlFor="password"
                        required
                        error={errors.password}
                    >
                        <Input
                            id="password"
                            name="password"
                            type="password"
                            autoComplete="current-password"
                            value={data.password}
                            error={Boolean(errors.password)}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder="••••••••"
                        />
                    </FormField>

                    <div className="flex items-center justify-between pt-1">
                        <Checkbox
                            checked={data.remember}
                            onChange={(checked) => setData('remember', checked)}
                            label="تذكرني"
                        />
                    </div>

                    <Button
                        type="submit"
                        variant="primary"
                        size="md"
                        className="w-full"
                        disabled={processing}
                    >
                        {processing ? 'جارٍ تسجيل الدخول...' : 'تسجيل الدخول'}
                    </Button>
                </form>
            </Card>
        </div>
    );
}
