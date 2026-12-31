# PROMPT.md — قالب التشغيل اليومي الموحد

انسخ القالب التالي في كل عملية وحدّد فقط القيم المطلوبة بين الأقواس:

```text
Start from AGENTS.md and follow FRAMEWORK/WORKFLOWS/[OPERATION].md.

Operation: [ANALYZE | EXECUTE | REVIEW | RECOVERY]
Phase: [PHASE_ID]
Slice: [SLICE_ID]
Objective / Issue: [OPTIONAL]

Stay strictly within this operation and slice.
Do not modify code during ANALYZE or REVIEW unless explicitly requested.
Do not start the next slice automatically.
```

---

## مرجع سريع للعمليات

| العملية | الوظيفة |
|---|---|
| `ANALYZE` | تحليل المرحلة أو الشريحة وإعداد خطة واضحة **دون تعديل الكود** |
| `EXECUTE` | تنفيذ الشريحة المعتمدة والتحقق منها وتحديث `[x]` بعد النجاح الفعلي فقط |
| `REVIEW` | مراجعة مستقلة للـ Diff والاختبارات ومعايير القبول **دون إصلاح صامت** |
| `RECOVERY` | تشخيص السبب الجذري **وإصلاح آثاره ضمن النطاق** مع الحفاظ على العمل الصحيح السابق |

## مثال جاهز (بدء تحليل المرحلة 00)

```text
Start from AGENTS.md and follow FRAMEWORK/WORKFLOWS/ANALYZE.md.

Operation: ANALYZE
Phase: phase_00_foundation
Slice: S1
Objective / Issue: Inspect repository readiness and confirm plan for Laravel + Inertia.js + React + MIRAGE bootstrap.

Stay strictly within this operation and slice.
Do not modify code during ANALYZE or REVIEW unless explicitly requested.
Do not start the next slice automatically.
```

## ضوابط أساسية
- نجاح `ANALYZE` لا يعني إذناً تلقائياً ببدء `EXECUTE`.
- نجاح `REVIEW` لا يعني انتقالاً تلقائياً للشريحة التالية.
- قرار الانتقال بين كل عملية وأخرى يبقى بيدك دائماً.
