# DESIGN_GUIDELINES.md — MIRAGE Visual Identity & Foundations

Canonical visual identity derived from the company reference system (`Cloud-Subscription`, mirrored in `Perfumes_v2`). **All new projects must inherit these foundations for a unified company identity.**

---

## 1. Visual Philosophy: MIRAGE (Editorial Architectural)

- **Default Theme (`modern`):** Sharp, flat, architectural aesthetic with **`0px` border radius**, transparent bordered cards, hairline dividers, and a seamless atmospheric radial canvas glow.
- **Color Modes:** Supports **Light Editorial** (`:root`) and **Dark Obsidian** (`.dark`).
- **Direction:** **RTL-first** (`direction: rtl`) with clean bidirectional handling for numerals, codes, and Latin strings.
- **Legacy Theme (`[data-visual-theme="legacy"]`):** Optional rounded glassmorphic theme kept only for backward compatibility with older projects.

---

## 2. Typography

| Role | Font Family | Weights | Key Settings |
|---|---|---|---|
| **Primary UI & Copy** | `Tajawal` (`system-ui, -apple-system, sans-serif`) | `400`, `500`, `700`, `800` | Clean Arabic/Latin parity; default `html` font |
| **Data & Numerals (`.font-numeral`)** | `Chakra Petch` (`Tajawal` fallback) | `300`, `400`, `500` | `letter-spacing: 0.04em`; `tnum`, `lnum` (tabular lining numerals) |
| **Watermark Display (`.hero-numeral`)** | `Chakra Petch` (`Tajawal` fallback) | `500` | `line-height: 0.86`; `letter-spacing: 0.1em`; soft `--numeral-grad` text clip (subtle corner anchor, never overpowering) |

- Financial metrics, counts, IDs, dates, and table numerals must use tabular lining numerals (`font-feature-settings: 'tnum' on, 'lnum' on`).
- Never mix decorative weights into body copy; keep hierarchy crisp through size, color ink, and spacing.

---

## 3. Shape & Corner Radius

| Token | Modern (Default) | Legacy (Optional) |
|---|---|---|
| `--radius` | `0px` | `0.75rem` (`12px`) |
| `--radius-card` | `0px` | `1rem` (`16px`) |
| `--radius-control` | `0px` | `0.625rem` (`10px`) |
| `--radius-badge` | `0px` | `9999px` |
| `--radius-window` | `0px` | `1.25rem` (`20px`) |

---

## 4. Core Color Tokens (HSL)

Reference baseline uses HSL custom properties so every surface and theme stays coherent.

### Surfaces & Neutrals

| Token | Light Mode | Dark Mode |
|---|---|---|
| `--background` / `--shell` | `220 33% 97%` | `218 28% 8%` |
| `--foreground` | `222 45% 9%` | `216 45% 97%` |
| `--card` | `215 35% 95%` | `216 28% 11%` |
| `--popover` | `216 38% 97%` | `216 28% 12%` |
| `--secondary` | `214 28% 92%` | `215 26% 12%` |
| `--muted` | `214 28% 93%` | `215 24% 11%` |
| `--muted-foreground` | `215 19% 35%` | `211 19% 71%` |
| `--border` | `215 24% 82%` | `215 18% 25%` |
| `--input` | `215 24% 78%` | `215 18% 29%` |
| `--overlay` | `222 47% 8%` | `224 45% 4%` |

### Primary & Accent

| Token | Light Mode | Dark Mode |
|---|---|---|
| `--primary` (Default: Cyber Magenta) | `333 86% 47%` | `334 100% 54%` |
| `--primary-hover` | `333 88% 41%` | `334 100% 59%` |
| `--primary-foreground` | `0 0% 100%` | `0 0% 100%` |
| `--primary-subtle` | `333 82% 94%` | `334 72% 16%` |
| `--primary-subtle-foreground` | `333 86% 36%` | `336 86% 76%` |
| `--primary-border` | `333 70% 74%` | `336 56% 39%` |
| `--accent` (Electric Cyan) | `201 97% 34%` | `201 90% 56%` |
| `--accent-foreground` | `0 0% 100%` | `218 40% 7%` |
| `--ring` | `333 86% 47%` | `334 100% 54%` |

**Approved Accent Presets** (projects may override `--primary` while keeping all neutral and semantic tokens intact):
- Magenta (`#ff167b`, default) · Cyan (`#0284c7`) · Blue (`#2563eb`) · Indigo (`#4f46e5`) · Violet (`#7c3aed`) · Emerald (`#059669`) · Amber (`#d97706`).

### Semantic & Status Tokens

| Semantic Role | Solid (Light / Dark) | Subtle BG (Light / Dark) | Subtle Ink (Light / Dark) | Border (Light / Dark) |
|---|---|---|---|---|
| **Success** | `152 69% 34%` / `40%` | `152 76% 94%` / `45% 16%` | `152 69% 25%` / `75% 80%` | `152 55% 78%` / `45% 32%` |
| **Warning** | `38 92% 45%` / `50%` | `45 93% 94%` / `38 45% 16%` | `32 81% 29%` / `45 92% 80%` | `43 85% 78%` / `38 45% 32%` |
| **Info** | `201 97% 34%` / `200 91% 56%` | `201 80% 92%` / `202 68% 14%` | `201 95% 28%` / `200 90% 72%` | `201 66% 72%` / `200 68% 36%` |
| **Destructive** | `0 76% 48%` / `55%` | `0 86% 96%` / `0 50% 18%` | `0 72% 38%` / `0 90% 84%` | `0 74% 82%` / `0 50% 34%` |

### High-Contrast Unboxed Status Inks (preferred in tables)

| Token | Light Mode | Dark Mode |
|---|---|---|
| `--status-active` | `152 78% 28%` | `152 78% 52%` |
| `--status-warning` | `30 95% 36%` | `38 96% 58%` |
| `--status-info` | `201 98% 34%` | `198 96% 60%` |
| `--status-error` | `0 82% 44%` | `0 88% 64%` |
| `--status-update` | `217 91% 48%` | `217 91% 64%` |

### Sidebar Tokens

- Light: `--sidebar-background: 216 33% 96%`, `--sidebar-foreground: 222 32% 22%`, `--sidebar-accent: 214 28% 90%`, `--sidebar-border: 215 24% 84%`.
- Dark: `--sidebar-background: 218 28% 8%`, `--sidebar-foreground: 213 32% 88%`, `--sidebar-accent: 215 24% 15%`, `--sidebar-border: 215 18% 22%`.

---

## 5. Atmospheric Canvas & Surface Elevation

- **Full-Page Canvas (`--canvas-glow`):** Layered radial cyan and magenta ellipses over a subtle vertical base gradient (`#ecf1f7 → #f5f7fb` light; `#161e2a → #0f141c` dark), fixed to viewport.
- **Cards (`theme-card` / `glass-panel`):** Flat transparent surface with `1px` hairline border (`border-border`) and `box-shadow: none`. No heavy opaque boxes over the canvas.
- **Overlays (`glass-popover` / `glass-modal`):** Reuse `--background` + `--canvas-glow` with crisp border and depth shadow (`0 16px 36px -12px rgba(15,23,42,0.16)` light / `0 16px 40px -12px rgba(0,0,0,0.72)` dark for popovers; `0 24px 60px -16px` / `0 24px 64px -16px` for modals).
- **Tables:** Transparent header and rows separated by `1px` hairline bottom borders; even rows receive subtle directional wash (`--table-row-alt`); hover uses `--table-row-hover`.
- **Scrollbars:** Flat square `8px` trackless scrollbar using `--primary` at `0.65` opacity (`0.9` on hover), `0px` radius, no arrow buttons.

---

## 6. Charts & Data Visualization

| Token | Light Mode | Dark Mode |
|---|---|---|
| `--chart-1` | `333 86% 47%` (Primary) | `334 100% 54%` |
| `--chart-2` | `201 97% 34%` (Cyan Accent) | `200 91% 56%` |
| `--chart-3` | `215 22% 40%` (Neutral Slate) | `213 38% 82%` |
| `--chart-4` | `152 69% 34%` (Emerald) | `156 68% 46%` |
