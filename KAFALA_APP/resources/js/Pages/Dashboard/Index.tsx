import { Head, usePage } from '@inertiajs/react';
import { Card, PageHeader } from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';

export default function DashboardIndex() {
    const { auth } = usePage<SharedPageProps>().props;

    return (
        <AppShell title="لوحة التحكم" activeNavId="dashboard">
            <Head title="لوحة التحكم" />
            <PageHeader
                title="لوحة التحكم"
                subtitle={`مرحباً، ${auth.user?.name ?? ''}`}
                breadcrumb="الرئيسية / لوحة التحكم"
            />
            <Card className="theme-card p-6 space-y-2">
                <p className="text-sm font-bold text-foreground">
                    الدور الحالي: {auth.user?.role?.name ?? '—'}
                </p>
                <p className="text-sm text-muted-foreground">
                    البنية الأساسية للنظام جاهزة. ستُضاف مؤشرات الأداء ووحدات العمل في المراحل القادمة.
                </p>
            </Card>
        </AppShell>
    );
}
