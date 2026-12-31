# ROADMAP.md — خارطة مراحل التنفيذ *(نسخة عربية مؤقتة)*

نظرة موحّدة على جميع مراحل الإصدار الأول واعتمادياتها وحالتها. **لا تبدأ أي مرحلة قبل اعتماد `SPEC.md` بحالة `APPROVED`.**

## المراحل

| المرحلة | المجلد | الهدف | الجداول المضافة | تعتمد على | الحالة |
|---|---|---|---|---|---|
| Phase 00 | `phases/phase_00_foundation/` | تأسيس Laravel + Inertia.js + React، **ترحيل جميع الجداول الـ 25 (`DATABASE.md` 1–25)**، واجهة MIRAGE، مصادقة الجلسات، الصلاحيات، سجل التدقيق، الإعدادات | **ترحيل كامل الـ 25 جدولاً مسبقاً** (+ البذور الأساسية) | — | `DRAFT` |
| Phase 01 | `phases/phase_01_families_orphans/` | الأسر، الأيتام المستقلين، المسؤولين التاريخيين، البحث، وإنهاء الاستفادة | `families`, `orphans`, `guardians` | `phase_00` | `DRAFT` |
| Phase 02 | `phases/phase_02_sponsors_sponsorships/` | الكفلاء، الفئات العمرية، القيم السارية، الكفالات، منع التداخل، وتنبيهات الأعمار | `age_brackets`, `sponsorship_rates`, `sponsorship_rate_items`, `sponsors`, `sponsorships`, `alerts` | `phase_01` | `DRAFT` |
| Phase 03 | `phases/phase_03_collections_receipts/` | إيصالات القبض متعددة الأيتام/الأشهر، منع ازدواج الشهر، الطباعة، والعكس | `receipts`, `receipt_items`, `treasury_transactions` (مقبوضات) | `phase_02` | `DRAFT` |
| Phase 04 | `phases/phase_04_entitlements_disbursements/` | فصل الأرقام المالية الثلاثة، الصرف للمسؤول المعتمد، إيصال التوقيع/البصمة، المرفقات الخاصة، والعكس | `disbursements`, `disbursement_items`, `attachments` | `phase_03` | `DRAFT` |
| Phase 05 | `phases/phase_05_expenses_treasury/` | بنود الجمعية، المخصصات الشهرية، المصروفات والمرتبات الإجمالية، التجاوزات، وعزل الخزنة والفائض | `expense_categories`, `expense_category_allocations`, `association_expenses` | `phase_03` | `DRAFT` |
| Phase 06 | `phases/phase_06_in_kind_aid/` | أنواع وصرف المساعدات العينية للأسرة أو اليتيم (بدون مخازن) | `in_kind_aid_types`, `in_kind_aid_disbursements` | `phase_01` | `DRAFT` |
| Phase 07 | `phases/phase_07_dashboards_reports/` | لوحة الإدارة، التقارير، الطباعة، وتصدير PDF/Excel بصلاحيات وتدقيق | — (طبقة قراءة وتقارير) | `phase_04`, `phase_05`, `phase_06` | `DRAFT` |

> **استراتيجية الترحيلات:** تُنشأ وتُرحَّل **جميع الجداول الـ 25** الواردة في `DATABASE.md` (`1`–`25`) دفعة واحدة بالترتيب الطوبولوجي الصارم في **`phase_00` (`S2`)** قبل بدء تنفيذ المراحل الوظيفية، وبذلك تكون كل العلاقات (`FK`) مكتملة منذ البداية دون أي روابط مؤقتة.

> **ملاحظة اعتماديات:** تحدد هذه الخارطة **قيود الاعتماديات وليس ترتيباً تسلسلياً جامداً**. يُسمح بتنفيذ المراحل المستقلة بالتوازي فقط عند عدم تعارض الملفات أو الترحيلات (مثل `phase_04` و`phase_05` بعد `phase_03`، أو `phase_06` بعد `phase_01`)، وتُجمع تقارير المطابقة النهائية للخزنة في `phase_07` بعد اكتمال ما قبلها.
