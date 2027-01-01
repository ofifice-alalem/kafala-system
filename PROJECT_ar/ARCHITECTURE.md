# ARCHITECTURE.md — معمارية Laravel + Inertia.js + React *(نسخة عربية متزامنة)*

معمارية موحّدة (Monolith) تتبع الاتفاقيات الأصلية لـ Laravel وInertia.js وReact بدون عقد REST API منفصل في الإصدار الأول.

## 1. المكونات والطبقات

- **Controllers / Requests:** التوجيه، المصادقة، تحقق FormRequest، صلاحيات Policy، إرجاع صفحات Inertia أو تحويلات مع flash.
- **Domain Services:** العمليات الذرّية متعددة الجداول (`SponsorDepositService`, `SponsorshipAllocationService`, `ReversalService`, `SponsorDispositionService`, `SponsorshipService`, الصرف، الخزينة، وسجل التدقيق).
- **Models & Migrations:** 25 جدولاً أساسياً مُرحّلاً في `phase_00` + ترحيلات لاحقة فقط (`Forward Migrations`) دون تعديل التاريخ، وحسابات `DECIMAL(12,2)` / BCMath.
- **Inertia React Pages:** استهلاك مكونات `MIRAGE DESIGN_SYSTEM/PACKAGES/REACT/` وقوالب طباعة `@media print`.

## 2. الاتفاقيات التقنية الأساسية

- **ترتيب القفل لمنع التزامن والإنفاق المزدوج (`BR-34`):** (1) قفل `sponsors` (`lockForUpdate()`) أولاً، (2) قفل `orphans` بترتيب تصاعدي للـ `id` عند التخصيص، (3) قفل السجلات المستهدفة.
- **خزينة ثلاثية الأوعية وتجميع التحويلات:** `sponsor_unallocated`، `orphan_restricted`، و`association_general` مع علم `is_internal_transfer` ومعرّف `transfer_group_id` (و`reversed_transfer_group_id` للعكس) وقيد تفرد للأطراف لمنع عدّ النقد مرتين.
- **حجز الرصيد المعلّق (`SponsorAccountBalance`):** عقد خادمي موحد بعد قفل صف الكفيل يحسب `ledger_balance` و`pending_reserved` و`available_to_spend = ledger_balance - pending_reserved` لمنع الإنفاق المزدوج للأموال المعلّقة.
- **دفاتر إضافية فقط (`Append-Only`):** `sponsor_account_transactions` و`treasury_transactions` غير قابلة للتعديل أو الحذف؛ العكس عبر صفوف منفصلة بقيود `UNIQUE`.
- **صلاحيات ديناميكية:** مبنية على المفاتيح فقط دون ربط صلب بأسماء الأدوار؛ إدارة الأدوار محصورة بـ `system_admin`.
- **دقة مالية صارمة والمنطقة الزمنية التجارية (`R-MAJ-1`):** `DECIMAL(12,2)` + BCMath نصي فقط (صفر `float`)، وأشهر ميلادية كاملة `(billing_year, billing_month)` بلا تجزئة يومية. الإبقاء على `config('app.timezone') = 'UTC'` لتخزين الطوابع الزمنية، وإضافة `config('app.business_timezone') = env('APP_TIMEZONE', 'Africa/Tripoli')` (مع `APP_TIMEZONE=Africa/Tripoli` في `.env.example` والتحقق من صحتها) لحساب الشهر الحالي خادمياً وتجاهل توقيت المتصفح.

## 3. سجل القرارات المعمارية (`ADR`)

| المعرف | التاريخ | القرار | الحالة |
|---|---|---|---|
| `ADR-01` | 2026-12-30 | مشروع موحد Laravel + Inertia.js + React | `ACCEPTED` |
| `ADR-02` | 2026-12-30 | سجل مالي إضافي فقط مع مسارات عكس | `ACCEPTED` |
| `ADR-03` | 2026-12-30 | توسيع `fund_bucket` إلى 3 أوعية + `is_internal_transfer` لمنع مضاعفة النقد | `AMENDED` |
| `ADR-04` | 2026-12-30 | مرتبات إجمالية فقط (بدون HR أو رواتب فردية) | `ACCEPTED` |
| `ADR-05` | 2026-12-30 | قيم كفالة ومخصصات مؤرخة بسريان | `ACCEPTED` |
| `ADR-06` | 2027-01-01 | نموذج حسابات الكفلاء ذو الخطوتين (`receipts` للإيداع + `sponsorship_allocations` للتخصيص + `sponsor_account_transactions`) | `ACCEPTED` |
| `ADR-07` | 2027-01-01 | إعادة استخدام `receipt_items` لبنود التخصيص (`receipt_id` nullable + `allocation_id` + `sponsor_id`) لحماية توافق Phase 04 | `ACCEPTED` |
| `ADR-08` | 2027-01-01 | كافل نشط واحد فقط لكل يتيم وإلغاء الإيقاف/الاستئناف و`sponsorships.override` | `ACCEPTED` |
| `ADR-09` | 2027-01-01 | عكس وفق قاعدة فك التخصيص أولاً بصلاحيتين مستقلتين (`allocations.reverse`, `receipts.reverse`) | `ACCEPTED` |
