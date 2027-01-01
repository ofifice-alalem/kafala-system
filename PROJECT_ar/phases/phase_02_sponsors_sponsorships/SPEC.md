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

## 8. تعديل تصحيحي بعد الإغلاق (`AMENDMENT-2027-01` — **مكتمل ومُحقَّق**)

> **الحالة:** `DONE — VERIFIED` (الالتزامات: `27e02ff` [`P2-CORR-1`]، `eb7c2f6` [`P2-CORR-2`]، `ff631b8` [`P2-CORR-3`]؛ تحقق الشرط المسبق لبدء `phase_03_collections_receipts`).  
> يُحفظ السجل التاريخي لإغلاق المرحلة 02 كما هو في `PROJECT/phases/phase_02_sponsors_sponsorships/SPEC.md` (`52720ff`, `14bb9d1`, `cc01f8b` + إصلاحات `8fc91ef`).

### التعديلات الإلزامية قبل المرحلة 03
1. **كافل نشط واحد فقط لكل يتيم (`BR-05`):** رفض أي كفالة جديدة ما دامت هناك كفالة نشطة أخرى. **إزالة `sponsorships.override`** بالكامل من الصلاحيات والسياسات والخدمات والواجهة؛ إبقاء `overlap_override_by` كعمود تاريخي مهمل لا يُكتب فيه مستقبلاً. إضافة قيد `UNIQUE (orphan_id, active_sponsorship_key)`.
2. **إلغاء الإيقاف والاستئناف (`BR-06`):** حالات الكفالة هي **`active` و`ended` فقط**؛ حذف مسارات وطلبات وأزرار واختبارات `pause`/`resume`. أولوية اشتقاق `orphans.sponsorship_status`: **`active ('sponsored') > ended ('ended') > 'unsponsored'`**.
3. **أول شهر فوترة صريح (`BR-07`):** إضافة `start_billing_year` و`start_billing_month` (`1..12`) على `sponsorships` بترحيل لاحق لفصل تاريخ إنشاء الكفالة عن أول شهر فوترة كامل.

- [x] **P2-CORR-1 (ترحيل لاحق آمن على MariaDB `10.11.14` وSQLite `3.43.2` — `R-CRIT-1`, `R-MAJ-3`, `R-MIN-1`):**
  - **ضبط معاملة الترحيل (`R-CRIT-1`):** تعيين **`public $withinTransaction = false;`** في فئة الترحيل لأن SQLite يتجاهل `PRAGMA foreign_keys = OFF` داخل المعاملات النشطة.
  - **فحص مسبق إلزامي قبل التغيير:** إيقاف الترحيل بأمان مع سرد المعرّفات المتعارضة عند وجود أي مما يلي: (أ) `sponsorships.status = 'paused'`، (ب) `orphans.sponsorship_status = 'paused'`، (ج) يتيم لديه أكثر من صف `sponsorships.status = 'active'`. **لا يُخلط** مع `orphans.benefit_status = 'paused'` (مجال مستقل يُحفظ دون مساس)، ولا يُستنتج `start_billing_year`/`start_billing_month` تلقائياً من `start_date` (يبقى السجل القديم `id = 1` بقيمة `NULL` حتى يُستكمل إدارياً عبر `R-MAJ-2`).
  - إضافة `active_sponsorship_key` (`UNIQUE (orphan_id, active_sponsorship_key)`)، وتقليص `sponsorships.status` إلى `('active','ended')` و`orphans.sponsorship_status` إلى `('sponsored','unsponsored','ended')`، وإضافة `start_billing_year` و`start_billing_month` (`NULLABLE`) مع **قيد اكتمال الزوج (`R-MAJ-3`)** على MariaDB وSQLite: `((start_billing_year IS NULL AND start_billing_month IS NULL) OR (start_billing_year IS NOT NULL AND start_billing_year >= 2000 AND start_billing_month BETWEEN 1 AND 12))`.
  - **إعادة بناء آمنة على SQLite (`R-CRIT-1`):** التحقق من `DB::transactionLevel() === 0` ← تنفيذ `PRAGMA foreign_keys = OFF` **خارج** المعاملة ← تنفيذ إعادة بناء `sponsorships` و`orphans` والنسخ والتبديل وإعادة الفهارس والمحفزات داخل `DB::transaction(...)` ← استعادة `PRAGMA foreign_keys = ON` داخل كتلة `finally` دائماً ← تنفيذ `PRAGMA foreign_key_check` ورمي استثناء صريح عند أي مخالفة.
  - **خطة `down()` الآمنة (`R-MIN-1`):** نفس نمط `$withinTransaction = false` مع `PRAGMA foreign_keys` خارج المعاملة، والإيقاف الآمن إذا كان إسقاط `start_billing_year`/`start_billing_month` سيفقد قيماً غير `NULL` مسجّلة.
- [x] **P2-CORR-2 (المنطق الخلفي، المنطقة الزمنية، استكمال السجل القديم، `D1`/`D4` والصلاحيات — `R-MAJ-1`, `R-MAJ-2`, `R-MAJ-4`):**
  - **المنطقة الزمنية التجارية (`R-MAJ-1`, `M-4`):** الإبقاء على `'timezone' => 'UTC'` في `config/app.php`، وإضافة `'business_timezone' => env('APP_TIMEZONE', 'Africa/Tripoli')` مع `APP_TIMEZONE=Africa/Tripoli` في `.env.example`، وتوحيد قراءتها والتحقق منها عبر مساعد مركزي (`App\Support\BusinessTimezone`) يتحقق بـ `new \DateTimeZone(...)` ويرمي استثناءً صريحاً عند القيمة غير الصالحة (وتجاهل توقيت المتصفح). يبقى `AlertGenerationService::generate()` خارج نطاق `P2-CORR-2`.
  - **إزالة `sponsorships.override` و`pause`/`resume` وقيد الكفالة النشطة الواحدة (`M-3`, `m-2`):** إزالة `rangesOverlap()` بالكامل ورفض **أي** كفالة `active` قائمة لليتيم بـ `409 Conflict` بصرف النظر عن التواريخ؛ التقاط `QueryException` **خارج** `DB::transaction()` لمخالفة `sponsorships_one_active_per_orphan` فقط (`1062` MariaDB / `19|2067` SQLite مع مطابقة القيد/الأعمدة) وتحويلها إلى `409` بعد التراجع النظيف مع إعادة رمي أي استثناء آخر؛ وتضمين `start_billing_year`/`start_billing_month` في تدقيق `sponsorship.created` وحذف `sponsorship.created_with_override` و`overlapping_sponsorship_ids` و`overlap_override_by`.
  - **`D1` و`D4` (`R-MAJ-4`, `M-1`, `m-1`):** التحقق عند إنشاء الكفالة من `benefit_start_date` ومن آخر شهر نشط في `receipt_items` (`WHERE orphan_id = ? AND is_active = 1 ORDER BY billing_year DESC, billing_month DESC LIMIT 1`)؛ وتقييم **كلٍّ من** عمر اليتيم (بدلاً من `$orphan->age` مع رفض العمر السالب إذا كان `YYYY-MM-01 < birth_date` والإبقاء على شرط الشمول `min_age_years <= age <= max_age_years` دون تغيير في `P2-CORR-2`) وفترة سريان التسعيرة المعتمدة (بدلاً من `start_date`) في **`YYYY-MM-01`** كـ **لقطة إنشاء العقد فقط** بينما يعيد `Phase 03 S3` تقييم العمر والسعر مستقلاً لكل شهر فوترة.
  - **استكمال أول شهر فوترة للسجلات القديمة (`R-MAJ-2`, `M-2`):** مسار **`PATCH /sponsorships/{sponsorship}/first-billing-month`** بصلاحية `sponsorships.update`، يعمل لأي سجل قديم (`active` أو `ended`) عندما يكون الحقلان `NULL` فقط (يرفض المكتمل مسبقاً بـ **`HTTP 409 Conflict`** بثبات تام ولا يعدّل `age_bracket_id` أو `sponsorship_rate_id` أو `status`)، تحت قفل ذرّي (`orphans` ثم `sponsorships`)، مع فحص `D1` و`receipt_items` (`is_active = 1`) للجهتين (`sponsorship_id != $locked->id` أن يكون `>` آخر شهر سابق، و`sponsorship_id = $locked->id` أن يكون `<=` أقدم شهر مخصص لنفس العقد، ورفض التعارض التاريخي بـ `422`)، وتسجيل حدث **`sponsorship.first_billing_month_completed`** في `audit_logs`.
- [x] **P2-CORR-3 (الواجهة والاختبارات الشاملة — `R-MIN-2`):** إزالة واجهة الإيقاف/الاستئناف والتجاوز، إضافة حقول أول شهر فوترة، عرض `NULL` القديم بعبارة **`"غير محدد (سجل قديم — يتطلب استكمالاً)"`** مع إتاحة زر الاستكمال للمخولين فقط، وتغطية اختبارات SQLite `3.43.2` وMariaDB `10.11.14` والمنطقة الزمنية `Africa/Tripoli` واستكمال السجل القديم و**اختبار استقلالية `orphans.benefit_status = 'paused'` (`R-MIN-2`)**.

### سجل إغلاق وتحقق `AMENDMENT-2027-01`
- **بوابة المرحلة 03:** **متحققة** — اكتملت الشرائح `P2-CORR-1` (`27e02ff`) و`P2-CORR-2` (`eb7c2f6`) و`P2-CORR-3` (`ff631b8`) واجتازت المراجعات المستقلة (`PASS WITH MINOR NOTES`؛ `0 Critical / 0 Major`).
- **أدلة التحقق النهائية (على `ff631b8`):** `php artisan test` (**`94/94 passed`**, `1154 assertions`)، `npm run typecheck` (`0 errors`)، `npm test -- --run` (`12/12` ملفات، `33/33 passed`)، `npm run build` (نجح مع تحذير الحجم التراكمي المعتاد)، تدقيق ألوان HEX الخام (`NO_RAW_HEX`).
- **الملاحظات المقبولة والقيود:** ملاحظة `P2-CORR-3` الفرعية `m-1` (عدم محاكاة `QueryException` غير متعلق بالقيد الفريد في اختبار منفصل)، وبقاء قيود اختبارات المتصفح E2E والتزامن متعدد العمليات على MariaDB كما هي موثّقة في إغلاق المرحلة 02.
