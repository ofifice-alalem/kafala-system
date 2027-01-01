# ROADMAP.md — خارطة مراحل التنفيذ *(نسخة عربية متزامنة)*

نظرة موحّدة على جميع مراحل الإصدار الأول واعتمادياتها وحالتها. **لا تبدأ أي مرحلة قبل اعتماد `SPEC.md` بحالة `APPROVED`.**

## المراحل

| المرحلة | المجلد | الهدف | الجداول المضافة / المعدّلة | تعتمد على | الحالة |
|---|---|---|---|---|---|
| Phase 00 | `phases/phase_00_foundation/` | تأسيس Laravel + Inertia.js + React، **ترحيل الجداول الـ 25 الأساسية**، واجهة MIRAGE، مصادقة الجلسات، الصلاحيات، سجل التدقيق، الإعدادات | **25 جدولاً أساسياً** (+ البذور الأساسية) | — | `DONE` |
| Phase 01 | `phases/phase_01_families_orphans/` | الأسر، الأيتام المستقلين، المسؤولين التاريخيين، البحث، وإنهاء الاستفادة | `families`, `orphans`, `guardians` (+ ترحيل `S7`) | `phase_00` | `DONE` |
| Phase 02 | `phases/phase_02_sponsors_sponsorships/` | الكفلاء، الفئات العمرية، القيم السارية، الكفالات، وتنبيهات الأعمار *(+ **التعديل التصحيحي `AMENDMENT-2027-01` — مكتمل ومُحقَّق**: كافل نشط واحد فقط، إلغاء الإيقاف/الاستئناف و`sponsorships.override`، أول شهر فوترة، المنطقة الزمنية التجارية، واستكمال السجلات القديمة)* | `age_brackets`, `sponsorship_rates`, `sponsors`, `sponsorships`, `alerts` *(+ ترحيل `2027_01_01_000001`)* | `phase_01` | `DONE` *(`AMENDMENT-2027-01` مُحقَّق)* |
| Phase 03 | `phases/phase_03_collections_receipts/` | حسابات الكفلاء المستقلة ودفتر الأستاذ، الإيداعات وإيصالات القبض، التخصيص الصريح بالأشهر والأسعار التاريخية، العكس الآمن (فك التخصيص أولاً)، التصرف بالرصيد المتبقي (`refund`/`donation`/`pending`)، والخزينة ثلاثية الأوعية | تعديلات لاحقة على `receipts`, `receipt_items`, `treasury_transactions` + جداول جديدة: `sponsor_account_transactions`, `sponsorship_allocations`, `sponsor_balance_dispositions` | `phase_02` + `AMENDMENT-2027-01` | `DONE` *(مغلقة `2027-01-01`، `872d748`، شاملةً `AMENDMENT-2027-02`)* |
| Phase 04 | `phases/phase_04_entitlements_disbursements/` | عرض الاستحقاقات المخصصة والمسلّمة والرصيد المقيّد، الصرف للمسؤول المعتمد، إيصال التوقيع/البصمة، المرفقات الخاصة، والعكس | `disbursements`, `disbursement_items`, `attachments` | `phase_03` | `DRAFT` |
| Phase 05 | `phases/phase_05_expenses_treasury/` | بنود الجمعية، المخصصات الشهرية، المصروفات والمرتبات الإجمالية، التجاوزات، وعزل الخزنة ثلاثية الأوعية والفائض | `expense_categories`, `expense_category_allocations`, `association_expenses` | `phase_03` | `DRAFT` |
| Phase 06 | `phases/phase_06_in_kind_aid/` | أنواع وصرف المساعدات العينية للأسرة أو اليتيم (بدون مخازن) | `in_kind_aid_types`, `in_kind_aid_disbursements` | `phase_01` | `DRAFT` |
| Phase 07 | `phases/phase_07_dashboards_reports/` | لوحة الإدارة، التقارير (شاملة حسابات الكفلاء والتخصيصات والأشهر غير المغطاة)، الطباعة، وتصدير PDF/Excel بصلاحيات وتدقيق | — (طبقة قراءة وتقارير) | `phase_04`, `phase_05`, `phase_06` | `DRAFT` |

> **استراتيجية الترحيلات:** رُحِّلت الجداول الـ 25 الأساسية في `phase_00`. **لا تُعدَّل أو يُعاد إنشاء الترحيلات التاريخية أبداً**؛ كل تغيير بنيوي يتم عبر **ترحيلات لاحقة فقط (`Forward Migrations`)**.

> **شرط بدء المرحلة الثالثة:** اكتملت ومُرجِعت جميع شرائح التعديل التصحيحي للمرحلة الثانية **`AMENDMENT-2027-01`** (`P2-CORR-1`..`P2-CORR-3` على `ff631b8`)، وأصبحت `phase_03` غير محجوبة لاعتماد المواصفة وبدء التنفيذ.

## سجل التغييرات (`Change Log`)

- `2026-12-30` — إنشاء خارطة الطريق الأولية من الوثيقة المرجعية الشاملة.
- `2026-12-31` — إغلاق `phase_00_foundation` بحالة `DONE` (`S1`–`S7`, `AC1`–`AC5`) واعتماد `phase_01_families_orphans`.
- `2026-12-31` — تنفيذ `S7` لنقل `orphan_type` إلى `families` وإغلاق `phase_01_families_orphans` بحالة `DONE` (`4fc6739`, `7d2a24b`).
- `2026-12-31` — اعتماد مواصفة `phase_02_sponsors_sponsorships` (`085d2d8`).
- `2027-01-01` — إغلاق `phase_02_sponsors_sponsorships` بحالة `DONE` (`14bb9d1`, `52720ff`).
- `2027-01-01` — التزام إصلاحات المراجعة `8fc91ef` (إزالة `float` من `SponsorshipRateService`، تحميل الشرائح خارج الحلقة في `AlertGenerationService`، وإصلاحات المرحلتين 00/01 — `84/84` PHPUnit و`33/33` Vitest).
- `2027-01-01` — التعديل الرسمي لنموذج العمل (`AMENDMENT-2027-01`, `32e008c`) وجلسة التصحيح التوثيقي (`RECOVERY`): إضافة حجز الرصيد المعلّق (`C-1`)، و`transfer_group_id` للخزينة (`C-2`)، وقيود الملكية والتطابق والمزامنة العربية الكاملة؛ `phase_03` بحالة `DRAFT` بانتظار المراجعة المستقلة والاعتماد.
- `2027-01-01` — جلسة `RECOVERY` توثيقية لاعتماد سياسات `M-4` (`D1`–`D4`: حد `benefit_start_date`، حظر تخصيص الأشهر المستقبلية، حالة `'sponsored'` الفورية، وتقييم العمر في `YYYY-MM-01`) وحسم `NM-1` (انتقال `disposition_type` من `'pending'` إلى `'refund'` أو `'donation'` عند التنفيذ). بقيت `phase_03` بحالة `DRAFT` بانتظار الاعتماد وإتمام `AMENDMENT-2027-01`.
- `2027-01-01` — **إغلاق `AMENDMENT-2027-01` (`DONE — VERIFIED`):** اكتمال ومراجعة `P2-CORR-1` (`27e02ff`) و`P2-CORR-2` (`eb7c2f6`) و`P2-CORR-3` (`ff631b8`) بنجاح (`94/94` PHPUnit / `1154 assertions`، `0` أخطاء TypeScript، `12/12` / `33/33` Vitest، نجاح `npm run build`، `NO_RAW_HEX`). بقيت `phase_03` بحالة `DRAFT` وأصبحت غير محجوبة للاعتماد والبدء.
- `2027-01-01` — **إغلاق `phase_03_collections_receipts` (`DONE — VERIFIED`، `872d748`):** اكتمال ومراجعة `S1` (`313af5c`+`ba852b5`) و`S2` (`40aca01`) و`S3` (`682e270`) و`S4` (`08d4e36`) و`S5` (`e32f27b`) و`S6` (`a03b52f`, `d3c9bd2`, `872d748`) و`AMENDMENT-2027-02` (`AM2-S1`–`AM2-S3`، `a13e2b0`–`4a9dbf9`, `872d748`). الحكم: **`PASS WITH MINOR NOTES`** (`0 Critical / 0 Major / 1 Minor [m-2 قيد مقبول لـ v1]`). الأدلة: `121/121` PHPUnit (`1596 تأكيداً`)، `0` أخطاء TypeScript، `15/15` / `39/39` Vitest، نجاح `npm run build`، `NO_RAW_HEX`، `0` مسارات `DELETE` للمرحلة 03، وترحيل MariaDB `[7] Ran`. أصبح شرط بدء المرحلة 04 **متحققاً**.
- `2027-01-01` — **فتح `AMENDMENT-2027-02` (مسودة، توثيق فقط):** اعتماد المالك لتخصيص الأشهر المستقبلية (بلا حد، يحلّ محل `D2`)، ونقص الارتفاع (غير مغطى حتى التكميل؛ مؤشر تشغيلي)، وفائض الانخفاض (يبقى لليتيم صدقة). إضافة تصميم `receipt_items.line_kind`/`base_item_id` وشرائح `AM2-S1`–`AM2-S3` (لم تبدأ). لا تُغلق المرحلة 03 قبل التحقق منها. انظر SPEC المرحلة 03 §9.
