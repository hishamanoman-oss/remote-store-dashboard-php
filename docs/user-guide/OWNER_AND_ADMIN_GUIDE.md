# دليل المالك والمدير العام | Owner & Admin User Guide

---

## القسم العربي (Arabic Guide)

### 1. لوحة القيادة والتحليلات اللحظية (`/dashboard`)
- تعرض مؤشرات صافي المبيعات، الإيرادات المحصلة، عدد الطلبات، متوسط قيمة السلة، والربحية الموثقة مع مؤشر حارس دقة التكاليف (`Profit Guard`).
- تتحدث البيانات لحظياً عبر `Laravel Reverb` عند وصول دفعات مزامنة جديدة من نقاط البيع المحلية.
- تدعم مقارنة الأداء الفعلي بأهداف الأداء المحددة للفروع (`Performance Targets`) وعرض رسوم Chart.js التفاعلية.

### 2. إدارة التعددية والفروع والمستودعات (`/organization/branches`)
- يمكن لمستخدم واحد التبديل بين أكثر من منشأة (`Tenant`) من القائمة العلوية، وتصفية جميع التقارير والمخزون حسب الفرع أو المستودع.
- تخضع عمليات إنشاء الفروع والمستودعات والمستخدمين ومصادر الربط لحدود الباقة المفعلة (`PlanEntitlementService`).

### 3. مركز الربط والمزامنة (`/integrations`)
- عرض حالة اتصال كل فرع مع نقاط البيع المحلية (`live`، `delayed`، `offline`).
- إصدار رموز الربط ذات الاستخدام الواحد (`Enrollment Code`) لوكيل `.NET 10` المحلي، أو تشغيل مزامنة تجريبية فورية واستيراد ملفات CSV.

### 4. مركز الأوامر عن بُعد (`/commands`)
- يتيح إرسال أوامر تعديل محكومة إلى نقاط البيع (تحديث سعر صنف، تغيير حالة طلب، تعديل مخزون) مع مسار اعتماد ثنائي للمخاطر العالية وتوقيع رقمي `Ed25519`.

### 5. مركز التنبيهات والتقارير (`/alerts` و `/reports`)
- إعداد قواعد التنبيه المخصصة (انخفاض المخزون، هبوط المبيعات، ارتفاع الإلغاءات، تعثر المزامنة).
- تصدير التقارير الرسمية بصيغ `CSV` و`Excel (.xlsx)` و`PDF`، وجدولة إرسالها بالبريد الإلكتروني.

### 6. معالج التهيئة والباقات (`/onboarding` و `/billing`)
- إعداد بيانات المنشأة الجديدة والفرع الأول والمستودع واختيار الباقة المناسبة ومتابعة عدادات الاستهلاك الفورية.

---

## English Section (Executive & Admin Guide)

### 1. Real-Time BI Dashboard (`/dashboard`)
Monitor real-time Net Sales, Paid Revenue, Orders Count, Average Order Value, and Cost-Verified Gross Profit (with `Profit Guard` partial-cost indicators), updated over WebSockets (`Laravel Reverb`) and visualized via Chart.js.

### 2. Multi-Tenant & Branch Governance (`/organization/branches`, `/team`)
Switch seamlessly between authorized tenant workspaces, manage branch-scoped warehouses, and enforce role-based access control (`RBAC`) and `user_branch_access` isolation.

### 3. Integration Center & Agent Lifecycle (`/integrations`)
Monitor POS connector freshness, generate single-use **Enrollment Codes** for the `.NET 10` Windows Sync Agent, map external schemas to canonical entities, and import CSV snapshots.

### 4. Remote Command Center (`/commands`)
Request and approve high-integrity remote POS write commands (`product.price.update`, `order.status.update`, `inventory.stock.adjust`) protected by dual-control approvals and `Ed25519` cryptographic verification.

### 5. Alerts, Scheduled Reports & Commercial Billing (`/alerts`, `/reports`, `/billing`, `/onboarding`)
Configure anomaly notification rules, download auditable CSV/Excel/PDF reports, manage scheduled report delivery, run the 4-step tenant onboarding wizard, and inspect live subscription quota meters.
