# API_CONTRACT.md — غير منطبق (Laravel + Inertia.js)

- **الحالة:** `NOT APPLICABLE`

يستخدم هذا المشروع **Laravel + Inertia.js + React** كمشروع موحد (Monolith). تنتقل البيانات مباشرة من متحكمات Laravel إلى صفحات React عبر **خصائص Inertia Props**، وتُنفَّذ العمليات عبر مسارات الويب القياسية (`routes/web.php`) مع تحقق `FormRequest` ومصادقة الجلسات وحماية CSRF.

لا حاجة لعقد REST API منفصل في الإصدار الأول. إذا احتاجت المنظومة مستقبلاً لتطبيق جوال أو عملاء خارجيين، يُعاد تفعيل هذا الملف قبل بناء أي مسارات JSON.
