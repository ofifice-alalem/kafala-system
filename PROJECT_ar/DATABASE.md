# DATABASE.md — مخطط قاعدة البيانات الكامل (25 جدولاً أساسياً + 3 جداول للمرحلة 03 = 28 جدولاً) *(نسخة عربية متزامنة)*

## فلسفة التصميم

مخطط علائقي معاملاتي (MySQL / MariaDB InnoDB) مصمم لمنظومة كفالة الأيتام وفق المبادئ التالية:
- **ترتيب طوبولوجي صارم (`1`–`25` أساسية مُرحّلة في `phase_00`، بالإضافة إلى `26`–`28` تُنشأ بترحيلات لاحقة في المرحلة 03):** لا تُعدَّل الترحيلات التاريخية ولا يُعاد إنشاء أي جدول قائم أبداً؛ جميع التعديلات عبر **ترحيلات لاحقة (`Forward Migrations`) فقط**.
- **حفظ التاريخ ومنع الحذف الصامت:** لا يُحذف أي ملف أو مسؤول أو كفالة أو حركة حساب كافل أو تخصيص أو قرار تصرف أو عملية مالية معتمدة؛ التصحيح يتم عبر عمليات عكس مرتبطة محمية بقيود `UNIQUE` على مستوى قاعدة البيانات.
- **فصل مالي ثلاثي صارم:** تمييز دقيق بين **رصيد الكافل غير المخصص** (`sponsor_unallocated` مقسّماً إلى `ledger_balance`, `pending_reserved`, `available_to_spend`)، و**استحقاق اليتيم المخصص** (`orphan_restricted` مسلّم مقابل غير مسلّم)، و**النقد الفعلي في الخزنة** (`sponsor_unallocated + orphan_restricted + association_general`).
- **توزيع معياري لحصة الجمعية:** جدول **`sponsorship_rate_items`** يربط كل نسخة سعرية بجدول البنود `expense_categories` مباشرة (المرحلة 05).
- **دقة عشرية:** جميع المبالغ `DECIMAL(12, 2)`، والحسابات بـ BCMath النصي فقط (صفر `float`)، والفترات المالية أرقام صحيحة `(billing_year, billing_month)`.
- **بدون موارد بشرية:** المرتبات تُسجَّل كدفعات إجمالية شهرية تحت بندها فقط.

---

## فهرس الجداول: 28 جدولاً (25 أساسياً + 3 جداول لاحقة بالمرحلة 03)

```text
 1. roles
 2. users
 3. payment_methods
 4. age_brackets
 5. sponsorship_rates               (عُدّل بترحيل لاحق 2026_12_31_000002 في المرحلة 02)
 6. expense_categories
 7. sponsorship_rate_items
 8. expense_category_allocations
 9. in_kind_aid_types
10. families                        (عُدّل بترحيل لاحق 2026_12_31_000001 لنقل orphan_type)
11. orphans                         (تعديل لاحق منتظر: إزالة 'paused' من sponsorship_status)
12. guardians
13. sponsors
14. sponsorships                    (تعديل لاحق منتظر: active_sponsorship_key UNIQUE، إزالة 'paused'، start_billing_year/month)
15. receipts                        (تعديل لاحق بالمرحلة 03: حصص nullable، UNIQUE reversed_receipt_id، CHECK > 0)
16. receipt_items                   (تعديل لاحق بالمرحلة 03: receipt_id nullable، إضافة allocation_id وsponsor_id، قيد XOR، إعادة بناء SQLite الآمنة)
17. disbursements
18. disbursement_items              (المفتاح الأجنبي receipt_item_id -> receipt_items.id محفوظ للمرحلة 04)
19. association_expenses
20. treasury_transactions           (تعديل لاحق بالمرحلة 03: 3 أوعية، is_internal_transfer، transfer_group_id، reversed_transfer_group_id، UNIQUE للأطراف، payment_method_id nullable)
21. in_kind_aid_disbursements
22. alerts                          (عُدّل بترحيل لاحق 2026_12_31_000003 في المرحلة 02)
23. attachments
24. audit_logs
25. system_settings
26. sponsor_account_transactions    (جديد — المرحلة 03 S1: دفتر أستاذ إضافي فقط لحساب الكافل)
27. sponsorship_allocations         (جديد — المرحلة 03 S1: رأس عملية التخصيص الداخلي)
28. sponsor_balance_dispositions    (جديد — المرحلة 03 S1: قرارات الرصيد المتبقي refund/donation/pending مع الحجز)
```

---

## الجداول بالتفصيل

---

### 1. `roles`

**الوظيفة:** يخزّن تعريف أدوار النظام وقائمة الصلاحيات المسموحة لكل دور، بحيث تتحقق Policies في Laravel من صلاحية كل مستخدم على جهة الخادم قبل تنفيذ أي إجراء.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف الدور |
| `code` | `VARCHAR(60)` | UNIQUE, NOT NULL | الرمز الثابت (`system_admin`, `cashier`, `disbursement_officer`...) |
| `name` | `VARCHAR(120)` | NOT NULL | الاسم المعروض |
| `description` | `VARCHAR(255)` | NULLABLE | ملخص مهام الدور |
| `permissions` | `JSON` | NOT NULL | الصلاحيات المسموحة (`view`, `create`, `update`, `approve`, `reverse`, `print`, `export`) |
| `is_system` | `BOOLEAN` | DEFAULT `false` | يحمي الأدوار الأساسية من الحذف بالخطأ |
| `created_at` / `updated_at` | `TIMESTAMP` | — | تواريخ الإنشاء والتحديث |

**العلاقات:**
- `roles (1)` ← `users (N)` عبر `users.role_id` (`RESTRICT`).

---

### 2. `users`

**الوظيفة:** حسابات دخول الموظفين والإدارة. كل عملية تشغيلية أو مالية أو تدقيقية ترتبط بالمستخدم الذي أنشأها أو اعتمدها أو عكسها.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف المستخدم |
| `role_id` | `BIGINT UNSIGNED` | FK → `roles.id`, RESTRICT | الدور المسند |
| `name` | `VARCHAR(255)` | NOT NULL | الاسم الكامل |
| `username` | `VARCHAR(100)` | UNIQUE, NULLABLE | اسم دخول اختياري |
| `email` | `VARCHAR(255)` | UNIQUE, NOT NULL | البريد الإلكتروني |
| `password` | `VARCHAR(255)` | NOT NULL | كلمة المرور المجزّأة |
| `phone` | `VARCHAR(30)` | NULLABLE | رقم الهاتف |
| `is_active` | `BOOLEAN` | DEFAULT `true` | حالة الحساب (نشط/موقوف) |
| `last_login_at` | `TIMESTAMP` | NULLABLE | آخر دخول ناجح |
| `remember_token` | `VARCHAR(100)` | NULLABLE | رمز تذكر الجلسة |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `users (N)` → `roles (1)` عبر `role_id`.
- `users (1)` ← `sponsorship_rates (N)`, `expense_category_allocations (N)`, `sponsorships (N)`, `receipts (N)`, `disbursements (N)`, `association_expenses (N)`, `treasury_transactions (N)`, `in_kind_aid_disbursements (N)`, `attachments (N)`, `audit_logs (N)`, `system_settings (N)`.

---

### 3. `payment_methods`

**الوظيفة:** قائمة وسائل الدفع المعتمدة (نقدي، تحويل بنكي، شيك...)، وتسمح بإضافة وسائل جديدة أو تعطيل القديمة دون تعديل الكود.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف الوسيلة |
| `name` | `VARCHAR(80)` | UNIQUE, NOT NULL | اسم وسيلة الدفع |
| `is_active` | `BOOLEAN` | DEFAULT `true` | متاحة للاستخدام الجديد |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `payment_methods (1)` ← `receipts (N)`, `disbursements (N)`, `association_expenses (N)`, `treasury_transactions (N)`.

---

### 4. `age_brackets`

**الوظيفة:** يعرّف الفئات العمرية المعتمدة (مثل `0–6`، `6–12`، `12–18`). تتحكم هذه الفئات في قيمة الكفالة المطبقة، وموعد التنبيه المسبق قبل الانتقال، وقاعدة انتهاء الكفالة (مثل الأولاد عند سن 18 مقابل استمرار البنات حسب السياسة).

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف الفئة |
| `name` | `VARCHAR(100)` | NOT NULL | اسم الفئة |
| `min_age_years` | `TINYINT UNSIGNED` | NOT NULL | الحد الأدنى للعمر |
| `max_age_years` | `TINYINT UNSIGNED` | NULLABLE | الحد الأعلى (`NULL` = مفتوح) |
| `gender_scope` | `ENUM` | DEFAULT `'all'` | `'all'`, `'male'`, `'female'` |
| `ends_sponsorship_at_max` | `BOOLEAN` | DEFAULT `false` | تنبيه انتهاء الكفالة عند بلوغ الحد الأعلى |
| `alert_months_before` | `TINYINT UNSIGNED` | DEFAULT `3` | أشهر التنبيه المسبق |
| `is_active` | `BOOLEAN` | DEFAULT `true` | الحالة |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `age_brackets (1)` ← `sponsorship_rates (N)`, `orphans (N)`, `sponsorships (N)`.

---

### 5. `sponsorship_rates`

**الوظيفة:** يحفظ **نسخ الأسعار المؤرخة** لكل فئة عمرية. **مهم:** حقلا `effective_from` و`effective_to` **ليسا خاصّين بكل يتيم**، بل يؤرّخان تغيّر سعر الفئة العمرية نفسها عبر الزمن، بحيث يرث كل الأيتام داخل الفئة السعر الساري تلقائياً دون المساس بحسابات الأشهر السابقة.

**مثال عملي:**
- فئة `6–12`، النسخة 1: **`145.00`** دينار (من `2026-01-01` إلى `2026-12-31`).
- فئة `6–12`، النسخة 2: **`160.00`** دينار (من `2027-01-01` إلى `NULL` — السارية حالياً).

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف النسخة السعرية |
| `age_bracket_id` | `BIGINT UNSIGNED` | FK → `age_brackets.id`, RESTRICT | الفئة العمرية التي ينطبق عليها السعر |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL | إجمالي الكفالة الشهرية |
| `orphan_share` | `DECIMAL(12,2)` | NOT NULL | صافي حصة اليتيم المقيّدة |
| `association_share` | `DECIMAL(12,2)` | NOT NULL | إجمالي حصة الجمعية (يساوي مجموع `sponsorship_rate_items.amount`) |
| `effective_from` | `DATE` | NOT NULL | تاريخ بدء سريان هذه النسخة |
| `effective_to` | `DATE` | NULLABLE | تاريخ انتهاء سريانها (`NULL` = سارية حالياً) |
| `approved_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المستخدم الذي اعتمد السعر |
| `notes` | `TEXT` | NULLABLE | ملاحظات الاعتماد |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**ثابت إلزامي:** `total_amount = orphan_share + association_share`.

**العلاقات:**
- `sponsorship_rates (N)` → `age_brackets (1)` عبر `age_bracket_id`.
- `sponsorship_rates (N)` → `users (1)` عبر `approved_by`.
- `sponsorship_rates (1)` ← `sponsorship_rate_items (N)` (تفصيل البنود).
- `sponsorship_rates (1)` ← `sponsorships (N)`, `receipt_items (N)`.

---

### 6. `expense_categories`

**الوظيفة:** الدليل الرئيسي لبنود مصروفات الجمعية (إيجار، مرتبات إجمالية، كهرباء ومياه، صيانة، اتصالات...)، مع إمكانية الإضافة والتعديل والتعطيل دون المساس بالماضي.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف البند |
| `code` | `VARCHAR(60)` | UNIQUE, NOT NULL | الرمز البرمجي الثابت |
| `name` | `VARCHAR(120)` | NOT NULL | اسم البند |
| `description` | `VARCHAR(255)` | NULLABLE | وصف البند |
| `is_aggregate_salary` | `BOOLEAN` | DEFAULT `false` | يميّز بند المرتبات الإجمالية (بدون ملفات موظفين فردية) |
| `is_active` | `BOOLEAN` | DEFAULT `true` | الحالة |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `expense_categories (1)` ← `sponsorship_rate_items (N)`, `expense_category_allocations (N)`, `association_expenses (N)`, `alerts (N)`.

---

### 7. `sponsorship_rate_items`

**الوظيفة:** جدول توزيع معياري يربط كل نسخة سعرية في `sponsorship_rates` بالبنود الفعلية في `expense_categories` ومبلغ كل بند. يحل محل حقل JSON السابق حتى تصبح التقارير والاستعلامات دقيقة وسهلة المراجعة.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف السطر |
| `sponsorship_rate_id` | `BIGINT UNSIGNED` | FK → `sponsorship_rates.id`, CASCADE | النسخة السعرية الأب |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT | البند المالي المستفيد |
| `amount` | `DECIMAL(12,2)` | NOT NULL | المبلغ الشهري المخصص لهذا البند من كل كفالة |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**القيود:** `UNIQUE (sponsorship_rate_id, expense_category_id)`
**ثابت إلزامي:** مجموع `amount` لنفس النسخة السعرية = `sponsorship_rates.association_share`.

**العلاقات:**
- `sponsorship_rate_items (N)` → `sponsorship_rates (1)` عبر `sponsorship_rate_id` (`CASCADE`).
- `sponsorship_rate_items (N)` → `expense_categories (1)` عبر `expense_category_id` (`RESTRICT`).

---

### 8. `expense_category_allocations`

**الوظيفة:** يخزّن الميزانية الشهرية المخططة (`المخصص`) لكل بند مصروفات بتاريخ سريان مستقل. يضمن فصل المخطط عن المصروف الفعلي وحماية الأشهر السابقة من التغيير.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT | البند المالي |
| `monthly_amount` | `DECIMAL(12,2)` | NOT NULL | المخصص الشهري المخطط |
| `effective_from` | `DATE` | NOT NULL | بدء السريان |
| `effective_to` | `DATE` | NULLABLE | نهاية السريان (`NULL` = سارٍ) |
| `approved_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المعتمد |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**العلاقات:**
- `expense_category_allocations (N)` → `expense_categories (1)` عبر `expense_category_id`.
- `expense_category_allocations (N)` → `users (1)` عبر `approved_by`.

---

### 9. `in_kind_aid_types`

**الوظيفة:** قائمة أنواع المساعدات العينية (بطانيات، أرز، دقيق، ملابس...) مع وحدة قياس كل نوع.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `name` | `VARCHAR(120)` | UNIQUE, NOT NULL | نوع المساعدة |
| `unit` | `VARCHAR(40)` | NOT NULL | وحدة القياس (قطعة، كيس، صندوق...) |
| `is_active` | `BOOLEAN` | DEFAULT `true` | الحالة |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `in_kind_aid_types (1)` ← `in_kind_aid_disbursements (N)`.

---

### 10. `families`

**الوظيفة:** ملف الأسرة الذي يجمع البيانات المشتركة للإخوة (بيانات الأم، اسم الأب المتوفى، العنوان، الهواتف). يمكن حفظه غير مكتمل واستكماله لاحقاً مع بقاء كل طفل مستقلاً تماماً.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `family_code` | `VARCHAR(40)` | UNIQUE, NOT NULL | معرف الأسرة الثابت |
| `family_book_number` | `VARCHAR(60)` | NULLABLE, INDEX | رقم العائلة / القيد الرسمي (`رقم العائلة`) — يجمع الإخوة عند الاستيراد والبحث |
| `family_name` | `VARCHAR(255)` | NOT NULL | اسم الأسرة |
| `deceased_father_name` | `VARCHAR(255)` | NULLABLE | اسم الأب المتوفى (حقل بحث رئيسي) |
| `father_death_date` | `DATE` | NULLABLE | تاريخ الوفاة |
| `mother_name` | `VARCHAR(255)` | NULLABLE | اسم الأم (`أم اليتيم`) |
| `mother_status` | `VARCHAR(80)` | NULLABLE | حالة الأم |
| `orphan_type` | `ENUM` | DEFAULT `'father_deceased'`, INDEX | `'father_deceased'` (`يتيم الأب`), `'both_parents_deceased'` (`يتيم الأبوين`) — مصدر الحقيقة الوحيد المشترك لأيتام الأسرة (تعديل `S7` بالمرحلة 01) |
| `members_count` | `TINYINT UNSIGNED` | NULLABLE | عدد أفراد الأسرة (`عدد أفراد الأسرة`) |
| `primary_phone` / `secondary_phone` | `VARCHAR(30)` | NULLABLE | أرقام التواصل |
| `area` | `VARCHAR(120)` | NULLABLE | المنطقة |
| `address` | `TEXT` | NULLABLE | العنوان التفصيلي |
| `status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'benefit_ended'` |
| `benefit_ended_at` | `DATE` | NULLABLE | تاريخ انتهاء الاستفادة |
| `benefit_end_reason` | `TEXT` | NULLABLE | سبب الإنهاء |
| `notes` | `TEXT` | NULLABLE | ملاحظات محمية بالصلاحيات |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `families (1)` ← `orphans (N)` عبر `orphans.family_id`.
- `families (1)` ← `in_kind_aid_disbursements (N)`.

---

### 11. `orphans`

**الوظيفة:** قلب المنظومة لجانب المستفيدين. يحمل كل طفل `orphan_code` ثابتاً لا يتغير بتبدل الكافل أو المسؤول أو حالة الكفالة، ويحفظ حالة الاستفادة والفئة العمرية الحالية.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف الداخلي |
| `orphan_code` | `VARCHAR(40)` | UNIQUE, NOT NULL | المعرف الدائم الثابت |
| `legacy_serial` | `INT UNSIGNED` | NULLABLE, INDEX | الرقم التسلسلي القديم في الإكسل (`ر.م`) للمطابقة والاستيراد |
| `family_id` | `BIGINT UNSIGNED` | FK → `families.id`, RESTRICT | الأسرة |
| `current_age_bracket_id` | `BIGINT UNSIGNED` | FK → `age_brackets.id`, RESTRICT, NULLABLE | الفئة العمرية الحالية (cached) |
| `full_name` | `VARCHAR(255)` | NOT NULL | الاسم الكامل |
| `national_id` | `VARCHAR(60)` | NULLABLE, INDEX | الرقم الوطني (`NULL` للأجنبي أو غير المتوفر) |
| `is_foreign` | `BOOLEAN` | DEFAULT `false` | `true` إذا كان أجنبياً (`أجنبي`) |
| `gender` | `ENUM` | NOT NULL | `'male'`, `'female'` |
| `birth_date` | `DATE` | NOT NULL | تاريخ الميلاد (العمر يُحسب ديناميكياً ولا يُخزَّن ثابتاً) |
| `birth_order` | `TINYINT UNSIGNED` | NULLABLE | ترتيب اليتيم في الأسرة (`ترتيبه`) |
| `benefit_status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'paused'`, `'terminated'` *(حالة استفادة اليتيم من المرحلة 01 — مستقلة تماماً عن دورة حياة الكفالة؛ إيقاف/استئناف الكفالة ممنوع تماماً وفق `BR-06`)* |
| `benefit_start_date` | `DATE` | NOT NULL | بدء الاستفادة |
| `benefit_end_date` | `DATE` | NULLABLE | نهاية الاستفادة |
| `benefit_end_reason` | `TEXT` | NULLABLE | سبب الإنهاء |
| `sponsorship_status` | `ENUM` | DEFAULT `'unsponsored'` | `'sponsored'`, `'unsponsored'`, `'ended'` *(تعديل لاحق منتظر `AMENDMENT-2027-01`: إزالة `'paused'`)* |
| `exception_notes` | `TEXT` | NULLABLE | استثناء موثق |
| `notes` | `TEXT` | NULLABLE | ملاحظات عامة |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `orphans (N)` → `families (1)` عبر `family_id`.
- `orphans (N)` → `age_brackets (1)` عبر `current_age_bracket_id`.
- `orphans (1)` ← `guardians (N)`, `sponsorships (N)`, `receipt_items (N)`, `disbursements (N)`, `in_kind_aid_disbursements (N)`, `alerts (N)`.

---

### 12. `guardians`

**الوظيفة:** يحتفظ بسلسلة المسؤولين الحاليين والسابقين عن اليتيم (الأم، العم، الجدة...). عند تغير المسؤول لا يُحذف السابق، بل يُغلق تاريخه ليظهر دوماً في سجل المراجعة وتبقى إيصالات الصرف المستقبلية باسم المسؤول الحالي.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | اليتيم |
| `full_name` | `VARCHAR(255)` | NOT NULL | اسم المسؤول |
| `relationship` | `VARCHAR(80)` | NOT NULL | صلة القرابة |
| `national_id` | `VARCHAR(60)` | NULLABLE | رقم الهوية للتحقق |
| `phone` | `VARCHAR(30)` | NULLABLE | الهاتف |
| `address` | `TEXT` | NULLABLE | العنوان |
| `effective_from` | `DATE` | NOT NULL | بدء المسؤولية |
| `effective_to` | `DATE` | NULLABLE | نهاية المسؤولية (`NULL` = الحالي) |
| `is_current` | `BOOLEAN` | DEFAULT `true` | مؤشر المسؤول الحالي |
| `active_guardian_key` | `TINYINT` | STORED GENERATED (`IF(is_current = 1, 1, NULL)`) | يضمن مسؤولاً حالياً واحداً فقط لكل يتيم على مستوى قاعدة البيانات |
| `notes` | `TEXT` | NULLABLE | سبب التغيير |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**القيود:** `UNIQUE (orphan_id, active_guardian_key)` (يسمح MySQL/MariaDB بتعدد `NULL` مما يمنع تسجيل مسؤولين نشطين اثنين حتى مع الطلبات المتزامنة).

**العلاقات:**
- `guardians (N)` → `orphans (1)` عبر `orphan_id`.
- `guardians (1)` ← `disbursements (N)` عبر `disbursements.guardian_id`.

---

### 13. `sponsors`

**الوظيفة:** ملف الكافل المستقل (فرد أو جهة/مؤسسة) بمعرّف ثابت لا يتغير. يمكنه كفالة يتيم واحد أو أكثر في نفس الوقت أو عبر فترات تاريخية مختلفة.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `sponsor_code` | `VARCHAR(40)` | UNIQUE, NOT NULL | المعرف الدائم للكافل |
| `full_name` | `VARCHAR(255)` | NOT NULL | الاسم أو الجهة أو الكفلاء المشتركون |
| `sponsor_type` | `ENUM` | DEFAULT `'individual'` | `'individual'`, `'organization'`, `'group'` (للكفالة العائلية/المشتركة) |
| `national_id` | `VARCHAR(60)` | NULLABLE, INDEX | البطاقة الشخصية (`بطاقة شخصية`، مثل `208644/ط`) |
| `phone` / `secondary_phone` / `email` / `address` | `VARCHAR`/`TEXT` | NULLABLE | بيانات التواصل (أساسي + احتياطي) |
| `status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'inactive'` |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `sponsors (1)` ← `sponsorships (N)`, `receipts (N)`, `sponsor_account_transactions (N)`, `sponsorship_allocations (N)`, `sponsor_balance_dispositions (N)`.

---

### 14. `sponsorships`

**الوظيفة:** يمثّل عقد الكفالة المستقل الذي يربط يتيماً بكافل. إنهاء الكفالة لا يحذف أي طرف وتبقى الفجوات والأشهر غير المغطاة ظاهرة في التاريخ.

> **تعديل تصحيحي بعد الإغلاق (`AMENDMENT-2027-01` — ترحيل لاحق منتظر، `$withinTransaction = false` لـ SQLite `3.43.2`):**
> - تقليص `status` إلى `ENUM('active', 'ended')` وإلغاء `'paused'` كلياً (مع فحص مسبق يرفض أي `sponsorships.status = 'paused'` أو `orphans.sponsorship_status = 'paused'` أو تعدد `active`؛ دون المساس بـ `orphans.benefit_status`).
> - إضافة `active_sponsorship_key` (`UNIQUE (orphan_id, active_sponsorship_key)`) لضمان **كافل نشط واحد فقط لكل يتيم**.
> - إضافة `start_billing_year` و`start_billing_month` (`NULLABLE` للسجلات القديمة) مع **قيد اكتمال الزوج (`R-MAJ-3`)**: `((start_billing_year IS NULL AND start_billing_month IS NULL) OR (start_billing_year IS NOT NULL AND start_billing_year >= 2000 AND start_billing_month BETWEEN 1 AND 12))`.
> - إبقاء `overlap_override_by` كعمود تاريخي قديم مهمل (`DEPRECATED`) لا يُكتب فيه مستقبلاً؛ مع تبديل `PRAGMA foreign_keys = OFF/ON` خارج المعاملة في SQLite و`PRAGMA foreign_key_check` في كل من `up()` و`down()`.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | اليتيم |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | الكافل |
| `age_bracket_id` | `BIGINT UNSIGNED` | FK → `age_brackets.id`, RESTRICT | الفئة عند الإنشاء |
| `sponsorship_rate_id` | `BIGINT UNSIGNED` | FK → `sponsorship_rates.id`, RESTRICT | القيمة السارية عند الإنشاء |
| `sponsorship_type` | `ENUM` | DEFAULT `'private'` | `'private'` (`خاصة`), `'general'` (`عامة`) |
| `duration_label` | `VARCHAR(40)` | NULLABLE | مدة الكفالة (`سنة`...) |
| `legacy_serial` | `INT UNSIGNED` | NULLABLE, INDEX | الرقم التسلسلي القديم في الإكسل (`ر.م`) للمطابقة |
| `start_date` | `DATE` | NOT NULL | تاريخ إنشاء/توقيع الكفالة |
| `start_billing_year` | `SMALLINT UNSIGNED` | NULLABLE (قديم) / REQUIRED (جديد) | سنة أول شهر فوترة مختار صراحةً |
| `start_billing_month` | `TINYINT UNSIGNED` | NULLABLE (قديم) / REQUIRED (جديد), `CHECK 1..12` | أول شهر فوترة مختار (`1..12`، شهر كامل بلا تجزئة) |
| `end_date` | `DATE` | NULLABLE | تاريخ الإنهاء (`NULL` = نشطة) |
| `status` | `ENUM` | DEFAULT `'active'` | المستهدف: **`'active'`, `'ended'`** |
| `active_sponsorship_key` | `TINYINT` | GENERATED (`CASE WHEN status = 'active' THEN 1 ELSE NULL END`) | قيد تفرد الكفالة النشطة الواحدة لكل يتيم |
| `end_reason` | `TEXT` | NULLABLE | سبب الإنهاء |
| `overlap_override_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | **مهمل / قديم (`DEPRECATED`)** — محفوظ للتاريخ فقط |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المسجِّل |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `sponsorships (N)` → `orphans (1)`, `sponsors (1)`, `age_brackets (1)`, `sponsorship_rates (1)`, `users (1)`.
- `sponsorships (1)` ← `receipt_items (N)`, `alerts (N)`, `sponsor_balance_dispositions (N)`.

---

### 15. `receipts`

**الوظيفة:** رأس إيصال **إيداع نقدي لكافل واحد** عند استلام المال فعلياً. يدخل بالكامل في رصيد الكفيل غير المخصص و`sponsor_unallocated`، **ولا يوزّع أيتاماً تلقائياً**.
> **ترحيل لاحق بالمرحلة 03 (مع إعادة استخدام `000015`):** جعل `orphan_share_total` و`association_share_total` `NULLABLE`؛ إضافة **`UNIQUE (reversed_receipt_id)`** (صف العكس يشير للأصل)؛ `CHECK (total_amount > 0)` و`CHECK (reversed_receipt_id IS NULL OR reversed_receipt_id <> id)` (MariaDB `CHECK` / SQLite triggers). التحقق الخدمي عند العكس: الأصل بحالة `posted` و`reversed_receipt_id IS NULL` (يُمنع عكس صف عكس)، نسخ الكافل والوسيلة والمبلغ بدقة، وتحقق `available_to_spend >= original.total_amount`.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `receipt_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | رقم الإيصال المولّد خادمياً |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | الكافل المسجل |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | وسيلة الدفع |
| `payment_date` | `DATE` | NOT NULL | تاريخ الإيداع الفعلي |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | إجمالي الإيداع |
| `orphan_share_total` | `DECIMAL(12,2)` | **NULLABLE** | قديم / غير مستخدم في الإيداعات |
| `association_share_total` | `DECIMAL(12,2)` | **NULLABLE** | قديم / غير مستخدم في الإيداعات |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_receipt_id` | `BIGINT UNSIGNED` | FK → `receipts.id`, RESTRICT, NULLABLE, **`UNIQUE`** | في صف العكس: يشير لمعرف الإيصال الأصلي |
| `reversal_reason` | `TEXT` | NULLABLE | سبب العكس الإلزامي |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | الموظف المسجِّل |
| `notes` | `TEXT` | NULLABLE | ملاحظات (يمكن ذكر اسم الموصّل الفعلي بلا حساب طرف ثالث) |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**العلاقات:**
- `receipts (N)` → `sponsors (1)`, `payment_methods (1)`, `users (1)`.
- `receipts (1)` ↔ `receipts (0..1)` عبر `reversed_receipt_id`.

---

### 16. `receipt_items`

**الوظيفة:** **بنود استحقاق الأيتام المخصّصة** (سطر لكل يتيم وشهر ميلادي كامل). أُعيد استخدام هذا الجدول لحماية توافق المفتاح الأجنبي `disbursement_items.receipt_item_id` في المرحلة 04 وقيد `receipt_items_unique_active_collection`.

> **تعديل معلّق (`AMENDMENT-2027-02`، مسودة — غير منفَّذ):** سيُضاف إلى `receipt_items` العمودان `line_kind ENUM('base','top_up') DEFAULT 'base'` و`base_item_id` (FK، مطلوب إذا وفقط إذا `top_up`)؛ ويصبح `active_collection_key` = `CASE WHEN is_active = 1 AND line_kind = 'base' THEN 1 ELSE NULL END` فيبقى سطر أساسي نشط واحد لكل (يتيم، شهر) وتتعدد سطور التكميل. ترحيل لاحق فقط؛ وإعادة بناء SQLite وفق `P2-CORR-1`. انظر SPEC المرحلة 03 §9.3.

> **ترحيل لاحق بالمرحلة 03 (مع إعادة استخدام `000016`):**
> - جعل `receipt_id` `NULLABLE`، وإضافة `allocation_id` (FK → `sponsorship_allocations.id`) و`sponsor_id` (FK → `sponsors.id`).
> - **قيود الملكية الحصرية والمجموع الدقيق (MariaDB `CHECK` / SQLite triggers):**
>   - `((receipt_id IS NULL AND allocation_id IS NOT NULL) OR (receipt_id IS NOT NULL AND allocation_id IS NULL))` (XOR صارم: أب واحد فقط، لا كلاهما ولا غياب كليهما).
>   - `(allocation_id IS NULL OR sponsor_id IS NOT NULL)`.
>   - `(total_amount > 0 AND orphan_share >= 0 AND association_share >= 0 AND total_amount = orphan_share + association_share)`.
> - **متطلب إعادة البناء الآمن على SQLite:** نظراً لأن SQLite لا يدعم تغيير `NULLABLE` في جدول يحوي عموداً مولّداً (`active_collection_key`) ومحفزات ومفاتيح أجنبية، ينفّذ فرع SQLite إعادة بناء آمنة داخل معاملة (`PRAGMA foreign_keys = OFF` ← إنشاء جدول جديد مطابق + الأعمدة الجديدة ← نسخ كافة الصفوف ← تبديل الجدول ← إعادة إنشاء الفهارس و`receipt_items_unique_active_collection` وجميع المحفزات ← `PRAGMA foreign_keys = ON` ← التحقق من خلو `PRAGMA foreign_key_check`)، بينما يستخدم MariaDB أمر `ALTER TABLE` القياسي مع الحفاظ الكامل على البيانات والفهارس وFK المرحلة 04.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `allocation_id` | `BIGINT UNSIGNED` | FK → `sponsorship_allocations.id`, RESTRICT | عملية التخصيص الأب (إلزامي للسجلات الجديدة) |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | الكافل المالك (يجب أن يطابق التخصيص والكفالة) |
| `receipt_id` | `BIGINT UNSIGNED` | FK → `receipts.id`, RESTRICT, **NULLABLE** | قديم فقط (`NULL` للتخصيصات الجديدة) |
| `sponsorship_id` | `BIGINT UNSIGNED` | FK → `sponsorships.id`, RESTRICT | الكفالة النشطة المؤهلة |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | اليتيم |
| `sponsorship_rate_id` | `BIGINT UNSIGNED` | FK → `sponsorship_rates.id`, RESTRICT | النسخة السعرية التاريخية لشهر الفوترة |
| `billing_year` | `SMALLINT UNSIGNED` | NOT NULL | السنة المغطاة |
| `billing_month` | `TINYINT UNSIGNED` | NOT NULL | الشهر المغطى (`1..12`، كامل بلا تجزئة) |
| `is_retroactive` | `BOOLEAN` | DEFAULT `false` | تغطية شهر غير مغطى سابق لتاريخ إنشاء الكفالة |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | إجمالي السطر |
| `orphan_share` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | حصة اليتيم المقيّدة |
| `association_share` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | حصة الجمعية |
| `is_active` | `BOOLEAN` | DEFAULT `true` | تصبح `false` عند عكس التخصيص |
| `active_collection_key` | `TINYINT` | STORED GENERATED (`CASE WHEN is_active = 1 THEN 1 ELSE NULL END`) | قيد منع ازدواج التخصيص النشط لنفس اليتيم والشهر |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**القيود:** `UNIQUE (orphan_id, billing_year, billing_month, active_collection_key)`.
**العلاقات:** `receipt_items (N)` → `sponsorship_allocations (1)`, `sponsors (1)`, `sponsorships (1)`, `orphans (1)`, `sponsorship_rates (1)` | `receipt_items (1)` ← `disbursement_items (N)`.

---

### 17. `disbursements`

**الوظيفة:** رأس إيصال الصرف الرسمي عند **تسليم مستحقات اليتيم فعلياً** للمسؤول الحالي المعتمد، مع جاهزية الطباعة للتوقيع/البصمة وعدم قابلية الحذف بعد الاعتماد.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `disbursement_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | رقم إيصال الصرف |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | اليتيم |
| `guardian_id` | `BIGINT UNSIGNED` | FK → `guardians.id`, RESTRICT | المسؤول المستلم |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | وسيلة التسليم |
| `disbursement_date` | `DATE` | NOT NULL | تاريخ التسليم الفعلي |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL | المبلغ المسلّم |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_disbursement_id` | `BIGINT UNSIGNED` | FK → `disbursements.id`, RESTRICT, NULLABLE | مرجع الأصل عند العكس |
| `reversal_reason` | `TEXT` | NULLABLE | سبب العكس |
| `exception_note` | `TEXT` | NULLABLE | ملاحظة الاستثناء إن لم يكن المسؤول الحالي |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | موظف الصرف |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**العلاقات:**
- `disbursements (N)` → `orphans (1)`, `guardians (1)`, `payment_methods (1)`, `users (1)`.
- `disbursements (1)` ← `disbursement_items (N)`.
- `disbursements (1)` ↔ `disbursements (0..1)` علاقة ذاتية عبر `reversed_disbursement_id`.

---

### 18. `disbursement_items`

**الوظيفة:** يربط كل عملية صرف بأسطر التحصيل والأشهر التي تم تسليمها لضمان تتبع كامل لما سُلّم وما بقي مستحقاً لليتيم.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `disbursement_id` | `BIGINT UNSIGNED` | FK → `disbursements.id`, RESTRICT | إيصال الصرف |
| `receipt_item_id` | `BIGINT UNSIGNED` | FK → `receipt_items.id`, RESTRICT, NULLABLE | السطر المحصل المرتبط (يُوزَّع تلقائياً بنظام FIFO عند الصرف الجزئي/الإجمالي) |
| `billing_year` | `SMALLINT UNSIGNED` | NULLABLE | السنة |
| `billing_month` | `TINYINT UNSIGNED` | NULLABLE | الشهر (`1..12`) |
| `amount` | `DECIMAL(12,2)` | NOT NULL | المبلغ المسلّم |
| `is_active` | `BOOLEAN` | DEFAULT `true` | تصبح `false` عند العكس |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**العلاقات:**
- `disbursement_items (N)` → `disbursements (1)` عبر `disbursement_id`.
- `disbursement_items (N)` → `receipt_items (1)` عبر `receipt_item_id`.

---

### 19. `association_expenses`

**الوظيفة:** يسجّل دفعات المصروفات الفعلية للجمعية حسب البند والشهر المالي. يدعم الدفعات الجزئية المتعددة لنفس البند، ويغطي المرتبات كمبلغ إجمالي فقط بدون ملفات موظفين فردية.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `voucher_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | رقم السند |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT | البند |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | وسيلة الدفع |
| `billing_year` / `billing_month` | `SMALLINT`/`TINYINT` | NOT NULL | الفترة المالية التي يخصها المصروف |
| `payment_date` | `DATE` | NOT NULL | تاريخ الدفع الفعلي |
| `amount` | `DECIMAL(12,2)` | NOT NULL | مبلغ الدفعة |
| `is_overrun` | `BOOLEAN` | DEFAULT `false` | تجاوز المخصص الشهري |
| `overrun_approved_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | معتمد التجاوز |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_expense_id` | `BIGINT UNSIGNED` | FK → `association_expenses.id`, RESTRICT, NULLABLE | مرجع الأصل عند العكس |
| `reversal_reason` | `TEXT` | NULLABLE | سبب العكس |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المسجِّل |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**العلاقات:**
- `association_expenses (N)` → `expense_categories (1)`, `payment_methods (1)`, `users (1)`.
- `association_expenses (1)` ↔ `association_expenses (0..1)` علاقة ذاتية عبر `reversed_expense_id`.

---

### 20. `treasury_transactions`

**الوظيفة:** دفتر الخزنة المالي (Append-only) بثلاثة أوعية مفصولة بصرامة: **`sponsor_unallocated`**، **`orphan_restricted`**، و**`association_general`**. يميّز بين التدفق النقدي الفعلي (`is_internal_transfer = false`) والتحويلات الداخلية المتوازنة (`is_internal_transfer = true`) المجمّعة تحت **`transfer_group_id`** لمنع مضاعفة النقد.

> **ترحيل لاحق بالمرحلة 03 (إعادة استخدام `000020`):**
> - توسيع `fund_bucket` إلى `('sponsor_unallocated', 'orphan_restricted', 'association_general')` وتوسيع `transaction_type` بأنواع الإيداع والتخصيص والرد والتبرع وعكسها.
> - جعل `payment_method_id` `NULLABLE` (للتحويلات الداخلية فقط) وإضافة `is_internal_transfer` (`BOOLEAN`).
> - إضافة **`transfer_group_id`** (`CHAR(36)` UUID، `NULL` للتدفقات النقدية الفردية، **إلزامي `NOT NULL`** لجميع التحويلات الداخلية متعددة الأطراف) و**`reversed_transfer_group_id`** (يربط أطراف `allocation_reversal` بمجموعة التحويل الأصلية).
> - إضافة **`UNIQUE (transaction_type, fund_bucket, direction, reference_type, reference_id)`** (`treasury_unique_leg_per_event`) لمنع تكرار أي طرف. *(قاعدة الحصة الصفرية: عند تساوي حصة الجمعية أو اليتيم `0.00` يُستبعد الطرف الصفري مع بقاء `SUM(in) = SUM(out)` لكل `transfer_group_id`.)*
> - `CHECK (amount > 0)` و`CHECK ((is_internal_transfer = 0 AND transfer_group_id IS NULL) OR (is_internal_transfer = 1 AND transfer_group_id IS NOT NULL))` (MariaDB `CHECK` / SQLite triggers).
> - تتحقق الخدمات ذرّياً من `SUM(in) = SUM(out)` قبل الإيداع، وتكشف تقارير المرحلتين 05 و07 أي مجموعة غير متوازنة أو ناقصة (`COUNT(*) < 2`).

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `direction` | `ENUM` | NOT NULL | `'in'`, `'out'` |
| `fund_bucket` | `ENUM` | NOT NULL | **`'sponsor_unallocated'`, `'orphan_restricted'`, `'association_general'`** |
| `transaction_type` | `ENUM` | NOT NULL | `'deposit'`, `'deposit_reversal'`, `'allocation_transfer'`, `'allocation_reversal'`, `'sponsor_refund'`, `'sponsor_donation'`, قديم `'receipt'`/`'receipt_reversal'`, `'disbursement'`, `'disbursement_reversal'`, `'expense'`, `'expense_reversal'`, `'surplus_transfer'`, `'adjustment'` |
| `is_internal_transfer` | `BOOLEAN` | DEFAULT `false` | `true` للتحويلات الداخلية (أثرها الصافي على النقد = `0`) |
| `transfer_group_id` | `CHAR(36)` | NULLABLE, INDEX | UUID يجمع أطراف التحويل الداخلي الواحد (`NOT NULL` للتحويلات الداخلية) |
| `reversed_transfer_group_id` | `CHAR(36)` | NULLABLE, INDEX | على أطراف `allocation_reversal`: يشير لـ `transfer_group_id` الأصلي |
| `reference_type` | `VARCHAR(60)` | NOT NULL | الكيان المصدر (`receipt`, `sponsorship_allocation`, `sponsor_balance_disposition`, `disbursement`, `association_expense`) |
| `reference_id` | `BIGINT UNSIGNED` | NOT NULL | معرف السجل المصدر (في العكس يشير لمعرف **صف العكس**) |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT, **NULLABLE** | إلزامي للنقد الفعلي، `NULL` للتحويلات الداخلية |
| `amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | قيمة الحركة الموجبة |
| `transaction_date` | `DATE` | NOT NULL | تاريخ الحركة |
| `billing_year` / `billing_month` | `SMALLINT`/`TINYINT` | NULLABLE | الفترة المالية |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المستخدم المنفذ |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**القيود والفهارس:** `UNIQUE (transaction_type, fund_bucket, direction, reference_type, reference_id)`، `INDEX (transfer_group_id)`، `INDEX (reversed_transfer_group_id)`، `INDEX (reference_type, reference_id)`، `INDEX (fund_bucket, transaction_date)`، `INDEX (is_internal_transfer, fund_bucket, transaction_date)`.

---

## جداول المرحلة 03 الجديدة (ترحيلات لاحقة فقط — `26–28`)

### 26. `sponsor_account_transactions` *(جديد — المرحلة 03 S1)*

**الوظيفة:** دفتر أستاذ إضافي فقط (`Append-Only`) لحساب كل كافل مستقل. لا يُعدَّل ولا يُحذف؛ التصحيح عبر قيود عكسية. المصدر الوحيد لحساب `ledger_balance = SUM(credit) - SUM(debit)`.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف القيد |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | الكافل المالك للحساب |
| `transaction_type` | `ENUM` | NOT NULL | `'deposit'`, `'deposit_reversal'`, `'allocation'`, `'allocation_reversal'`, `'refund'`, `'donation'` |
| `direction` | `ENUM` | NOT NULL | `'credit'` (`deposit`, `allocation_reversal`), `'debit'` (`deposit_reversal`, `allocation`, `refund`, `donation`) |
| `amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | مبلغ موجب دائماً |
| `reference_type` | `VARCHAR(60)` | NOT NULL | الكيان المصدر |
| `reference_id` | `BIGINT UNSIGNED` | NOT NULL | معرف السجل المصدر |
| `reason` | `TEXT` | NULLABLE | إلزامي في العكس والاسترداد والتبرع |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المستخدم المنفذ |
| `created_at` | `TIMESTAMP` | NOT NULL | وقت الإنشاء الثابت (بلا `updated_at`) |

**الخريطة المعيارية لـ `(reference_type, reference_id)` والاتجاه (`M-1`):**
- `'deposit'` (`credit`) ← `('receipt', original_receipt.id)`
- `'deposit_reversal'` (`debit`) ← `('receipt', reversal_receipt.id)`
- `'allocation'` (`debit`) ← `('sponsorship_allocation', original_allocation.id)`
- `'allocation_reversal'` (`credit`) ← `('sponsorship_allocation', reversal_allocation.id)`
- `'refund'` (`debit`) ← `('sponsor_balance_disposition', disposition.id)`
- `'donation'` (`debit`) ← `('sponsor_balance_disposition', disposition.id)`

**القيود والفهارس:** `UNIQUE (transaction_type, reference_type, reference_id)` (`sponsor_ledger_unique_event`)، `INDEX (sponsor_id, created_at, id)`، وفرض متناظر في MariaDB (`CHECK`) وSQLite (`BEFORE INSERT`/`UPDATE` triggers) لكل من `amount > 0` وتطابق `transaction_type ↔ direction`.

---

### 27. `sponsorship_allocations` *(جديد — المرحلة 03 S1)*

**الوظيفة:** رأس عملية التخصيص الداخلي لنقل أموال من `available_to_spend` لكافل واحد إلى سطر أو أكثر في `receipt_items`. العكس يُنشئ صفاً تعويضياً منفصلاً يشير للأصل عبر `reversed_allocation_id` (`UNIQUE`).

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف التخصيص |
| `allocation_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | رقم تخصيص مولّد خادمياً |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | الكافل الممول (يطابق كل `receipt_items.sponsor_id` و`sponsorships.sponsor_id`) |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | الإجمالي المخصوم (`orphan_share_total + association_share_total`) |
| `orphan_share_total` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | مجموع حصص الأيتام المحوّلة إلى `orphan_restricted` |
| `association_share_total` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | مجموع حصص الجمعية المحوّلة إلى `association_general` |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_allocation_id` | `BIGINT UNSIGNED` | FK → `sponsorship_allocations.id`, RESTRICT, NULLABLE, **`UNIQUE`** | في صف العكس: يشير للأصل |
| `reversal_reason` | `TEXT` | NULLABLE | سبب العكس الإلزامي |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المستخدم المنفذ |
| `posted_at` | `TIMESTAMP` | NOT NULL | وقت الترحيل |
| `reversed_at` | `TIMESTAMP` | NULLABLE | وقت العكس (يُضبط على الأصل عند عكسه) |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**القيود:** `UNIQUE (allocation_number)`، `UNIQUE (reversed_allocation_id)`، `INDEX (sponsor_id, status, created_at)`، و`CHECK`/triggers: `total_amount = orphan_share_total + association_share_total` و`reversed_allocation_id IS NULL OR reversed_allocation_id <> id`. التحقق الخدمي: منع عكس صف عكس أو صف صُرف أي سطر منه بالمرحلة 04، ومطابقة الكافل والمبالغ بين الأصل والعكس.

---

### 28. `sponsor_balance_dispositions` *(جديد — المرحلة 03 S1)*

**الوظيفة:** توثيق قرارات الكافل الصريحة للرصيد المتبقي (`refund`, `donation`, `pending`) مع **حجز كامل للمبلغ في حالة `pending`**.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | معرف القرار |
| `disposition_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | رقم مرجعي مولّد خادمياً |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | الكافل |
| `sponsorship_id` | `BIGINT UNSIGNED` | FK → `sponsorships.id`, RESTRICT, NULLABLE | ربط اختياري بالكفالة المنتهية |
| `disposition_type` | `ENUM` | NOT NULL | `'refund'`, `'donation'`, `'pending'` |
| `amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | مبلغ القرار |
| `status` | `ENUM` | DEFAULT `'pending'` | `'pending'`, `'executed'`, `'cancelled'` |
| `decision_date` | `DATE` | NOT NULL | تاريخ إبلاغ قرار الكافل |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT, NULLABLE | إلزامي لـ `refund`، `NULL` لـ `donation`/`pending` |
| `transaction_reference` | `VARCHAR(120)` | NULLABLE | مرجع الحوالة/الشيك عند الرد |
| `reason` | `TEXT` | NOT NULL | سبب وقرار إلزامي |
| `evidence_note` | `TEXT` | NULLABLE | توثيق الدليل المرجعي |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | المسجِّل |
| `executed_at` / `executed_by` | `TIMESTAMP` / FK `users.id` | NULLABLE | وقت ومنفذ التنفيذ الفعلي |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**قواعد الحجز المعلّق (`C-1`, `BR-32`) وترتيب القفل (`BR-34`):**
- معادلة `SponsorAccountBalance`: `ledger_balance = SUM(credit) - SUM(debit)`، `pending_reserved = SUM(amount WHERE status='pending')`، **`available_to_spend = ledger_balance - pending_reserved`**.
- `pending`: يحجز كامل المبلغ فوراً (`disposition_type = 'pending'`) دون أي حركة في دفتر الكفيل أو الخزنة؛ يمنع تخصيصه أو رده أو التبرع به أو عكس إيداع يمسّه، ولا يُفسَّر كموافقة على التبرع. الإلغاء (`cancelled`) يحرر الحجز مرة واحدة (بلا حركة مالية). التنفيذ (`executed` — `NM-1`) يحدّث **`disposition_type` إلى `'refund'` (بإلزامية `payment_method_id`) أو `'donation'` (بإلزامية `evidence_note`)** ويستهلك الحجز مرة واحدة ذرّياً مع قيد الدفتر والخزنة، وفشل التنفيذ يبقي الحجز سليماً.
- عكس الاسترداد أو التبرع بعد تنفيذه (`executed`) **خارج نطاق v1**.
- **ترتيب القفل الثابت داخل `DB::transaction()`:** (1) قفل `sponsors` (`lockForUpdate()`) أولاً ← (2) قفل `orphans` تصاعدياً بالـ `id` عند التخصيص ← (3) قفل السجل المستهدف ← التحقق من `available_to_spend` بـ BCMath بعد القفل.

---

### 21. `in_kind_aid_disbursements`

**الوظيفة:** يوثّق عمليات صرف المساعدات العينية للأسرة أو اليتيم دون إدارة مخزون أو توريد في الإصدار الأول.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `aid_type_id` | `BIGINT UNSIGNED` | FK → `in_kind_aid_types.id`, RESTRICT | نوع المساعدة |
| `family_id` | `BIGINT UNSIGNED` | FK → `families.id`, RESTRICT | الأسرة |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT, NULLABLE | يتيم محدد (اختياري) |
| `quantity` | `DECIMAL(10,2)` | NOT NULL | الكمية المصروفة |
| `disbursement_date` | `DATE` | NOT NULL | تاريخ الصرف |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | الموظف |
| `notes` | `TEXT` | NULLABLE | ملاحظات |
| `created_at` | `TIMESTAMP` | — | تاريخ الإنشاء |

**العلاقات:**
- `in_kind_aid_disbursements (N)` → `in_kind_aid_types (1)`, `families (1)`, `orphans (0..1)`, `users (1)`.

---

### 22. `alerts`

**الوظيفة:** يحفظ تنبيهات المنظومة القابلة للمتابعة: الاقتراب من انتقال عمري، انتهاء الكفالة، متابعة الأشهر غير المغطاة (`overdue_payment` — مؤشر متابعة تشغيلية فقط وليس ديناً أو ذمة مالية وفق `BR-31`)، أو تجاوز المخصص الشهري.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `alert_type` | `ENUM` | NOT NULL | `'age_transition'`, `'sponsorship_end'`, `'overdue_payment'`, `'budget_overrun'` |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT, NULLABLE | اليتيم |
| `sponsorship_id` | `BIGINT UNSIGNED` | FK → `sponsorships.id`, RESTRICT, NULLABLE | الكفالة |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT, NULLABLE | البند المالي |
| `title` | `VARCHAR(180)` | NOT NULL | عنوان التنبيه |
| `message` | `TEXT` | NOT NULL | تفاصيل التنبيه |
| `due_date` | `DATE` | NULLABLE | تاريخ الاستحقاق/الانتقال |
| `status` | `ENUM` | DEFAULT `'open'` | `'open'`, `'acknowledged'`, `'resolved'` |
| `created_at` / `updated_at` | `TIMESTAMP` | — | التواريخ |

**العلاقات:**
- `alerts (N)` → `orphans (0..1)`, `sponsorships (0..1)`, `expense_categories (0..1)`.

---

### 23. `attachments`

**الوظيفة:** يحفظ بيانات الملفات المرفقة الخاصة (الإيصالات الورقية الموقعة/المبصومة، صور الهويات، الموافقات) المخزنة خارج المسار العام.

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `attachable_type` | `VARCHAR(80)` | NOT NULL | نوع السجل المالك |
| `attachable_id` | `BIGINT UNSIGNED` | NOT NULL | معرف السجل المالك |
| `original_name` | `VARCHAR(255)` | NOT NULL | اسم الملف المنظف |
| `storage_path` | `VARCHAR(500)` | NOT NULL | مسار التخزين الخاص |
| `mime_type` | `VARCHAR(100)` | NOT NULL | النوع الفعلي للملف |
| `size_bytes` | `BIGINT UNSIGNED` | NOT NULL | الحجم بالبايت |
| `uploaded_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | رافع الملف |
| `created_at` | `TIMESTAMP` | — | تاريخ الرفع |

**العلاقات:**
- `attachments (N)` → `users (1)` عبر `uploaded_by`.
- مرجع متعدد الأشكال (Polymorphic) عبر `(attachable_type, attachable_id)`.

---

### 24. `audit_logs`

**الوظيفة:** سجل رقابي غير قابل للتعديل يوثّق من فعل ماذا ومتى ولماذا عبر جميع العمليات الحساسة وتصديرات التقارير (دون حفظ أي كلمات مرور أو أسرار).

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `user_id` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | المستخدم المنفذ |
| `action` | `VARCHAR(80)` | NOT NULL | رمز العملية |
| `entity_type` | `VARCHAR(80)` | NOT NULL | الكيان المتأثر |
| `entity_id` | `BIGINT UNSIGNED` | NULLABLE | معرف السجل |
| `old_values` / `new_values` | `JSON` | NULLABLE | الحالة قبل وبعد |
| `reason` | `TEXT` | NULLABLE | سبب التعديل/العكس |
| `ip_address` | `VARCHAR(45)` | NULLABLE | عنوان IP |
| `created_at` | `TIMESTAMP` | — | وقت الحدث |

**العلاقات:**
- `audit_logs (N)` → `users (0..1)` عبر `user_id`.

---

### 25. `system_settings`

**الوظيفة:** تخزين سياسات وإعدادات الجمعية العامة خارج الكود (مهلة التنبيهات، بادئة أرقام الإيصالات، العملة، وبيانات الجمعية للترويسات المطبوعة).

| الحقل | النوع | القيود | الوصف |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | المعرف |
| `key` | `VARCHAR(100)` | UNIQUE, NOT NULL | مفتاح الإعداد |
| `value` | `JSON` | NOT NULL | قيمة الإعداد |
| `description` | `VARCHAR(255)` | NULLABLE | الوصف |
| `updated_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | آخر معدِّل |
| `updated_at` | `TIMESTAMP` | — | آخر تحديث |

**العلاقات:**
- `system_settings (N)` → `users (0..1)` عبر `updated_by`.
