# SPEC.md — المرحلة 04: مستحقات الأيتام والصرف *(نسخة عربية متزامنة)*

- **المرحلة:** `phase_04_entitlements_disbursements`
- **الحالة:** `DONE` *(مُغلَقة `2027-01-01` بعد التحقق المستقل من `S1`–`S4` و`AC1`–`AC6`؛ تبسيط معتمد من المالك `2027-01-01` بإزالة مرفقات الصرف؛ `0 Critical / 0 Major / 2 Minor` ملاحظات موثَّقة)*
- **المالك / المراجع:** `<assign>`

## 1. الهدف والنطاق

- **الهدف:** عرض الأرقام المالية المنفصلة لكل يتيم (**الاستحقاق المخصص صراحةً / المسلّم / الرصيد المقيّد المتاح**)، تسجيل الصرف الذري بآلية **FIFO** للمسؤول الحالي المعتمد من وعاء `orphan_restricted`، دعم العكس غير المدمر، وتوفير إيصال صرف قابل للطباعة عند الطلب.
- **داخل النطاق:**
  - إعادة استخدام الجداول المُرحّلة مسبقاً `17` (`disbursements`)، `18` (`disbursement_items`)، و`20` (`treasury_transactions`)، مع ترحيل لاحق صغير واحد يضيف قيد فرادة `UNIQUE (reversed_disbursement_id)` على `disbursements`.
  - خدمة مركزية واحدة **`DisbursementService`** تتولى حساب الاستحقاق (على جميع سطور `receipt_items` النشطة `base` و`top_up` بحساب BCMath)، والصرف الذري FIFO، والعكس الكامل غير المدمر.
  - إعادة استخدام `CoverageTimelineBuilder` و`AnnualPaymentTimeline` و`AuditLogger` و`BusinessTimezone` ومكونات `MIRAGE` (دون تكرار خدمات التغطية أو ألوان HEX خام).
  - استثناء الصرف لغير المسؤول الحالي يشترط صلاحية `disbursements.approve_exception` وملاحظة استثناء إجبارية `exception_note` (`BR-04`).
  - إيصال صرف قابل للطباعة عند الطلب (`@media print`) بالأرقام الدقيقة فقط (`.font-numeral` دون تفقيط بالحروف) مع خانة فارغة للتوقيع/البصمة، ويُنشأ دون أي صور أو مستندات مرفقة؛ وتبقى صورة ختم/بصمة اليتيم حصراً ضمن ملف اليتيم القائم ولا تُعرض ولا تُرفق في إيصال الصرف.
  - صلاحيات ديناميكية: `disbursements.view`, `disbursements.create`, `disbursements.reverse`, `disbursements.print`, `disbursements.approve_exception`. صفر مسارات `DELETE`.
- **خارج النطاق:** رفع وتنزيل وتخزين وإدارة مرفقات الصرف (دون صلاحيات أو مسارات أو متحكمات أو واجهات أو اختبارات للمرفقات في المرحلة 04)، عرض أو إرفاق صورة ختم/بصمة اليتيم في إيصال الصرف، مصروفات الجمعية وحساب الفائض (المرحلة 05)، التفقيط بالحروف، تعديل منطق التحصيل/التخصيص في المرحلة 03، أو تعديل `FRAMEWORK/` و`DESIGN_SYSTEM/`.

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
- [x] **S3 — إيصال الصرف القابل للطباعة عند الطلب** *(تعتمد على S2؛ DONE — VERIFIED: الالتزام `ef4a4d7`، مراجعة مستقلة `PASS`، `0 Critical / 0 Major / 0 Minor`، `Phase04S3Test` `3/3 passed` / `91 تأكيداً`، `Print.test.tsx` `2/2 passed`، كامل PHPUnit `131/131 passed` / `1793 تأكيداً`، Vitest `16/16` ملفاً / `41/41` اختباراً، و`typecheck`/`build`/`NO_RAW_HEX=OK`)*
  - `GET /disbursements/{disbursement}/print` (`DisbursementController::print`، محمي بـ `disbursements.print`) وصفحة `Disbursements/Print.tsx` (يُنشأ عند الطلب بالأرقام فقط دون تفقيط، متضمناً بيانات الجمعية واليتيم والمسؤول والفترة والموظف وخانة فارغة للتوقيع/البصمة؛ دون أي مستندات أو صور مرفقة ودون عرض صورة ختم/بصمة اليتيم من ملفه).
  - اختبارات ميزة وVitest مركزة تغطي صلاحيات الطباعة وحمولة البيانات والعرض (دون مسارات أو متحكمات أو اختبارات للمرفقات).
- [x] **S4 — الواجهة المختصرة والتحقق التكاملي** *(تعتمد على S3؛ DONE — VERIFIED: الالتزام `f532e4f`، مراجعة مستقلة `PASS WITH MINOR NOTES`، `0 Critical / 0 Major / 2 Minor [m-1: تضييق شرط استعلام paymentMethods في OrphanController::show() ليصبح canViewDisbursements && canCreateDisbursement؛ m-2: مزامنة guardian_id في disburseForm بعد استبدال المسؤول ضمن نفس الصفحة في Orphans/Show.tsx]`، `Phase04DisbursementsTest` `2/2 passed` / `121 تأكيداً`، كامل PHPUnit `133/133 passed` / `1914 تأكيداً`، Vitest `17/17` ملفاً / `43/43` اختباراً، و`typecheck`/`build`/`NO_RAW_HEX=OK`)*
  - `Disbursements/{Index,Show}.tsx` ولوحة المستحقات والصرف المحمية بالصلاحية داخل `Orphans/Show.tsx` باستخدام مكونات `MIRAGE` (`ConnectedKpiBar`, `DataTable`, `Dialog`, `Pagination`, `EmptyState`, `Alert`)، دون أي واجهة لرفع أو تنزيل مرفقات الصرف.
  - `Phase04DisbursementsTest` واختبارات Vitest وفحص عدم التراجع للمراحل 00–03.

## 5. معايير القبول

- [x] **AC1:** تخصيص 3 أشهر بحصة يتيم `145.00` (شاملاً `base`/`top_up`) يُظهر مخصص=`435.00`، مسلّم=`0.00`، مقيّد=`435.00`؛ وبعد صرف `290.00` (FIFO) يصبح المقيّد=`145.00` ويُرفض عكس تخصيص المرحلة 03 الأب بـ `409`. لا يُصرف من رصيد الكفيل غير المخصص أو الأشهر غير المغطاة أبداً. *(تم التحقق في `Phase04S2Test` `e0167ea` + FIFO الجزئي عبر `base`/`top_up` في `Phase04DisbursementsTest` `f532e4f`)*
- [x] **AC2:** طلب صرف يتجاوز الرصيد المقيّد المتاح (مثل `200.00` عند توفر `145.00`) يُرفض بـ `422` دون مساس بالخزينة؛ ولا يسمح التزامن بالصرف المزدوج. *(تم التحقق في `Phase04S2Test` `e0167ea`)*
- [x] **AC3:** الصرف لمسؤول غير حالي يُرفض (`403`/`422`) دون صلاحية `disbursements.approve_exception` وملاحظة `exception_note` إجبارية. *(تم التحقق في `Phase04S2Test` `e0167ea`)*
- [x] **AC4:** يُسجّل الصرف كقيد `out` حصراً في `fund_bucket = 'orphan_restricted'` (`is_internal_transfer = false`) بمعزل عن `association_general`. *(تم التحقق في `Phase04S2Test` `e0167ea` + `Phase04DisbursementsTest` `f532e4f`)*
- [x] **AC5:** عكس الصرف يحفظ الأصل، ويمنع العكس المزدوج، ويعيد الرصيد المقيّد بقيد تعويضي `in` (`disbursement_reversal`) في `orphan_restricted` مع `audit_logs`. *(تم التحقق في `Phase04S2Test` `e0167ea` + `Phase04DisbursementsTest` `f532e4f`)*
- [x] **AC6:** إيصال الصرف القابل للطباعة عند الطلب (`GET /disbursements/{disbursement}/print`، محمي بـ `disbursements.print`) يعرض الأرقام فقط مع بيانات الجمعية واليتيم والمسؤول والفترة والموظف وخانة فارغة للتوقيع/البصمة، دون إرفاق أو عرض أي مستندات مرفوعة أو صورة ختم/بصمة اليتيم المحفوظة في ملفه. *(تم التحقق في `ef4a4d7`: مراجعة مستقلة `PASS`، `Phase04S3Test` `3/3` / `91 تأكيداً`، `Print.test.tsx` `2/2`)*

## 6. شروط الإغلاق

تُعتمد المرحلة `DONE` فقط بعد اجتياز `S1`–`S4` و`AC1`–`AC6` للمراجعة المستقلة دون أي ملاحظات `Critical`/`Major`.

## 7. سجل التحقق

- **الفحوصات:** `S1` (`f8becf6`، `REVIEW = PASS`، فحص MariaDB الحي `up → down → up` `[8] Ran`) • `S2` (`e0167ea`، `REVIEW = PASS WITH MINOR NOTES`، أُغلقت `m-1` في `S4`) • `S3` (`ef4a4d7`، `REVIEW = PASS`، `0/0/0`) • `S4` (`f532e4f`، `REVIEW = PASS WITH MINOR NOTES`، `0/0/2`) • `php artisan test`: `133/133 passed` (`1914 تأكيداً`) • `npm run typecheck`: ناجح • `npm test` (`vitest`): `17/17` ملفاً (`43/43` اختباراً) • `npm run build`: ناجح • `NO_RAW_HEX=OK` • `0` مسارات `DELETE` للمرحلة 04 • `0` مسارات مرفقات.
- **الحكم:** `DONE — VERIFIED (PASS WITH MINOR NOTES: 0 Critical / 0 Major / 2 Minor)`
- **ملاحظات / بنود مفتوحة:** ملاحظتان طفيفتان غير معطلتين من مراجعة `S4`: `m-1` (استعلام `paymentMethods` في `OrphanController::show()` عند `canCreateDisbursement` دون `canViewDisbursements`) و`m-2` (بقاء `guardian_id` في `disburseForm` ضمن `Orphans/Show.tsx` على قيمته الأولية بعد استبدال المسؤول من نفس الصفحة حتى تغييره يدوياً، مع بقاء الحماية الخلفية `BR-04` مفعَّلة بالكامل).
