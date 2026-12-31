# COMPONENTS_CATALOG.md — Approved UI Components Catalog

Canonical catalog of approved components aligned with the MIRAGE reference system (`Cloud-Subscription` and `Perfumes_v2`). **Reuse these components across projects before building custom equivalents.**

---

## 1. Core Primitives (`COMPONENTS/`)

| Category | Approved Components | Notes |
|---|---|---|
| **Buttons** | `Button`, `IconButton` | Primary, secondary, outline, ghost, destructive; sharp `0px` corners in `modern` |
| **Inputs** | `Input`, `Textarea`, `Label` | Clear focus ring (`--ring`), autofill matched to `--card` / `--foreground` |
| **Selects & Toggles** | `Select`, `Checkbox`, `Switch`, `DropdownMenu`, `Tabs` | Portal-based `Select` and `DropdownMenu` with hairline dividers; clean underline `Tabs` |
| **Identity** | `Avatar` | Image with initials fallback (`sm`/`md`/`lg`), pairs with `DropdownMenu` in `Header` for user account |
| **Cards** | `Card`, `StatCard`, `ConnectedKpiBar`, `OpenKpiStrip`, `MediaCard`, `ContentCard`, `InfoCard`, `SummaryCard`, `ServiceStatusCard` | Flat transparent with `1px` hairline border (`theme-card`); `MediaCard` covers title+body, image+title, and image+title+body layouts; `ConnectedKpiBar` uses a single bordered bar with vertical dividers; `OpenKpiStrip` is borderless directly on the canvas |
| **Feedback & Status** | `Alert`, `Badge`, `StatusBadge`, `Toaster`, `Tooltip` | Prefer unboxed high-contrast status inks (`--status-*`) inside dense tables |
| **Overlays** | `Dialog`, `Drawer`, `ConfirmationDialog` | Uses `glass-modal` surface; destructive confirmations require explicit action |

---

## 2. Data Display (`COMPONENTS/TABLES/`, `COMPONENTS/DATA_DISPLAY/`)

| Component | Purpose | Standard Features |
|---|---|---|
| `DataTable` | Primary tabular record listing | Hairline borders, `--table-row-alt` zebra wash, `--table-row-hover`, RTL alignment |
| `Pagination` | Bounded page navigation | Consistent page size, count display, tabular numerals |
| `StatusBadge` | Record lifecycle/state indicator | Semantic color mapping (active, warning, info, error) |
| `EmptyState` | No-data / zero-result state | Clear message + optional primary action |
| `LoadingState` | Async loading feedback | Subtle skeleton/spinner matching flat architectural style |
| `AnnualPaymentTimeline` | Compact 12-month horizontal payment row | Sponsor/header + orphan/subtitle over a full-width `01`–`12` row with payment mark and amount |
| `SponsorLineTimeline` | Multi-row horizontal line with month circles | One sponsor header over multiple rows (name + age) with a straight line and 12 opaque circular monthly nodes |
| `SponsorStemTimeline` | Month-name circles with vertical stems to amounts | Small circle per month name, vertical connector line down to paid amount, dashed circles for upcoming months |

---

## 3. Forms (`PATTERNS/FORMS/`)

| Component | Purpose | Standard Features |
|---|---|---|
| `FormField` | Labeled input wrapper | Label, control, helper hint, inline validation error |
| `DatePicker` | Date selection control | Unified `color-scheme` for light/dark modes |
| `FilterDrawer` | Multi-criteria table filtering | Slide-over drawer keeping main view clean |
| `RangeInput` | Numeric/amount range filtering | Min/max bounds with tabular numerals |

---

## 4. Layout Shell (`LAYOUTS/`)

| Component | Purpose |
|---|---|
| `AppLayout` | Root shell combining sidebar, header, main content, and canvas glow |
| `Sidebar` | Persistent navigation panel using `--sidebar-*` tokens (drawer on mobile) |
| `Header` | Top bar with page context, theme toggle, notifications, user menu |
| `PageHeader` | Title, subtitle, breadcrumbs, and primary page action slot |
| `MainContent` | Scrollable content container with consistent horizontal rhythm |
| `Footer` | Compact system metadata footer (when applicable) |

---

## 5. Composite Patterns (`PATTERNS/`)

| Pattern | Standard Composition |
|---|---|
| **CRUD** | `PageHeader` + Search/Filter bar + `DataTable` + `Pagination` + Form `Dialog`/`Drawer` + `ConfirmationDialog` |
| **Search & Filters** | Inline search input + `FilterDrawer` trigger + active filter summary + reset action |
| **Data Tables** | Hairline table with tabular numerals, unboxed status ink, row action menu, and responsive mobile card fallback |
| **Forms** | Grouped `FormField` grid inside `ContentCard` or `Drawer`, clear submit/cancel footer, server error mapping |
| **Dashboards** | `StatCard` KPI row (`.font-numeral` / `.hero-numeral`) + summary cards + chart slots using `--chart-1..4` |

---

## 6. Package Status (`PACKAGES/`)

- `PACKAGES/REACT/components/` — Canonical React implementation source (mirror from `Cloud-Subscription` reference).
- `PACKAGES/VUE/components/` — Vue implementation source sharing the exact same CSS tokens and visual contracts.
