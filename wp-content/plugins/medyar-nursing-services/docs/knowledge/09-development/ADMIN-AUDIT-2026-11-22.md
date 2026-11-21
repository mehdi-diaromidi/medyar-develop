# Admin audit — Medyar Nursing Services (22 Nov 2026)

Scope: every screen under «خدمات پرستاری» in wp-admin, compared with the partner plugin's admin (`affiliate-referral`, the approved reference).
Method: read all `admin/` code (both plugins), loaded every MNS screen on develop and checked markup, data and timings.

## 0. First finding: develop was serving an OLD admin

15 admin files and `assets/css/admin.css` / `assets/js/admin.js` on the server differed from the repository
(for example the dashboard showed raw English status slugs: `assigned`, `needs_review`, default WP blue instead of the status palette).
They were re-synced on 22 Nov. Reload with cache bypass before judging the current state.
**Process fix:** the admin folder must be part of every deploy (`deploy.ps1` list) or a full "sync admin" step.

## 1. The shell is the same as ARP, the depth is not

`MNS_Admin_Ui`, KPI cards, boxes, badges, tabs, notices are a copy of the ARP scaffold, so the *look* is consistent.
What ARP has and MNS lacks is what makes ARP useful:

| ARP admin | MNS admin |
|---|---|
| Status "views" (All / Waiting / … with counts), bulk actions, sortable columns, per-page screen option, filters in the table nav | Two selects + search, no counts, no bulk, no sorting, fixed 20 rows |
| Referral edit page: notes, timeline, status change with SMS | Order detail: key/value table, raw timeline, 6 separate small forms |
| Finance with tabs commissions / wallet / rules, wallet bridge, sync actions | Finance: 50-row lists, manual invoice by typing an order **ID**, no filters, no totals |
| Settings in 5 purposeful tabs (general+SMS tests, services, statuses, job types, tools) | Settings = one generic key/value form with technical keys and raw JSON textareas |
| WP dashboard widget, CSV export per list, digest SMS to admins | Dashboard KPIs only; CSV exists only for orders/invoices |

## 2. Screen by screen

### Dashboard (`mns-dashboard`)
- KPIs are four counters; no "today board" (who is late, who has not started), no trend, no money, no coverage alert.
- "Unassigned" and "Latest orders" lists show **code + Gregorian date + slot id** (`2026-11-28 · 4-8`), no patient name, no nurse, no district.
- `SLOT_LABELS` is hard-coded to four windows while the real slots are in settings (`4-8` … `20-24`), so labels drift.
- Status distribution is fine now, but is not a time series.

### Central monitor + order detail (`mns-monitor`)
- List columns: code, **phone only** (no patient name), service (primary only — multi-service orders and extras are invisible), when (Gregorian), nurse, status, source, created.
  No district, no price/invoice state, no date/nurse/service filters, no counts per status, no bulk.
- Detail: raw `province_code` (`THR`), district number, `essentials` printed with raw keys (`serum_type`), no line items, no price, no invoice/payment panel
  (only a link to Finance), no patient/nurse cards, no step states (checklist/drug/report), no edit of date/slot/address.
- Timeline prints raw machine actions (`create`, `assign`, `cancel_admin`) and no actor.
- Errors use `wp_die()` → white screen, the typed reason is lost.
- Cancel/assign/start/end/unlock/note are six unrelated forms on one card; no confirmation modal, no "why" on reassign.

### Assignment (`mns-assign`)
- 40 rows × (assign form + cancel form) = 16+ forms; every row renders a plain `<select>` with **all** approved nurses (100+ options per row, not searchable).
- Suggestions are shown as text lines with a reason string; no score, no availability, no distance/district match, no workload.
- Page and detail do not show the patient's gender preference reason or the A-13 state.

### Nurses (`mns-nurses`)
- The list is `LIMIT 100`, **no pagination** — with 103 nurses the last ones are silently missing (verified: exactly 100 rows).
- Columns: name, status, gender, national ID, applied at. Missing: city/districts, accepting on/off, orders done, rating, cancel rate, last activity, wallet.
- Profile fields collected at sign-up (license, qualification, experience, workplace, about) are **not shown** on the detail page.
- Detail = application data + documents + approve/reject/suspend + service allow-list. No schedule/regions view, no performance, no earnings, no internal notes, no contract state, no SMS.
- Suspend/reject without a reason field (reject has one), no bulk approve.

### Phone order (`mns-manual-order`)
- Still the old single-service form: one `<select>` of 44 services (no categories, no extra services, no items), HTML `type=date` (Gregorian),
  four hard-coded slots, no availability (A-13) preview, no patient name, no address history, only female/male.
- Patient accounts are looked up by phone only; there is no admin screen to see "this patient's orders/addresses".

### Finance (`mns-finance`)
- Tab "unpaid": issuing an invoice needs the numeric **order ID** typed by hand; no search by order code/patient; unpaid rows show invoice number, `#order id`, amount only.
- "Share": last 50 paid invoices, no nurse filter, no totals, no period, no export of payouts.
- No revenue/payout/aging summary, no date filter, no per-nurse statement, no refunds/adjustments note.

### Services (`mns-services`)
- 12 tables (one per category) + one edit panel at the bottom that scroll-jumps; no quick toggle active, no bulk, no ordering, no category management.
- Checklist = textarea; config = raw JSON; inline `style=""` and an inline `<script>` in PHP.

### Settings (`mns-settings`)
- Generic renderer: label + technical key under every field, enums print raw values (`auto`, `manual`, `all_required_steps`),
  slots / districts / weights / reminders are **JSON textareas**.
- No grouping by task, no help text per setting, no validation preview, no change history.

### Tools / dev pages
- Self-test, E2E, Test Center, DB status, Reset live in the same menus as production screens. They need a clear "developer" area or a production switch.

## 3. Cross-cutting problems
1. Third-party notices (9 on every screen on develop) push the page content below the fold; MNS screens should suppress foreign notices and print only their own.
2. Raw English/technical strings everywhere (actions, enums, keys, province codes). One label dictionary is needed.
3. Dates are Gregorian in tables and details; Jalali + relative time everywhere.
4. Errors → `wp_die`; need inline error notices with preserved input.
5. N+1 lookups per row (`MNS_Services::get`, `get_userdata`) in list tables; one JOIN query per page.
6. No screen options, no sorting, no saved filters, no column chooser.
7. No audit trail view for admin actions (who changed a setting / assigned / cancelled).
8. Capabilities: everything is `manage_options` or one `CAP_MANAGE`; no split between support, finance and nurse-management roles.
9. Menu hygiene: duplicate slug constants (`mns-assign` vs `MNS_Admin_Orders::SLUG`), legacy `handle_phone_order`, stub views.

## 4. What an operator actually needs (workflows)
1. **Morning triage**: what is unassigned, what starts in the next 2 h without a nurse, who has not started 30 min after the window, what is waiting for an invoice, what is unpaid.
2. **Assign fast**: choose a nurse with district + availability + workload visible, in two clicks, with a reason when overriding.
3. **Talk to people**: call/copy phone of patient and nurse, see full context of an order without opening six pages.
4. **Fix an order**: change time/address/nurse/services, cancel with reason and who is at fault, add an extra service and re-price.
5. **Money**: issue invoice with a suggested amount (service price range), record payment, see nurse share and wallet status, unpaid aging, per-nurse statement.
6. **Manage nurses**: approve in bulk, see performance, suspend with reason, edit coverage/services, notes, documents.
7. **Know the demand**: where orders are red (no nurse) by district/slot — decides recruiting.
8. **Customers**: search a patient by phone/name → orders, addresses, invoices.
9. **Communicate**: SMS templates/log/test (patterns are not set yet).
10. **Configure safely**: settings with human controls, preview and history.

## 5. Proposed plan (waves)
**A — Foundations and quick wins (1 day, can start now)**
- Sync admin on deploy; hide foreign notices on MNS screens; label dictionary (actions, enums, slots from settings, provinces); Jalali dates; inline errors instead of `wp_die`.
- Fix nurses list (pagination, status views with counts, filters, accepting, city); show all profile fields.
- Dashboard: "today board" + lists with patient/service/nurse/district; money KPI.

**B — Orders (core ops)**
- Orders list: status views with counts, filters (date range Jalali, nurse, service/category, district), columns (patient name, items, nurse, amount/invoice state), sortable, per-page, bulk actions.
- Order detail redesign (summary header + sticky action bar, items, invoice/payment, patient & nurse cards, step states, human timeline with actors, edit fields).
- Assignment board with searchable nurse picker, scored suggestions, availability and workload.
- Phone order = patient wizard logic (categories, items, extras, Jalali picker, A-13 preview).

**C — Nurses 360**: list + profile (coverage, schedule, performance, earnings, notes, docs preview), bulk approve, export.

**D — Finance and reports**: invoices list (all statuses, filters, totals), nurse statements and payout view (wallet bridge), revenue/aging/demand-coverage reports, CSV per list.

**E — Services and settings**: category-based services screen with inline toggles and a real checklist editor; settings rebuilt as task tabs with human controls (slots, districts, weights, SMS templates/test/log); change history.

**F — Platform**: patients page (customer 360), global search, WP dashboard widget, split capabilities, move dev tools behind a developer switch.

Suggested split: Wave A by Claude directly; B–E as Cursor briefs (RUN-H…) supervised by Claude, one wave at a time with live verification.
