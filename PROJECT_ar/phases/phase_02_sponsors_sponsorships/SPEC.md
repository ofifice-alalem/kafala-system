# SPEC.md — المرحلة 02: الكفلاء والفئات العمرية والقيم السارية والكفالات

- **المرحلة:** `phase_02_sponsors_sponsorships`
- **الحالة:** `DRAFT`

## 1. الهدف والنطاق
- **الهدف:** بناء ملفات الكفلاء المستقلة، الفئات العمرية وقيم الكفالة المؤرخة بسريان (مع توزيع اليتيم/الجمعية)، إدارة الكفالات ومنع التداخل، وتنبيهات الانتقال العمري.
- **داخل النطاق:** `age_brackets`, `sponsorship_rates`, `sponsorship_rate_items`, `sponsors`, `sponsorships`, `alerts`، وعرض الخطوط الزمنية (`AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`).
- **خارج النطاق:** القبض، الصرف، المصروفات، والخزنة.

## 2. المتطلبات
- **R1:** ملفات كفلاء مستقلة بمعرف `sponsor_code` ثابت، وتدعم `sponsor_type` (`فرد`/`مؤسسة`/`مجموعة`) و`national_id` و`secondary_phone`، مع دعم `sponsorship_type` (`خاصة`/`عامة`) و`duration_label` لكفالة عدة أيتام.
- **R2:** تعديل القيمة ينشئ نسخة جديدة مؤرخة بسريان دون تعديل الماضي (`BR-09`).
- **R3:** منع الكفالات المتداخلة (`409`) إلا باعتماد استثنائي موثق (`BR-05`).
- **R4:** إيقاف/إنهاء الكفالة يحفظ الفجوات التاريخية؛ والكافل الجديد ينشئ كفالة جديدة (`BR-06`).
- **R5:** تنبيهات استباقية عند الاقتراب من انتقال عمري أو سن الانتهاء (`BR-10`, `BR-11`).

## 3. الاعتماديات
- **مراحل سابقة:** `phase_01_families_orphans` (`DONE`).
- **ملفات مرجعية:** `BUSINESS_RULES.md` (`BR-01`–`BR-06`, `BR-09`–`BR-11`), `DATABASE.md` (4–5، 7، 13–14، 22).

## 4. حدود التغيير
- **مسموح تعديله:** `app/`, `database/`, `routes/web.php`, `tests/Feature/`, `resources/js/` الخاصة بالكفلاء والفئات والكفالات والتنبيهات.
- **ممنوع تعديله:** منطق الأسر/المسؤولين، `FRAMEWORK/`, `DESIGN_SYSTEM/`.

## 5. الأثر التقني
- **الجداول:** `age_brackets`, `sponsorship_rates`, `sponsors`, `sponsorships`, `alerts`.
- **المسارات:** `/sponsors`, `/age-brackets`, `/sponsorship-rates`, `/sponsorships`, `/sponsorships/{sponsorship}/pause`, `/sponsorships/{sponsorship}/end`, `/alerts`.

## 6. معايير القبول
- [ ] **AC1 (R1):** الكافل الواحد يكفل يتيمين أو أكثر بعقود منفصلة.
- [ ] **AC2 (R2):** رفض أي قيمة لا تحقق `orphan_share + association_share = total_amount`.
- [ ] **AC3 (R3):** التداخل يرفض بـ `409` بدون اعتماد استثنائي، وينجح بتوثيق `overlap_override_by` للمخول؛ مع قفل سجل اليتيم (`lockForUpdate()`) داخل `DB::transaction()` لمنع التزامن.
- [ ] **AC4 (R4):** إيقاف كفالة وإنشاء أخرى يحفظ السجلين والفجوة.
- [ ] **AC5 (R5):** توليد التنبيهات بدون تكرار التنبيهات المفتوحة.

## 7. الاختبارات المطلوبة
- اختبارات Feature لتوزيع القيمة، عدم الأثر الرجعي، منع التداخل، حفظ الفجوات، ومنع تكرار التنبيهات.

---

## 8. تعديل تصحيحي بعد الإغلاق (`AMENDMENT-2027-01` — **بانتظار التنفيذ**)

> **الحالة:** `DOCUMENTED — PENDING IMPLEMENTATION` (شرط مسبق قبل بدء `phase_03_collections_receipts`).  
> يُحفظ السجل التاريخي لإغلاق المرحلة 02 كما هو في `PROJECT/phases/phase_02_sponsors_sponsorships/SPEC.md` (`52720ff`, `14bb9d1`, `cc01f8b` + إصلاحات `8fc91ef`).

### التعديلات الإلزامية قبل المرحلة 03
1. **كافل نشط واحد فقط لكل يتيم (`BR-05`):** رفض أي كفالة جديدة ما دامت هناك كفالة نشطة أخرى. **إزالة `sponsorships.override`** بالكامل من الصلاحيات والسياسات والخدمات والواجهة؛ إبقاء `overlap_override_by` كعمود تاريخي مهمل لا يُكتب فيه مستقبلاً. إضافة قيد `UNIQUE (orphan_id, active_sponsorship_key)`.
2. **إلغاء الإيقاف والاستئناف (`BR-06`):** حالات الكفالة هي **`active` و`ended` فقط**؛ حذف مسارات وطلبات وأزرار واختبارات `pause`/`resume`. أولوية اشتقاق `orphans.sponsorship_status`: **`active ('sponsored') > ended ('ended') > 'unsponsored'`**.
3. **أول شهر فوترة صريح (`BR-07`):** إضافة `start_billing_year` و`start_billing_month` (`1..12`) على `sponsorships` بترحيل لاحق لفصل تاريخ إنشاء الكفالة عن أول شهر فوترة كامل.

- [ ] **P2-CORR-1 (ترحيل لاحق آمن على MariaDB وSQLite):**
  - **فحص مسبق إلزامي قبل التغيير:** إيقاف الترحيل بأمان مع سرد المعرّفات المتعارضة عند وجود أي مما يلي: (أ) `sponsorships.status = 'paused'`، (ب) `orphans.sponsorship_status = 'paused'`، (ج) يتيم لديه أكثر من صف `sponsorships.status = 'active'`. **يُمنع** التعديل الصامت للبيانات التاريخية؛ تتطلب معالجة إدارية صريحة قبل إعادة التشغيل.
  - إضافة `active_sponsorship_key` (`UNIQUE (orphan_id, active_sponsorship_key)`)، وتقليص `sponsorships.status` إلى `('active','ended')` و`orphans.sponsorship_status` إلى `('sponsored','unsponsored','ended')` *(مع إبقاء `orphans.benefit_status` مستقلاً دون مساس)*، وإضافة `start_billing_year` و`start_billing_month` (`1..12`؛ الحد الأدنى هو شهر `orphans.benefit_start_date` ولا يقيّده `sponsorships.start_date` وفق `D1`).
  - دلالة الحالة المشتقة (`D3`): تصبح `orphans.sponsorship_status = 'sponsored'` **فوراً** عند إنشاء كفالة نشطة حتى لو كان أول شهر فوترة في المستقبل.
  - **إعادة بناء آمنة على SQLite:** تنفيذ إعادة بناء للجدول داخل معاملة (`PRAGMA foreign_keys = OFF` ← إعادة إنشاء الجدول بالقيود المقلّصة والأعمدة الجديدة ← نسخ كافة البيانات ← تبديل الجدول ← إعادة إنشاء الفهارس وقيود `UNIQUE` والمفاتيح الأجنبية ← `PRAGMA foreign_keys = ON` ← التحقق من خلو `PRAGMA foreign_key_check`).
- [ ] **P2-CORR-2:** تحديث الخدمات والسياسات وإزالة `sponsorships.override` و`pause`/`resume`.
- [ ] **P2-CORR-3:** تحديث الواجهة والاختبارات والتحقق من النجاح الكامل قبل بدء `phase_03`.
