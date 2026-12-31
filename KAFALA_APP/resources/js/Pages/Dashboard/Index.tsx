import { Head, router, usePage } from '@inertiajs/react';
import { Button, Card } from '@mirage/components';

interface SharedUser {
    id: number;
    name: string;
    email: string;
    username: string | null;
    role: { code: string; name: string } | null;
    permissions: string[];
}

interface PageProps {
    auth: {
        user: SharedUser | null;
    };
    [key: string]: unknown;
}

export default function DashboardIndex() {
    const { auth } = usePage<PageProps>().props;

    return (
        <div className="min-h-screen bg-background text-foreground flex items-center justify-center p-4">
            <Head title="لوحة التحكم" />
            <Card className="w-full max-w-lg p-6 space-y-4">
                <div className="space-y-1">
                    <h1 className="text-xl font-bold text-foreground">
                        مرحباً، {auth.user?.name}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        الدور الحالي: {auth.user?.role?.name ?? '—'}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => router.post('/logout')}
                >
                    تسجيل الخروج
                </Button>
            </Card>
        </div>
    );
}
