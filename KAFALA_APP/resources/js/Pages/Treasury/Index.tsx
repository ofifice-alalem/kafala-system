import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    PageHeader,
    StatCard,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface BucketSummary {
    bucket: 'sponsor_unallocated' | 'orphan_restricted' | 'association_general';
    in: string;
    out: string;
    balance: string;
    cash_in: string;
    cash_out: string;
}

interface UnbalancedGroup {
    transfer_group_id: string;
    in: string;
    out: string;
    count: number;
}

interface TreasuryIndexProps {
    buckets: BucketSummary[];
    totalCash: {
        in: string;
        out: string;
        balance: string;
    };
    associationGeneralBalance: string;
    unbalancedTransferGroups: UnbalancedGroup[];
}

const BUCKET_LABELS: Record<BucketSummary['bucket'], { title: string; description: string }> = {
    sponsor_unallocated: {
        title: 'رصيد الكفلاء غير المخصص',
        description: 'إيداعات كفلاء لم تُخصَّص بعد؛ لا تُستخدم لمصروفات الجمعية.',
    },
    orphan_restricted: {
        title: 'رصيد الأيتام المقيّد',
        description: 'مستحقات مخصَّصة للأيتام ولم تُسلَّم بعد؛ لا تُستخدم لمصروفات الجمعية.',
    },
    association_general: {
        title: 'صندوق الجمعية العام',
        description: 'المصدر الوحيد المسموح بالصرف منه لمصروفات الجمعية التشغيلية.',
    },
};

export default function TreasuryIndexPage({
    buckets,
    totalCash,
    unbalancedTransferGroups,
}: TreasuryIndexProps) {
    return (
        <AppShell title="الخزينة" activeNavId="treasury">
            <Head title="الخزينة" />
            <div className="space-y-6">
                <PageHeader
                    title="نظرة عامة على الخزينة"
                    subtitle="فصل تام بين الصناديق الثلاثة مع استبعاد التحويلات الداخلية من النقد الفعلي."
                    action={
                        <Link href="/treasury/transactions">
                            <Button variant="secondary">
                                سجل الحركات
                                <ArrowLeft className="h-4 w-4 mr-1" />
                            </Button>
                        </Link>
                    }
                />

                {unbalancedTransferGroups.length > 0 && (
                    <Alert
                        variant="destructive"
                        title="تحذير: تحويل داخلي غير متوازن"
                    >
                        تم رصد {unbalancedTransferGroups.length} مجموعة تحويل داخلي غير متوازنة؛ يرجى مراجعتها فوراً.
                    </Alert>
                )}

                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label="إجمالي النقد الفعلي الداخل" value={totalCash.in} />
                    <StatCard label="إجمالي النقد الفعلي الخارج" value={totalCash.out} />
                    <StatCard label="صافي النقد الفعلي بالخزينة" value={totalCash.balance} />
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    {buckets.map((bucket) => {
                        const meta = BUCKET_LABELS[bucket.bucket];
                        return (
                            <Card key={bucket.bucket} className="space-y-3">
                                <div>
                                    <h3 className="text-base font-semibold">{meta.title}</h3>
                                    <p className="text-xs text-muted-foreground mt-1">{meta.description}</p>
                                </div>
                                <div className="text-2xl font-mono font-bold">{bucket.balance}</div>
                                <div className="grid grid-cols-2 gap-2 text-xs border-t border-border pt-2">
                                    <div>
                                        <span className="text-muted-foreground">إجمالي الداخل:</span>
                                        <div className="font-mono">{bucket.in}</div>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground">إجمالي الخارج:</span>
                                        <div className="font-mono">{bucket.out}</div>
                                    </div>
                                </div>
                            </Card>
                        );
                    })}
                </div>
            </div>
        </AppShell>
    );
}
