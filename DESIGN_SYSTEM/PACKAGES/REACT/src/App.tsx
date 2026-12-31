import { useEffect, useMemo, useState } from 'react';
import {
  LayoutDashboard,
  Palette,
  MousePointerClick,
  FileInput,
  Table2,
  Layers,
  Sun,
  Moon,
  Plus,
  Filter,
  Trash2,
  Download,
  Bell,
  Search,
  Sparkles,
  History,
  User,
  Settings,
  LogOut,
  MoreVertical,
} from 'lucide-react';
import { ACCENT_PRESETS, applyAccentPreset, type AccentPreset } from './lib/utils';
import {
  Alert,
  AnnualPaymentTimeline,
  AppLayout,
  Avatar,
  Badge,
  Button,
  Card,
  Checkbox,
  ConfirmationDialog,
  ConnectedKpiBar,
  ContentCard,
  DataTable,
  DatePicker,
  Dialog,
  Drawer,
  DropdownMenu,
  EmptyState,
  Footer,
  FormField,
  Header,
  IconButton,
  InfoCard,
  Input,
  LoadingState,
  MediaCard,
  OpenKpiStrip,
  PageHeader,
  Pagination,
  RangeInput,
  Select,
  ServiceStatusCard,
  Sidebar,
  SponsorLineTimeline,
  SponsorStemTimeline,
  StatCard,
  StatusBadge,
  SummaryCard,
  Switch,
  Tabs,
  Textarea,
  ToastContainer,
  Tooltip,
  type Column,
  type MonthlyTimelineItem,
  type NavItem,
  type OrphanTimelineRow,
  type StatusTone,
  type ToastItem,
} from '../components';

interface SampleRecord {
  id: string;
  name: string;
  category: string;
  amount: number;
  date: string;
  status: StatusTone;
  statusLabel: string;
}

const SAMPLE_RECORDS: SampleRecord[] = [
  { id: 'INV-1041', name: 'مؤسسة المدار السحابي', category: 'اشتراك سنوي', amount: 12400, date: '2026-12-28', status: 'active', statusLabel: 'نشط' },
  { id: 'INV-1042', name: 'شركة النخبة للتجارة', category: 'باقة أعمال', amount: 4850, date: '2026-12-25', status: 'warning', statusLabel: 'قيد المراجعة' },
  { id: 'INV-1043', name: 'متجر أفق للعطور', category: 'نقطة بيع', amount: 7200, date: '2026-12-21', status: 'info', statusLabel: 'جديد' },
  { id: 'INV-1044', name: 'مجموعة الواحة التقنية', category: 'اشتراك شهري', amount: 1950, date: '2026-12-18', status: 'error', statusLabel: 'متأخر' },
  { id: 'INV-1045', name: 'شركة رؤية الرقمية', category: 'باقة أعمال', amount: 8900, date: '2026-12-14', status: 'active', statusLabel: 'نشط' },
  { id: 'INV-1046', name: 'مؤسسة الشرق اللوجستية', category: 'اشتراك سنوي', amount: 15600, date: '2026-12-10', status: 'active', statusLabel: 'نشط' },
  { id: 'INV-1047', name: 'استوديو قمة الإبداع', category: 'باقة أساسية', amount: 1200, date: '2026-12-06', status: 'warning', statusLabel: 'بانتظار الدفع' },
];

const NAV_ITEMS: NavItem[] = [
  { id: 'overview', label: 'لوحة التحكم', icon: <LayoutDashboard className="h-4 w-4" /> },
  { id: 'tokens', label: 'الألوان والخطوط', icon: <Palette className="h-4 w-4" /> },
  { id: 'controls', label: 'الأزرار والتحكم', icon: <MousePointerClick className="h-4 w-4" /> },
  { id: 'forms', label: 'النماذج والمدخلات', icon: <FileInput className="h-4 w-4" /> },
  { id: 'tables', label: 'الجداول والبيانات', icon: <Table2 className="h-4 w-4" /> },
  { id: 'timeline', label: 'السجل الزمني', icon: <History className="h-4 w-4" /> },
  { id: 'overlays', label: 'التنبيهات والنوافذ', icon: <Layers className="h-4 w-4" /> },
];

const ANNUAL_TIMELINE_SAMPLE_1: MonthlyTimelineItem[] = [
  { month: 1, amount: '100', status: 'paid' },
  { month: 2, amount: '100', status: 'paid' },
  { month: 3, amount: '0', status: 'missed' },
  { month: 4, amount: '100', status: 'paid' },
  { month: 5, amount: '50', remaining: '50', status: 'partial' },
  { month: 6, amount: '100', status: 'paid' },
  { month: 7, amount: '100', status: 'paid' },
  { month: 8, amount: '0', status: 'missed' },
  { month: 9, amount: '100', status: 'paid' },
  { month: 10, amount: '100', status: 'paid' },
  { month: 11, amount: '100', status: 'paid' },
  { month: 12, amount: '—', status: 'upcoming' },
];

const ANNUAL_TIMELINE_SAMPLE_2: MonthlyTimelineItem[] = [
  { month: 1, amount: '150', status: 'paid' },
  { month: 2, amount: '150', status: 'paid' },
  { month: 3, amount: '150', status: 'paid' },
  { month: 4, amount: '150', status: 'paid' },
  { month: 5, amount: '150', status: 'paid' },
  { month: 6, amount: '150', status: 'paid' },
  { month: 7, amount: '150', status: 'paid' },
  { month: 8, amount: '150', status: 'paid' },
  { month: 9, amount: '150', status: 'paid' },
  { month: 10, amount: '150', status: 'paid' },
  { month: 11, amount: '150', status: 'paid' },
  { month: 12, amount: '150', status: 'paid' },
];

const SPONSOR_ORPHANS_SAMPLE: OrphanTimelineRow[] = [
  {
    id: 'o1',
    orphanName: 'عمر خالد السالم',
    age: '9 سنوات',
    months: ANNUAL_TIMELINE_SAMPLE_1,
  },
  {
    id: 'o2',
    orphanName: 'لين خالد السالم',
    age: '6 سنوات',
    months: ANNUAL_TIMELINE_SAMPLE_2,
  },
  {
    id: 'o3',
    orphanName: 'يوسف أحمد علي',
    age: '11 سنة',
    months: [
      { month: 1, amount: '100', status: 'paid' },
      { month: 2, amount: '100', status: 'paid' },
      { month: 3, amount: '100', status: 'paid' },
      { month: 4, amount: '50', remaining: '50', status: 'partial' },
      { month: 5, amount: '0', status: 'missed' },
      { month: 6, amount: '100', status: 'paid' },
      { month: 7, amount: '100', status: 'paid' },
      { month: 8, amount: '100', status: 'paid' },
      { month: 9, amount: '0', status: 'missed' },
      { month: 10, amount: '100', status: 'paid' },
      { month: 11, amount: '100', status: 'paid' },
      { month: 12, amount: '—', status: 'upcoming' },
    ],
  },
];

export default function App() {
  const [activeSection, setActiveSection] = useState('overview');
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [isDark, setIsDark] = useState(true);
  const [visualTheme, setVisualTheme] = useState<'modern' | 'legacy'>('modern');
  const [accent, setAccent] = useState<AccentPreset>(ACCENT_PRESETS[0]);

  // Controls state
  const [checkedA, setCheckedA] = useState(true);
  const [checkedB, setCheckedB] = useState(false);
  const [switchA, setSwitchA] = useState(true);
  const [switchB, setSwitchB] = useState(false);
  const [activeTab, setActiveTab] = useState('records');

  // Forms state
  const [formName, setFormName] = useState('');
  const [formCategory, setFormCategory] = useState('annual');
  const [formDate, setFormDate] = useState('2026-12-30');
  const [minAmount, setMinAmount] = useState('');
  const [maxAmount, setMaxAmount] = useState('');

  // Table state
  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [page, setPage] = useState(1);
  const [tableMode, setTableMode] = useState<'normal' | 'loading' | 'empty'>('normal');
  const [filterDrawerOpen, setFilterDrawerOpen] = useState(false);

  // Overlays & Toasts
  const [dialogStatus, setDialogStatus] = useState('active');
  const [dialogOpen, setDialogOpen] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [toasts, setToasts] = useState<ToastItem[]>([]);

  useEffect(() => {
    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.setAttribute('data-visual-theme', visualTheme);
    applyAccentPreset(accent, isDark);
  }, [isDark, visualTheme, accent]);

  const pushToast = (title: string, description: string, variant: ToastItem['variant'] = 'info', durationMs = 4000) => {
    const id = `${Date.now()}-${Math.random()}`;
    setToasts((prev) => [...prev, { id, title, description, variant, durationMs }]);
    setTimeout(() => setToasts((prev) => prev.filter((t) => t.id !== id)), durationMs);
  };

  const filteredRecords = useMemo(() => {
    return SAMPLE_RECORDS.filter((r) => {
      const matchesQuery =
        !searchQuery.trim() ||
        r.name.includes(searchQuery.trim()) ||
        r.id.toLowerCase().includes(searchQuery.trim().toLowerCase());
      const matchesStatus = !statusFilter || r.status === statusFilter;
      const matchesMin = !minAmount || r.amount >= Number(minAmount);
      const matchesMax = !maxAmount || r.amount <= Number(maxAmount);
      return matchesQuery && matchesStatus && matchesMin && matchesMax;
    });
  }, [searchQuery, statusFilter, minAmount, maxAmount]);

  const pageSize = 4;
  const totalPages = Math.max(1, Math.ceil(filteredRecords.length / pageSize));
  const pagedRecords = filteredRecords.slice((page - 1) * pageSize, page * pageSize);

  const columns: Column<SampleRecord>[] = [
    { key: 'id', header: 'المرجع', render: (r) => <span className="font-numeral text-xs text-muted-foreground">{r.id}</span> },
    { key: 'name', header: 'العميل', render: (r) => <span className="font-medium">{r.name}</span> },
    { key: 'category', header: 'الباقة', render: (r) => r.category },
    {
      key: 'amount',
      header: 'المبلغ',
      align: 'end',
      render: (r) => <span className="font-numeral font-bold">{r.amount.toLocaleString('en-US')} $</span>,
    },
    { key: 'date', header: 'التاريخ', render: (r) => <span className="font-numeral text-xs">{r.date}</span> },
    { key: 'status', header: 'الحالة', render: (r) => <StatusBadge tone={r.status} label={r.statusLabel} /> },
    {
      key: 'actions',
      header: 'إجراء',
      align: 'center',
      render: (r) => (
        <div className="inline-flex items-center gap-1">
          <Tooltip content="عرض التفاصيل">
            <IconButton
              size="sm"
              variant="ghost"
              label="عرض"
              onClick={() => pushToast('عرض السجل', `تم فتح تفاصيل ${r.id}`, 'info')}
            >
              <Sparkles className="h-3.5 w-3.5" />
            </IconButton>
          </Tooltip>
          <Tooltip content="حذف">
            <IconButton size="sm" variant="ghost" label="حذف" onClick={() => setConfirmOpen(true)}>
              <Trash2 className="h-3.5 w-3.5 text-status-error" />
            </IconButton>
          </Tooltip>
        </div>
      ),
    },
  ];

  return (
    <>
      <AppLayout
        sidebar={
          <Sidebar
            brand="MIRAGE"
            subtitle="نظام التصميم الموحد"
            items={NAV_ITEMS}
            activeId={activeSection}
            onSelect={setActiveSection}
            mobileOpen={mobileMenuOpen}
            onCloseMobile={() => setMobileMenuOpen(false)}
          />
        }
        header={
          <Header
            title="معرض مكونات MIRAGE — React"
            onOpenMobileMenu={() => setMobileMenuOpen(true)}
            actions={
              <>
                <div className="hidden md:flex items-center gap-1.5 border border-border px-2 py-1">
                  {ACCENT_PRESETS.map((p) => (
                    <button
                      key={p.id}
                      type="button"
                      title={p.label}
                      aria-label={p.label}
                      onClick={() => setAccent(p)}
                      className={`h-4 w-4 border transition-transform ${
                        accent.id === p.id ? 'border-foreground scale-110' : 'border-transparent opacity-70 hover:opacity-100'
                      }`}
                      style={{ backgroundColor: p.hex }}
                    />
                  ))}
                </div>
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => setVisualTheme((t) => (t === 'modern' ? 'legacy' : 'modern'))}
                >
                  {visualTheme === 'modern' ? 'Modern 0px' : 'Legacy'}
                </Button>
                <IconButton
                  variant="outline"
                  size="sm"
                  label={isDark ? 'الوضع الفاتح' : 'الوضع الداكن'}
                  onClick={() => setIsDark((d) => !d)}
                >
                  {isDark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                </IconButton>
                <DropdownMenu
                  align="end"
                  header={
                    <div className="space-y-0.5">
                      <p className="text-sm font-bold text-foreground">محمد علي</p>
                      <p className="text-xs text-muted-foreground" dir="ltr">admin@company.com</p>
                    </div>
                  }
                  trigger={
                    <div className="inline-flex items-center gap-2 border border-border rounded-[var(--radius-control)] pl-3 pr-1.5 py-1 hover:border-primary/60 transition-colors">
                      <Avatar name="محمد علي" size="sm" />
                      <span className="hidden sm:inline text-xs font-medium text-foreground">محمد علي</span>
                    </div>
                  }
                  items={[
                    { id: 'profile', label: 'الملف الشخصي', icon: <User className="h-4 w-4" />, onSelect: () => pushToast('الملف الشخصي', 'تم فتح صفحة الحساب.', 'info') },
                    { id: 'settings', label: 'إعدادات الحساب', icon: <Settings className="h-4 w-4" />, onSelect: () => pushToast('الإعدادات', 'تم فتح إعدادات النظام.', 'info') },
                    { id: 'logout', label: 'تسجيل الخروج', icon: <LogOut className="h-4 w-4" />, destructive: true, onSelect: () => pushToast('تسجيل الخروج', 'تم تسجيل الخروج بنجاح.', 'warning') },
                  ]}
                />
              </>
            }
          />
        }
        footer={<Footer text="تم البناء بالكامل من توثيق DESIGN_SYSTEM/DOCUMENTATION دون نسخ من مشاريع أخرى." />}
      >
        {activeSection === 'overview' && (
          <div className="space-y-6">
            <PageHeader
              breadcrumb="DESIGN_SYSTEM / PACKAGES / REACT"
              title="لوحة التحكم المرجعية"
              subtitle="استعراض مباشر لهوية MIRAGE: زوايا 0px، بطاقات شفافة بحدود رفيعة، وأرقام جدولية Chakra Petch."
              action={
                <>
                  <Button variant="outline" onClick={() => setFilterDrawerOpen(true)}>
                    <Filter className="h-4 w-4" />
                    تصفية
                  </Button>
                  <Button onClick={() => setDialogOpen(true)}>
                    <Plus className="h-4 w-4" />
                    سجل جديد
                  </Button>
                </>
              }
            />

            <section className="space-y-3">
              <div className="flex items-center justify-between gap-2">
                <h2 className="text-xs font-bold text-muted-foreground tracking-wide">
                  التصميم الأول — بطاقات منفصلة بإطار ورقم مائي (<span className="font-numeral" dir="ltr">StatCard</span>)
                </h2>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard label="إجمالي الإيرادات" value="$52,100" watermark="01" />
                <StatCard label="الاشتراكات النشطة" value="1,284" watermark="02" />
                <StatCard label="بانتظار المراجعة" value="19" watermark="03" />
                <StatCard label="فواتير متأخرة" value="04" watermark="04" />
              </div>
            </section>

            <section className="space-y-3 pt-4 border-t border-border/60">
              <div className="flex items-center justify-between gap-2">
                <h2 className="text-xs font-bold text-muted-foreground tracking-wide">
                  التصميم الثاني — شريط متصل بإطار خارجي وفواصل أعمدة (<span className="font-numeral" dir="ltr">ConnectedKpiBar</span>)
                </h2>
              </div>
              <ConnectedKpiBar
                items={[
                  { label: 'إجمالي العملاء', value: '3,412' },
                  { label: 'نسبة التحصيل', value: '96.2%' },
                  { label: 'تذاكر الدعم المفتوحة', value: '12' },
                  { label: 'طلبات الإلغاء', value: '03' },
                ]}
              />
            </section>

            <section className="space-y-3 pt-4 border-t border-border/60">
              <div className="flex items-center justify-between gap-2">
                <h2 className="text-xs font-bold text-muted-foreground tracking-wide">
                  التصميم الثالث — شريط مفتوح بدون مربعات أو حدود خارجية (<span className="font-numeral" dir="ltr">OpenKpiStrip</span>)
                </h2>
              </div>
              <OpenKpiStrip
                items={[
                  { label: 'مبيعات اليوم', value: '$14,820' },
                  { label: 'عدد الفواتير', value: '148' },
                  { label: 'مرتجعات', value: '02' },
                  { label: 'صافي الهامش', value: '38.5%' },
                ]}
              />
            </section>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
              <InfoCard
                title="مواصفات الهوية النشطة"
                items={[
                  { label: 'الخط الأساسي', value: 'Tajawal' },
                  { label: 'خط الأرقام', value: <span className="font-numeral" dir="ltr">Chakra Petch</span> },
                  { label: 'الزوايا', value: <span className="font-numeral" dir="ltr">{visualTheme === 'modern' ? '0px' : 'Legacy'}</span> },
                  { label: 'الوضع الحالي', value: isDark ? 'Dark Obsidian' : 'Light Editorial' },
                  { label: 'لون الـ Primary', value: <span className="font-numeral" dir="ltr">{accent.hex}</span> },
                ]}
              />

              <div className="space-y-3">
                <SummaryCard label="متوسط قيمة الطلب" amount="$3,420" caption="آخر 30 يوم" />
                <SummaryCard label="معدل الاحتفاظ" amount="94.8%" caption="ارتفاع +1.2%" />
                <ServiceStatusCard name="خدمة الواجهة البرمجية" status="active" statusLabel="متاح" meta="99.98% uptime" />
              </div>

              <ContentCard title="ألوان الرسوم البيانية" subtitle="توزيع رموز الألوان من --chart-1 إلى --chart-4">
                <div className="space-y-3">
                  {[
                    { label: '--chart-1 (Primary)', cls: 'bg-chart-1', width: 'w-[86%]' },
                    { label: '--chart-2 (Accent Cyan)', cls: 'bg-chart-2', width: 'w-[68%]' },
                    { label: '--chart-3 (Neutral Slate)', cls: 'bg-chart-3', width: 'w-[54%]' },
                    { label: '--chart-4 (Emerald)', cls: 'bg-chart-4', width: 'w-[42%]' },
                  ].map((bar) => (
                    <div key={bar.label} className="space-y-1">
                      <div className="flex justify-end text-xs text-muted-foreground">
                        <span className="font-numeral" dir="ltr">{bar.label}</span>
                      </div>
                      <div className="h-2.5 w-full bg-secondary border border-border rounded-[var(--radius-badge)] overflow-hidden">
                        <div className={`h-full rounded-[var(--radius-badge)] transition-all ${bar.cls} ${bar.width}`} />
                      </div>
                    </div>
                  ))}
                </div>
              </ContentCard>
            </div>
          </div>
        )}

        {activeSection === 'tokens' && (
          <div className="space-y-6">
            <PageHeader
              breadcrumb="FOUNDATION / TOKENS"
              title="الألوان والخطوط"
              subtitle="جميع الألوان مستدعاة من متغيرات HSL — لا توجد ألوان Hex مكتوبة داخل المكونات."
            />

            <ContentCard title="التدرج الطباعي والأرقام الجدولية">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
                <div className="space-y-3">
                  <p className="text-2xl font-extrabold">عنوان رئيسي بخط Tajawal</p>
                  <p className="text-base font-medium text-foreground/90">
                    نص واجهة متوسط الوزن يدعم القراءة المريحة باللغة العربية من اليمين إلى اليسار.
                  </p>
                  <p className="text-sm text-muted-foreground">نص وصفي ثانوي يستخدم --muted-foreground لتوضيح السياق.</p>
                  <p className="font-numeral text-xl text-foreground">2026-12-30 · INV-1041 · $12,400.00</p>
                </div>
                <div className="flex items-center justify-center border border-border py-6">
                  <span className="hero-numeral text-8xl">01</span>
                </div>
              </div>
            </ContentCard>

            <ContentCard title="الأسطح والألوان الدلالية">
              <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                {[
                  { name: '--primary', cls: 'bg-primary' },
                  { name: '--accent', cls: 'bg-accent' },
                  { name: '--success', cls: 'bg-success' },
                  { name: '--warning', cls: 'bg-warning' },
                  { name: '--info', cls: 'bg-info' },
                  { name: '--destructive', cls: 'bg-destructive' },
                ].map((s) => (
                  <div key={s.name} className="border border-border">
                    <div className={`h-16 ${s.cls}`} />
                    <p className="p-2 text-xs font-numeral text-center">{s.name}</p>
                  </div>
                ))}
              </div>
            </ContentCard>

            <ContentCard title="ألوان الحالة النصية (Unboxed Status Ink)">
              <div className="flex flex-wrap items-center gap-6">
                <StatusBadge tone="active" label="نشط (--status-active)" />
                <StatusBadge tone="warning" label="تحذير (--status-warning)" />
                <StatusBadge tone="info" label="معلومة (--status-info)" />
                <StatusBadge tone="error" label="خطأ (--status-error)" />
              </div>
              <div className="flex flex-wrap items-center gap-3 mt-4 pt-4 border-t border-border">
                <StatusBadge boxed tone="active" label="نشط (Boxed)" />
                <StatusBadge boxed tone="warning" label="تحذير (Boxed)" />
                <StatusBadge boxed tone="info" label="معلومة (Boxed)" />
                <StatusBadge boxed tone="error" label="خطأ (Boxed)" />
              </div>
            </ContentCard>
          </div>
        )}

        {activeSection === 'controls' && (
          <div className="space-y-6">
            <PageHeader
              breadcrumb="COMPONENTS / CONTROLS"
              title="الأزرار وعناصر التحكم"
              subtitle="أنماط الأزرار، الشارات، مربعات الاختيار، مفاتيح التبديل، والتلميحات."
            />

            <ContentCard title="الأزرار (Buttons)">
              <div className="flex flex-wrap items-center gap-3">
                <Button variant="primary">رئيسي (Primary)</Button>
                <Button variant="secondary">ثانوي (Secondary)</Button>
                <Button variant="outline">محدد (Outline)</Button>
                <Button variant="ghost">شفاف (Ghost)</Button>
                <Button variant="destructive">حذف (Destructive)</Button>
                <Button disabled>معطّل</Button>
              </div>
              <div className="flex flex-wrap items-center gap-3 mt-4 pt-4 border-t border-border">
                <Button size="sm">صغير</Button>
                <Button size="md">متوسط</Button>
                <Button size="lg">كبير</Button>
                <Tooltip content="تنزيل التقرير">
                  <IconButton label="تنزيل">
                    <Download className="h-4 w-4" />
                  </IconButton>
                </Tooltip>
                <Tooltip content="إشعارات">
                  <IconButton variant="primary" label="إشعارات" onClick={() => pushToast('إشعار جديد', 'لديك 3 تحديثات.', 'info')}>
                    <Bell className="h-4 w-4" />
                  </IconButton>
                </Tooltip>
              </div>
            </ContentCard>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <ContentCard title="الشارات (Badges)">
                <div className="flex flex-wrap gap-2">
                  <Badge>افتراضي</Badge>
                  <Badge variant="primary">أساسي</Badge>
                  <Badge variant="success">نجاح</Badge>
                  <Badge variant="warning">تحذير</Badge>
                  <Badge variant="info">معلومة</Badge>
                  <Badge variant="destructive">خطأ</Badge>
                  <Badge variant="outline">محدد</Badge>
                </div>
              </ContentCard>

              <ContentCard title="الاختيار والتبديل (Checkbox & Switch)">
                <div className="space-y-4">
                  <div className="flex flex-wrap gap-6">
                    <Checkbox checked={checkedA} onChange={setCheckedA} label="تفعيل الإشعارات الفورية" />
                    <Checkbox checked={checkedB} onChange={setCheckedB} label="إرسال نسخة بريدية" />
                  </div>
                  <div className="flex flex-wrap gap-6 pt-3 border-t border-border">
                    <Switch checked={switchA} onChange={setSwitchA} label="التجديد التلقائي" />
                    <Switch checked={switchB} onChange={setSwitchB} label="وضع الصيانة" />
                  </div>
                </div>
              </ContentCard>
            </div>

            <ContentCard
              title="الأفاتار وقائمة الإجراءات (Avatar & DropdownMenu)"
              subtitle="مناسب لحساب المستخدم في الهيدر وقوائم صفوف الجدول"
            >
              <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                  <Avatar name="عمر خالد" size="sm" />
                  <Avatar name="سارة يوسف" size="md" />
                  <Avatar name="عبد الله الأحمد" size="lg" />
                </div>
                <DropdownMenu
                  trigger={
                    <IconButton variant="outline" size="md" label="المزيد من الإجراءات">
                      <MoreVertical className="h-4 w-4" />
                    </IconButton>
                  }
                  items={[
                    { id: 'view', label: 'عرض الملف', icon: <User className="h-4 w-4" />, onSelect: () => pushToast('عرض', 'تم فتح الملف.', 'info') },
                    { id: 'edit', label: 'تعديل البيانات', icon: <Settings className="h-4 w-4" />, onSelect: () => pushToast('تعديل', 'تم فتح وضع التعديل.', 'update') },
                    { id: 'del', label: 'حذف السجل', icon: <Trash2 className="h-4 w-4" />, destructive: true, onSelect: () => setConfirmOpen(true) },
                  ]}
                />
              </div>
            </ContentCard>
          </div>
        )}

        {activeSection === 'forms' && (
          <div className="space-y-6">
            <PageHeader
              breadcrumb="PATTERNS / FORMS"
              title="النماذج والمدخلات"
              subtitle="تكوين قياسي باستخدام FormField مع التحقق، التلميح، والتاريخ والنطاق الرقمي."
            />

            <ContentCard
              title="نموذج إنشاء اشتراك"
              subtitle="مثال تطبيقي للنمط القياسي للنماذج"
              action={
                <Button size="sm" onClick={() => pushToast('تم الحفظ', 'تم التحقق من النموذج بنجاح.', 'success')}>
                  حفظ البيانات
                </Button>
              }
            >
              <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                <FormField label="اسم الجهة أو العميل" htmlFor="c-name" required hint="سيظهر الاسم في الفواتير والتقارير.">
                  <Input
                    id="c-name"
                    value={formName}
                    onChange={(e) => setFormName(e.target.value)}
                    placeholder="مثال: شركة المدار التقنية"
                  />
                </FormField>

                <FormField label="نوع الباقة" htmlFor="c-cat" required>
                  <Select
                    id="c-cat"
                    value={formCategory}
                    onChange={(e) => setFormCategory(e.target.value)}
                    options={[
                      { value: 'annual', label: 'اشتراك سنوي' },
                      { value: 'monthly', label: 'اشتراك شهري' },
                      { value: 'enterprise', label: 'باقة مؤسسات' },
                    ]}
                  />
                </FormField>

                <FormField label="تاريخ البدء" htmlFor="c-date">
                  <DatePicker id="c-date" value={formDate} onChange={setFormDate} />
                </FormField>

                <FormField label="نطاق القيمة ($)">
                  <RangeInput min={minAmount} max={maxAmount} onMinChange={setMinAmount} onMaxChange={setMaxAmount} />
                </FormField>

                <FormField label="مثال حقل بخطأ تحقق" error="هذا الحقل مطلوب ولا يمكن تركه فارغاً.">
                  <Input error placeholder="قيمة غير صالحة" />
                </FormField>

                <FormField label="ملاحظات إضافية" htmlFor="c-notes" className="md:col-span-2">
                  <Textarea id="c-notes" placeholder="اكتب أي تفاصيل تشغيلية..." />
                </FormField>
              </div>
            </ContentCard>
          </div>
        )}

        {activeSection === 'tables' && (
          <div className="space-y-6">
            <PageHeader
              breadcrumb="PATTERNS / DATA TABLES & CRUD"
              title="الجداول والبيانات"
              subtitle="جدول بخطوط رفيعة، تدرج خفيف للصفوف، أرقام جدولية، حالات نصية عالية التباين، وتصفح صفحات."
              action={
                <div className="flex flex-wrap gap-2">
                  <Button variant={tableMode === 'normal' ? 'primary' : 'outline'} size="sm" onClick={() => setTableMode('normal')}>
                    بيانات
                  </Button>
                  <Button variant={tableMode === 'loading' ? 'primary' : 'outline'} size="sm" onClick={() => setTableMode('loading')}>
                    تحميل
                  </Button>
                  <Button variant={tableMode === 'empty' ? 'primary' : 'outline'} size="sm" onClick={() => setTableMode('empty')}>
                    فارغ
                  </Button>
                </div>
              }
            />

            <Tabs
              activeId={activeTab}
              onChange={setActiveTab}
              items={[
                {
                  id: 'records',
                  label: 'جدول الفواتير',
                  icon: <Table2 className="h-4 w-4" />,
                  count: filteredRecords.length,
                  content: (
                    <ContentCard
                      title="سجل الفواتير"
                      subtitle="يدعم البحث الفوري، درج التصفية الجانبي، وحالات العرض الثلاث."
                      action={
                        <div className="flex items-center gap-2">
                          <div className="relative">
                            <Search className="h-3.5 w-3.5 absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
                            <Input
                              value={searchQuery}
                              onChange={(e) => {
                                setSearchQuery(e.target.value);
                                setPage(1);
                              }}
                              placeholder="بحث بالاسم أو المرجع..."
                              className="h-8 pr-8 w-52 text-xs"
                            />
                          </div>
                          <Button variant="outline" size="sm" onClick={() => setFilterDrawerOpen(true)}>
                            <Filter className="h-3.5 w-3.5" />
                            تصفية
                          </Button>
                        </div>
                      }
                    >
                      {tableMode === 'loading' ? (
                        <LoadingState />
                      ) : tableMode === 'empty' ? (
                        <EmptyState
                          title="لا توجد فواتير مطابقة"
                          description="جرّب تعديل معايير البحث أو إضافة فاتورة جديدة."
                          action={<Button size="sm" onClick={() => setTableMode('normal')}>استعادة البيانات</Button>}
                        />
                      ) : (
                        <>
                          <DataTable columns={columns} data={pagedRecords} rowKey={(r) => r.id} />
                          <Pagination page={page} totalPages={totalPages} totalItems={filteredRecords.length} onPageChange={setPage} />
                        </>
                      )}
                    </ContentCard>
                  ),
                },
                {
                  id: 'cards',
                  label: 'عرض البطاقات',
                  icon: <LayoutDashboard className="h-4 w-4" />,
                  count: 9,
                  content: (
                    <div className="space-y-8">
                      <section className="space-y-4">
                        <div className="space-y-1">
                          <h2 className="text-sm font-bold text-foreground">
                            التصميم الأول — بطاقات بعنوان ومحتوى
                          </h2>
                          <p className="text-xs text-muted-foreground">
                            توزيع متوازن لعنوان واضح، وصف مختصر، وتذييل مفصول بخط رفيع.
                          </p>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-5 items-stretch">
                          {[
                            {
                              title: 'إدارة الفواتير الدورية',
                              meta: '01',
                              body: 'إصدار الفواتير وجدولة التحصيل التلقائي للعملاء حسب دورة الاشتراك المعتمدة دون تدخل يدوي.',
                              footer: 'آخر تحديث: اليوم',
                            },
                            {
                              title: 'سجل الصلاحيات والأدوار',
                              meta: '02',
                              body: 'التحكم الدقيق في صلاحيات الوصول لكل مستخدم وقسم مع تتبع كامل لكل عملية تعديل أو اعتماد.',
                              footer: '4 أدوار فعالة',
                            },
                            {
                              title: 'التقارير المالية الشهرية',
                              meta: '03',
                              body: 'تجميع الإيرادات والمصروفات وصافي الأداء في ملخصات واضحة جاهزة للمراجعة والتصدير.',
                              footer: 'تقرير ديسمبر',
                            },
                          ].map((c) => (
                            <MediaCard
                              key={c.meta}
                              title={c.title}
                              meta={c.meta}
                              body={c.body}
                              action={
                                <>
                                  <span className="text-xs text-muted-foreground">{c.footer}</span>
                                  <Button variant="outline" size="sm">
                                    فتح
                                  </Button>
                                </>
                              }
                            />
                          ))}
                        </div>
                      </section>

                      <section className="space-y-4 pt-6 border-t border-border/60">
                        <div className="space-y-1">
                          <h2 className="text-sm font-bold text-foreground">
                            التصميم الثاني — بطاقات بصورة وعنوان
                          </h2>
                          <p className="text-xs text-muted-foreground">
                            مناسبة لعرض التصنيفات، القوالب، أو العناصر البصرية التي لا تحتاج وصفاً طويلاً.
                          </p>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-5 items-stretch">
                          {[
                            { title: 'باقة الأعمال السحابية', num: '01', grad: 'from-primary/20 via-secondary to-accent/15' },
                            { title: 'منظومة نقاط البيع', num: '02', grad: 'from-accent/25 via-secondary to-primary/15' },
                            { title: 'لوحة تحليلات الأداء', num: '03', grad: 'from-primary/15 via-secondary to-foreground/10' },
                          ].map((c) => (
                            <MediaCard
                              key={c.num}
                              title={c.title}
                              meta={c.num}
                              image={
                                <div className={`h-full w-full flex items-center justify-center bg-gradient-to-br ${c.grad}`}>
                                  <span className="hero-numeral text-6xl">{c.num}</span>
                                </div>
                              }
                            />
                          ))}
                        </div>
                      </section>

                      <section className="space-y-4 pt-6 border-t border-border/60">
                        <div className="space-y-1">
                          <h2 className="text-sm font-bold text-foreground">
                            التصميم الثالث — بطاقات بصورة وعنوان ومحتوى
                          </h2>
                          <p className="text-xs text-muted-foreground">
                            مناسبة للمنتجات، المشاريع، والمقالات مع فاصل واضح لإجراء التصفح.
                          </p>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-5 items-stretch">
                          {[
                            {
                              title: 'وحدة إدارة الاشتراكات',
                              num: '01',
                              body: 'متابعة حالة التراخيص والخطط والتنبيهات المسبقة قبل انتهاء المدة التعاقدية.',
                              meta: 'الإصدار 2.4',
                              grad: 'from-primary/20 via-secondary to-accent/20',
                            },
                            {
                              title: 'منصة المخزون والمستودعات',
                              num: '02',
                              body: 'تتبع الكميات وحركة الأصناف بين الفروع مع سجل تدقيق فوري لكل عملية تحويل.',
                              meta: 'الإصدار 1.9',
                              grad: 'from-accent/25 via-secondary to-primary/15',
                            },
                            {
                              title: 'محرك التقارير الموحد',
                              num: '03',
                              body: 'توليد تقارير تنفيذية وجداول تفصيلية متوافقة مع الهوية البصرية الموحدة.',
                              meta: 'الإصدار 3.0',
                              grad: 'from-foreground/10 via-secondary to-accent/20',
                            },
                          ].map((c) => (
                            <MediaCard
                              key={c.num}
                              title={c.title}
                              body={c.body}
                              image={
                                <div className={`h-full w-full flex items-center justify-center bg-gradient-to-br ${c.grad}`}>
                                  <span className="hero-numeral text-6xl">{c.num}</span>
                                </div>
                              }
                              action={
                                <>
                                  <span className="font-numeral text-xs text-muted-foreground" dir="ltr">
                                    {c.meta}
                                  </span>
                                  <Button size="sm">عرض التفاصيل</Button>
                                </>
                              }
                            />
                          ))}
                        </div>
                      </section>
                    </div>
                  ),
                },
                {
                  id: 'summary',
                  label: 'ملخص إحصائي',
                  icon: <History className="h-4 w-4" />,
                  count: 4,
                  content: (
                    <ConnectedKpiBar
                      items={[
                        { label: 'إجمالي الفواتير', value: String(SAMPLE_RECORDS.length) },
                        { label: 'فواتير نشطة', value: String(SAMPLE_RECORDS.filter((r) => r.status === 'active').length) },
                        { label: 'قيد المراجعة', value: String(SAMPLE_RECORDS.filter((r) => r.status === 'warning').length) },
                        { label: 'متأخرة', value: String(SAMPLE_RECORDS.filter((r) => r.status === 'error').length) },
                      ]}
                    />
                  ),
                },
              ]}
            />
          </div>
        )}

        {activeSection === 'timeline' && (
          <div className="space-y-8">
            <PageHeader
              breadcrumb="DATA DISPLAY / TIMELINE"
              title="السجل الزمني"
              subtitle="عرض جدولة الدفعات الشهرية (مدفوع، مفقود، جزئي، قادم) وسجل الأحداث التفصيلي."
            />

            <section className="space-y-4">
              <div className="space-y-1">
                <h2 className="text-sm font-bold text-foreground">
                  الخط الزمني السنوي للمدفوعات (<span className="font-numeral" dir="ltr">AnnualPaymentTimeline</span>)
                </h2>
                <p className="text-xs text-muted-foreground">
                  عنوان واسم الكافل في الأعلى، يليه اسم اليتيم، وتحته شريط كامل بالأشهر من 01 إلى 12 مع علامة الدفع والمبلغ لكل شهر.
                </p>
              </div>
              <div className="space-y-4">
                <AnnualPaymentTimeline
                  title="الكافل: عبد الله محمد الأحمد"
                  subtitle="اليتيم: عمر خالد السالم"
                  year="2026"
                  summary="$850 / $1,200"
                  months={ANNUAL_TIMELINE_SAMPLE_1}
                />
                <AnnualPaymentTimeline
                  title="الكافل: مؤسسة الخير للإغاثة"
                  subtitle="اليتيم: سارة يوسف المنصور"
                  year="2026"
                  summary="$1,800 / $1,800"
                  months={ANNUAL_TIMELINE_SAMPLE_2}
                />
              </div>
            </section>

            <section className="space-y-4 pt-6 border-t border-border/60">
              <div className="space-y-1">
                <h2 className="text-sm font-bold text-foreground">
                  التصميم الثاني — خط مستقيم بدوائر شهرية لعدة أيتام (<span className="font-numeral" dir="ltr">SponsorLineTimeline</span>)
                </h2>
                <p className="text-xs text-muted-foreground">
                  اسم الكافل مرة واحدة في الأعلى، ولكل يتيم سطر يذكر اسمه وعمره بجانب خط أفقي مستقيم عليه 12 دائرة تمثل أشهر السنة.
                </p>
              </div>
              <SponsorLineTimeline
                sponsorName="الكافل: عبد الله محمد الأحمد"
                year="2026"
                rows={SPONSOR_ORPHANS_SAMPLE}
              />
            </section>

            <section className="space-y-4 pt-6 border-t border-border/60">
              <div className="space-y-1">
                <h2 className="text-sm font-bold text-foreground">
                  التصميم الثالث — دائرة باسم الشهر وخط عمودي للسعر (<span className="font-numeral" dir="ltr">SponsorStemTimeline</span>)
                </h2>
                <p className="text-xs text-muted-foreground">
                  اسم الشهر داخل دائرة صغيرة، يتفرع أسفلها خط عمودي ينتهي بالمبلغ المدفوع، مع دوائر متقطعة للأشهر التي لم يحن دورها بعد.
                </p>
              </div>
              <SponsorStemTimeline
                sponsorName="الكافل: عبد الله محمد الأحمد"
                year="2026"
                rows={SPONSOR_ORPHANS_SAMPLE}
              />
            </section>
          </div>
        )}

        {activeSection === 'overlays' && (
          <div className="space-y-6">
            <PageHeader
              breadcrumb="COMPONENTS / OVERLAYS & FEEDBACK"
              title="التنبيهات والنوافذ"
              subtitle="رسائل التنبيه، الإشعارات العائمة (Toasts)، النوافذ الحوارية، والأدراج الجانبية."
            />

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <Alert variant="info" title="معلومة">
                جميع النوافذ العائمة تستخدم سطح glass-modal مع خلفية Canvas لضمان الوضوح.
              </Alert>
              <Alert variant="success" title="تمت العملية">
                تم تحديث إعدادات الهوية البصرية بنجاح وتطبيقها على كافة المكونات.
              </Alert>
              <Alert variant="warning" title="تنبيه">
                تحقق دائماً من التباين اللوني في الوضع الفاتح والداكن معاً.
              </Alert>
              <Alert variant="destructive" title="خطأ حرج">
                الإجراءات الحساسة يجب أن تمر عبر ConfirmationDialog قبل التنفيذ.
              </Alert>
            </div>

            <Card>
              <p className="text-sm font-bold mb-3">تجربة النوافذ والإشعارات التفاعلية</p>
              <div className="flex flex-wrap gap-3">
                <Button onClick={() => setDialogOpen(true)}>فتح Dialog</Button>
                <Button variant="outline" onClick={() => setFilterDrawerOpen(true)}>
                  فتح Drawer
                </Button>
                <Button variant="destructive" onClick={() => setConfirmOpen(true)}>
                  فتح ConfirmationDialog
                </Button>
              </div>
              <div className="flex flex-wrap gap-2.5 mt-4 pt-4 border-t border-border">
                <Button variant="secondary" size="sm" onClick={() => pushToast('تمت الإضافة', 'تم حفظ السجل بنجاح.', 'success')}>
                  Toast نجاح
                </Button>
                <Button variant="secondary" size="sm" onClick={() => pushToast('تم التعديل', 'تم تحديث بيانات السجل بنجاح.', 'update')}>
                  Toast تعديل
                </Button>
                <Button variant="secondary" size="sm" onClick={() => pushToast('تحذير', 'يرجى مراجعة القيم المدخلة.', 'warning')}>
                  Toast تحذير
                </Button>
                <Button variant="secondary" size="sm" onClick={() => pushToast('معلومة', 'يتوفر تحديث جديد للبيانات.', 'info')}>
                  Toast معلومة
                </Button>
                <Button variant="secondary" size="sm" onClick={() => pushToast('تم الحذف', 'تم حذف السجل المحدد.', 'destructive')}>
                  Toast حذف
                </Button>
              </div>
            </Card>
          </div>
        )}
      </AppLayout>

      {/* Dialog */}
      <Dialog
        open={dialogOpen}
        onClose={() => setDialogOpen(false)}
        title="إضافة سجل جديد"
        description="مثال لنافذة حوارية (Dialog) بسطح glass-modal."
        footer={
          <>
            <Button variant="outline" onClick={() => setDialogOpen(false)}>
              إلغاء
            </Button>
            <Button
              onClick={() => {
                setDialogOpen(false);
                pushToast('تمت الإضافة', 'تم حفظ السجل الجديد بنجاح.', 'success');
              }}
            >
              حفظ
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="اسم السجل" required>
            <Input placeholder="أدخل الاسم..." />
          </FormField>
          <FormField label="الحالة">
            <Select
              value={dialogStatus}
              onChange={(e) => setDialogStatus(e.target.value)}
              options={[
                { value: 'active', label: 'نشط' },
                { value: 'warning', label: 'قيد المراجعة' },
              ]}
            />
          </FormField>
        </div>
      </Dialog>

      {/* Filter Drawer */}
      <Drawer
        open={filterDrawerOpen}
        onClose={() => setFilterDrawerOpen(false)}
        title="تصفية النتائج"
        description="حدّد معايير التصفية لتضييق عرض السجلات."
        footer={
          <div className="grid grid-cols-2 gap-3 w-full">
            <Button
              variant="outline"
              className="w-full h-11"
              onClick={() => {
                setStatusFilter('');
                setMinAmount('');
                setMaxAmount('');
                setPage(1);
                setFilterDrawerOpen(false);
              }}
            >
              إعادة ضبط
            </Button>
            <Button className="w-full h-11" onClick={() => setFilterDrawerOpen(false)}>
              تطبيق التصفية
            </Button>
          </div>
        }
      >
        <div className="space-y-6">
          <div className="space-y-3">
            <p className="text-[11px] font-bold text-muted-foreground tracking-wide">حالة السجل</p>
            <FormField label="الحالة">
              <Select
                value={statusFilter}
                onChange={(e) => {
                  setStatusFilter(e.target.value);
                  setPage(1);
                }}
                placeholder="جميع الحالات"
                options={[
                  { value: 'active', label: 'نشط' },
                  { value: 'warning', label: 'قيد المراجعة' },
                  { value: 'info', label: 'جديد' },
                  { value: 'error', label: 'متأخر' },
                ]}
              />
            </FormField>
          </div>

          <div className="pt-5 border-t border-border/70 space-y-3">
            <p className="text-[11px] font-bold text-muted-foreground tracking-wide">نطاق القيمة المالية</p>
            <FormField label="المبلغ ($)">
              <RangeInput min={minAmount} max={maxAmount} onMinChange={setMinAmount} onMaxChange={setMaxAmount} />
            </FormField>
          </div>
        </div>
      </Drawer>

      {/* ConfirmationDialog */}
      <ConfirmationDialog
        open={confirmOpen}
        onClose={() => setConfirmOpen(false)}
        onConfirm={() => pushToast('تم الحذف', 'تم حذف السجل المحدد (تجريبي).', 'destructive')}
        title="تأكيد الحذف"
        message="هل أنت متأكد من رغبتك في حذف هذا السجل؟ لا يمكن التراجع عن هذا الإجراء."
        confirmLabel="نعم، حذف"
        destructive
      />

      <ToastContainer toasts={toasts} onDismiss={(id) => setToasts((prev) => prev.filter((t) => t.id !== id))} />
    </>
  );
}
