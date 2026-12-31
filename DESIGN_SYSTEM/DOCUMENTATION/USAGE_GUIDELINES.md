# USAGE_GUIDELINES.md — Design System Usage Rules

Rules for consuming `DESIGN_SYSTEM/` consistently across projects so every system shares one recognizable company identity.

---

## 1. Non-Negotiable Rules

1. **Use tokens, never raw hex values:** Always reference CSS variables (`--background`, `--primary`, `--border`, `--status-*`, etc.) instead of hardcoding colors inside components or pages.
2. **Preserve the architectural default:** Keep `0px` corners, flat transparent bordered cards, and hairline dividers in `modern` theme. Do not mix rounded pills/cards with sharp architectural elements on the same screen.
3. **One source of truth for status colors:** Use semantic tokens (`--success`, `--warning`, `--info`, `--destructive`) and unboxed high-contrast inks (`--status-active`, `--status-warning`, `--status-info`, `--status-error`). Never invent ad-hoc status colors.
4. **Always verify both color modes:** Every new screen or component must remain crisp, legible, and properly contrasted in **both Light Editorial and Dark Obsidian** modes.
5. **Respect RTL-first layout:** Align text, tables, drawers, directional icons, and row gradients for RTL (`direction: rtl`). Keep codes, emails, phone numbers, and URLs cleanly formatted.
6. **Tabular numerals everywhere:** Apply `.font-numeral` / `tabular-nums` to KPIs, currency amounts, counts, IDs, dates, and table numbers so columns align precisely.

---

## 2. Accent Customization Per Project

- Projects **may** override `--primary` (and its derived hover/subtle/border tokens) using an approved preset from `DESIGN_GUIDELINES.md` (e.g., Cyber Magenta `#ff167b` default, or Blue `#2563eb` as in `Perfumes_v2`).
- Projects **must not** alter the neutral slate surface hierarchy, typography pair (`Tajawal` + `Chakra Petch`), radius system, hairline border language, or atmospheric canvas structure.

---

## 3. Do's and Don'ts

| Do | Don't |
|---|---|
| Reuse approved components from `COMPONENTS_CATALOG.md` | Build a parallel button, modal, badge, or table from scratch |
| Keep cards flat with `1px` hairline borders (`theme-card`) | Stack heavy opaque drop shadows or thick neon borders |
| Use `glass-popover` / `glass-modal` for floating overlays | Render transparent unreadable dropdowns over the canvas |
| Use unboxed `--status-*` ink in dense data tables | Wrap every table cell in a loud pill badge |
| Design for bounded lists with `Pagination` and `EmptyState` | Render unbounded raw tables without empty/loading states |
| Keep KPI cards quiet and luxurious: understated label + large tabular numeral | Clutter KPIs with decorative green/blue percentages or filler captions |
| Balance Drawer/Filter footer actions in a clean equal 2-column grid | Cramp Reset/Apply buttons unevenly in one corner |
| Use uniform `border-2` semantic borders on `Alert` and `Toast` (with blue for `update` and bottom timer bar on `Toast`) | Put a thick single-side accent stripe next to thinner borders |
| Confirm destructive actions with `ConfirmationDialog` | Trigger permanent deletes on a single accidental click |

---

## 4. Adding or Changing Components

- Before adding a new component to a project, check `COMPONENTS_CATALOG.md`.
- If a component is **reusable across company systems**, promote it into `DESIGN_SYSTEM/` (spec + `PACKAGES/` implementation + catalog entry).
- If a component is **strictly domain-specific** (one project only), keep it inside that project while still building it from `DESIGN_SYSTEM/` primitives and tokens.
