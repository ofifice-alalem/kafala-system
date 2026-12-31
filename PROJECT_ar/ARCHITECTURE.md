# ARCHITECTURE.md — معمارية Laravel + Inertia.js + React *(نسخة عربية مؤقتة)*

معمارية موحّدة (Monolith) تتبع **الاتفاقيات الأصلية لـ Laravel وInertia.js وReact** بدون الحاجة لعقد REST API منفصل في الإصدار الأول.

---

## 1. هيكلة مستودع المشروع الفعلي

*(خارج مستودع التوثيق هذا.)*

```text
orphan-sponsorship/
├── app/
│   ├── Http/
│   │   ├── Controllers/              # متحكمات صفحات وإجراءات Inertia
│   │   ├── Middleware/               # HandleInertiaRequests (مشاركة المستخدم والصلاحيات والـ flash)
│   │   └── Requests/                 # التحقق من المدخلات عبر FormRequest
│   ├── Models/                       # نماذج Eloquent والعلاقات والـ casts
│   ├── Policies/                     # التحقق من الأدوار والصلاحيات
│   ├── Services/                     # عمليات النطاق الذرّية متعددة الجداول
│   └── Support/                      # AuditLogger, ReceiptNumberGenerator, Date helpers
├── database/
│   ├── migrations/                   # ترحيلات مرتبة مطابقة لـ DATABASE.md
│   └── seeders/                      # الأدوار ووسائل الدفع والإعدادات الافتراضية
├── resources/
│   ├── css/                          # استيراد توكنز MIRAGE
│   └── js/
│       ├── Components/               # تراكيب خاصة بالمشروع مبنية على MIRAGE DESIGN_SYSTEM
│       ├── Layouts/                  # القالب العام المبني على AppLayout/Sidebar/Header
│       ├── Pages/                    # صفحات React عبر Inertia
│       └── app.tsx                   # نقطة تشغيل Inertia + React
├── routes/
│   └── web.php                       # جميع المسارات المحمية بالجلسة وCSRF
├── storage/app/private/              # المرفقات الخاصة والإيصالات الممسوحة
└── tests/Feature/                    # اختبارات السلوك والمسارات وقواعد العمل
```

---

## 2. الطبقات والمسؤوليات

| الطبقة | المسؤولية | الاعتماديات المسموحة |
|---|---|---|
| **Controllers / Requests** | التوجيه، المصادقة، تحقق FormRequest، صلاحيات Policy، إرجاع صفحات Inertia أو تحويلات مع flash | Services وModels |
| **Domain Services** | العمليات الذرّية متعددة الجداول (ترحيل/عكس الإيصالات والصرف والمصروفات، منع تداخل الكفالات، الخزنة، التدقيق) | Eloquent Models داخل `DB::transaction()` |
| **Models & Migrations** | التخزين، القيود، الفهارس، التحويلات (`decimal:2`) | قاعدة البيانات |
| **Inertia React Pages** | العرض، تجربة المستخدم، قوالب الطباعة، استهلاك `DESIGN_SYSTEM/PACKAGES/REACT/` | خصائص Inertia و`router` / `useForm` |

---

## 3. الاتفاقيات التقنية الأساسية

- **المصادقة:** جلسات Laravel القياسية + حماية CSRF وتحديد معدل محاولات الدخول (`Rate Limiting`).
- **الصلاحيات:** Policies + Middleware على الخادم لكل إجراء؛ عدم الاعتماد على إخفاء الأزرار في الواجهة.
- **المعاملات الذرّية:** كل عملية ترحيل أو عكس مالي تتم داخل `DB::transaction()` واحد يحدّث الخزنة وسجل التدقيق معاً.
- **عدم قابلية الحذف المالي:** لا توجد مسارات حذف للعمليات المعتمدة؛ التصحيح عبر مسارات عكس `POST` صريحة.
- **المبالغ والفترات:** `DECIMAL(12,2)` وأزواج صحيحة `(billing_year, billing_month)`.
- **المرفقات الخاصة:** تخزين خارج المسار العام (`storage/app/private/`) وتنزيل عبر مسارات محمية بالصلاحية فقط.
- **الهوية التصميمية:** قبل استخدام أي مكون مشترك، يجب قراءة مواصفاته في `DESIGN_SYSTEM/DOCUMENTATION/COMPONENTS_CATALOG.md` و`USAGE_GUIDELINES.md` وواجهات المكون الفعلية في `DESIGN_SYSTEM/PACKAGES/REACT/components/`. استخدام مكونات MIRAGE الجاهزة (`AppLayout`, `Sidebar`, `Header`, `DataTable`, `Tabs`, `StatCard`, `ConnectedKpiBar`, `OpenKpiStrip`, `AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`, `DatePicker`, `Select`, `DropdownMenu`, `Avatar`, `Dialog`, `Drawer`, `Alert`, `ToastContainer`).
- **الطباعة والتصدير:** صفحات طباعة نظيفة (`@media print`) وتصدير PDF/Excel من الخادم مع توثيقه في `audit_logs`.

---

## 4. سجل القرارات المعمارية (`ADR`)

| المعرف | التاريخ | القرار | السبب | الحالة |
|---|---|---|---|---|
| `ADR-01` | 2026-12-30 | مشروع موحد Laravel + Inertia.js + React | أبسط في المصادقة والتحقق والتوجيه من API منفصل مع إعادة استخدام كاملة لمكتبة MIRAGE | `ACCEPTED` |
| `ADR-02` | 2026-12-30 | سجل مالي إضافي فقط مع مسارات عكس | يحمي أثر التدقيق ويمنع التعديل أو الحذف الصامت | `ACCEPTED` |
| `ADR-03` | 2026-12-30 | عمود `fund_bucket` صريح في `treasury_transactions` | يضمن الفصل الصارم بين أموال الأيتام وأموال الجمعية | `ACCEPTED` |
| `ADR-04` | 2026-12-30 | مرتبات إجمالية فقط (بدون HR أو رواتب فردية) | يطابق نطاق الوثيقة ويمنع التعقيد الزائد | `ACCEPTED` |
| `ADR-05` | 2026-12-30 | قيم كفالة ومخصصات مؤرخة بسريان | يسمح بتعديل السياسات دون إفساد الأشهر التاريخية | `ACCEPTED` |
