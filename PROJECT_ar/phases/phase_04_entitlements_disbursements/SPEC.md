# SPEC.md — المرحلة 04: مستحقات الأيتام والصرف والمرفقات الخاصة *(نسخة عربية متزامنة)*

- **المرحلة:** `phase_04_entitlements_disbursements`
- **الحالة:** `APPROVED` *(معتمدة من مالك المشروع `2027-01-01` بعد المراجعة المستقلة `PASS` على الالتزام `8c58b7e`؛ شرط `phase_03_collections_receipts` متحقق `DONE` عند `1f1e4ed`؛ جاهزة لتحليل وتنفيذ `S1`)*
- **المالك / المراجع:** `<assign>`

## 1. الهدف والنطاق

- **الهدف:** عرض الأرقام المالية المنفصلة لكل يتيم (**الاستحقاق المخصص صراحةً / المسلّم / الرصيد المقيّد المتاح**)، تسجيل الصرف الذري بآلية **FIFO** للمسؤول الحالي المعتمد من وعاء `orphan_restricted`، دعم العكس غير المدمر، توفير إيصال طباعة للتوقيع/البصمة، وتأمين المرفقات الممسوحة الخاصة.
- **داخل النطاق:**
  - إعادة استخدام الجداول المُرحّلة مسبقاً `17` (`disbursements`)، `18` (`disbursement_items`)، `20` (`treasury_transactions`)، `23` (`attachments`)، مع ترحيل لاحق صغير واحد يضيف قيد فرادة `UNIQUE (reversed_disbursement_id)` على `disbursements`.
  - خدمة مركزية واحدة **`DisbursementService`** تتولى حساب الاستحقاق (على جميع سطور `receipt_items` النشطة `base` و`top_up` بحساب BCMath)، والصرف الذري FIFO، والعكس الكامل غير المدمر.
  - إعادة استخدام `CoverageTimelineBuilder` و`AnnualPaymentTimeline` و`AuditLogger` و`BusinessTimezone` ومكونات `MIRAGE` (دون تكرار خدمات التغطية أو ألوان HEX خام).
  - استثناء الصرف لغير المسؤول الحالي يشترط صلاحية `disbursements.approve_exception` وملاحظة استثناء إجبارية `exception_note` (`BR-04`).
  - مرفقات خاصة مخزّنة خارج المجلد العام (`PDF, JPG, JPEG, PNG, WebP`، بحد أقصى `5 MB` للملف) مع رفع وتنزيل محميين بالصلاحية وتسجيل في سجل التدقيق.
  - إيصال صرف قابل للطباعة (`@media print`) بالأرقام الدقيقة فقط (`.font-numeral` دون تفقيط بالحروف) مع خانة التوقيع/البصمة.
  - صلاحيات ديناميكية: `disbursements.view`, `disbursements.create`, `disbursements.reverse`, `disbursements.print`, `disbursements.approve_exception`, `attachments.view`, `attachments.create`. صفر مسارات `DELETE`.
- **خارج النطاق:** مصروفات الجمعية وحساب الفائض (المرحلة 05)، التفقيط بالحروف، تعديل منطق التحصيل/التخصيص في المرحلة 03، أو تعديل `FRAMEWORK/` و`DESIGN_SYSTEM/`.

## 2. مراجع قواعد العمل المركزية

تبقى جميع القواعد المرجعية في `PROJECT_ar/BUSINESS_RULES.md` و`PROJECT_ar/DATABASE.md` دون تكرارها هنا:
- `BR-04` (المسؤول الحالي المعتمد وضوابط الاستثناء)
- `BR-12`, `BR-14`, `BR-17`, `BR-31`, `BR-32` (فصل المخصص والمسلّم والمقيّد المتاح؛ عدم صرف رصيد الكفيل غير المخصص أو الأشهر غير المغطاة؛ حفظ الاستحقاقات بعد إنهاء الكفالة)
- `BR-18` (العكس غير المدمر؛ أسطر `disbursement_items` النشطة تمنع عكس تخصيص المرحلة 03 بـ `409`)
- `AMENDMENT-2027-02` (سطور `receipt_items` النشطة من نوع `base` و`top_up`)

## 3. الاعتماديات وحدود التغيير

- **المتطلبات السابقة:** `phase_03_collections_receipts` (`DONE` شاملةً `AMENDMENT-2027-02`).
- **مسموح تعديله:** `app/`، `database/` (ترحيل لاحق فقط)، `routes/web.php`، `resources/js/`، `tests/Feature/`.
- **ممنوع تعديله:** الترحيلات التاريخية، منطق ترحيل الإيصالات/التخصيصات بالمرحلة 03، `association_expenses`، `FRAMEWORK/`، `DESIGN_SYSTEM/`.

## 4. شرائح التنفيذ *(تُعلَّم بالتسلسل بعد التحقق المستقل)*

- [x] **S1 — النماذج وقيد الفرادة وعقد المستحقات** *(DONE — VERIFIED: الالتزام `f8becf6`، مراجعة مستقلة `PASS`، `0 Critical / 0 Major / 0 Minor`، فحص MariaDB الحي `up → down → up` `[8] Ran`، `Phase04S1Test` `4/4 passed` / `55 تأكيداً`، وكامل الحزمة `125/125 passed` / `1651 تأكيداً`)*
  - نماذج ومصانع `Disbursement`, `DisbursementItem`, `Attachment` (على الجداول `17`, `18`, `23`).
  - ترحيل لاحق يضيف `UNIQUE (reversed_disbursement_id)` على `disbursements`.
  - `DisbursementService::entitlements()` (BCMath على سطور `receipt_items` النشطة `base` + `top_up` مطروحاً منها `disbursement_items` النشطة) وربطها بـ `OrphanController::show()` بدلاً من `'0.00'` الثابتة.
  - تسجيل `DisbursementPolicy` و`AttachmentPolicy` وإضافة الصلاحيات السبع في `StoreRoleRequest`.
- [x] **S2 — الصرف الذري والعكس غير المدمر** *(تعتمد على S1؛ DONE — VERIFIED: الالتزام `e0167ea`، مراجعة مستقلة `PASS WITH MINOR NOTES`، `0 Critical / 0 Major / 1 Minor [m-1: إضافة سيناريو صرف FIFO جزئي يعبر base وtop_up ضمن اختبارات تكامل S4]`، `Phase04S2Test` `3/3 passed` / `51 تأكيداً`، وكامل الحزمة `128/128 passed` / `1702 تأكيداً`، `0` مسارات `DELETE` للمرحلة 04)*
  - `DisbursementService::disburse()` و`reverse()` داخل `DB::transaction()` بقفل صفوف (`orphans` ← `guardians` ← `receipt_items` النشطة)، فحص `amount <= available_restricted_balance` (`422`)، فحص المسؤول الحالي (`disbursements.approve_exception` + `exception_note` للاستثناء)، توزيع **FIFO** على `disbursement_items`، قيد خزينة `out`/`in` في `orphan_restricted`، وسجل `audit_logs`.
  - `DisbursementController` والمسارات: `GET /orphans/{orphan}/entitlements`, `GET /disbursements`, `POST /disbursements`, `GET /disbursements/{disbursement}`, `POST /disbursements/{disbursement}/reverse`.
- [ ] **S3 — المرفقات الخاصة وإيصال الطباعة** *(تعتمد على S2)*
  - `AttachmentController` (`POST /attachments`, `GET /attachments/{attachment}/download`) بتخزين على قرص خاص خارج `public/`، فرض الأنواع (`PDF, JPG, JPEG, PNG, WebP`) والحد الأقصى `5 MB` والصلاحيات وتسجيل `audit_logs`.
  - `GET /disbursements/{disbursement}/print` وصفحة `Disbursements/Print.tsx` (أرقام فقط دون تفقيط، بيانات الجمعية واليتيم والمسؤول والفترة والموظف، وخانة التوقيع/البصمة).
- [ ] **S4 — الواجهة المختصرة والتحقق التكاملي** *(تعتمد على S3)*
  - `Disbursements/{Index,Show}.tsx` ولوحة المستحقات والصرف والمرفقات المحمية بالصلاحية داخل `Orphans/Show.tsx` باستخدام مكونات `MIRAGE` (`ConnectedKpiBar`, `DataTable`, `Dialog`, `Pagination`, `EmptyState`, `Alert`).
  - `Phase04DisbursementsTest` واختبارات Vitest وفحص عدم التراجع للمراحل 00–03.

## 5. معايير القبول

- [ ] **AC1:** تخصيص 3 أشهر بحصة يتيم `145.00` (شاملاً `base`/`top_up`) يُظهر مخصص=`435.00`، مسلّم=`0.00`، مقيّد=`435.00`؛ وبعد صرف `290.00` (FIFO) يصبح المقيّد=`145.00` ويُرفض عكس تخصيص المرحلة 03 الأب بـ `409`. لا يُصرف من رصيد الكفيل غير المخصص أو الأشهر غير المغطاة أبداً.
- [ ] **AC2:** طلب صرف يتجاوز الرصيد المقيّد المتاح (مثل `200.00` عند توفر `145.00`) يُرفض بـ `422` دون مساس بالخزينة؛ ولا يسمح التزامن بالصرف المزدوج.
- [ ] **AC3:** الصرف لمسؤول غير حالي يُرفض (`403`/`422`) دون صلاحية `disbursements.approve_exception` وملاحظة `exception_note` إجبارية.
- [ ] **AC4:** يُسجّل الصرف كقيد `out` حصراً في `fund_bucket = 'orphan_restricted'` (`is_internal_transfer = false`) بمعزل عن `association_general`.
- [ ] **AC5:** ترفض المرفقات الخاصة الوصول غير المصرح (`401`/`403`)، وتفرض أنواع `PDF/JPG/JPEG/PNG/WebP` وحد `5 MB`، وتسجّل الرفع والتنزيل في `audit_logs`، وتتيح التنزيل للمصرّح له.
- [ ] **AC6:** عكس الصرف يحفظ الأصل، ويمنع العكس المزدوج، ويعيد الرصيد المقيّد بقيد تعويضي `in` (`disbursement_reversal`) في `orphan_restricted` مع `audit_logs`. ويعرض إيصال الطباعة الأرقام فقط مع خانة التوقيع/البصمة.

## 6. شروط الإغلاق

تُعتمد المرحلة `DONE` فقط بعد اجتياز `S1`–`S4` و`AC1`–`AC6` للمراجعة المستقلة دون أي ملاحظات `Critical`/`Major`.

## 7. سجل التحقق

- **الفحوصات:** `<pending>`
- **الحكم:** `<pending>`
- **ملاحظات / بنود مفتوحة:** `<pending>`
