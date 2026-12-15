# Design audit

Theme stays navy `#011441` and yellow `#fec506` (`--brand-ink`, `--brand-canvas` `#e8f3fc`). Inter is loaded from the app, not a CDN.

## Before

List and show pages already used the shared Button, Input, Select, Card, DataTable, Tabs, Modal, Drawer, Toast, ConfirmDialog, and Skeleton from `resources/js/Components/ui`. Status colour was not one map. Work orders, quotes, and invoices printed a status word or picked a class in the page. Customers, technicians, and users each had their own pill colours. Agreements and projects used `Badge` with a local `tone()` function. Page titles repeated the same heading and yellow rule. Filter forms repeated the same card, but each page owned the markup.

## After

New shared pieces in `resources/js/Components/ui`:

| Piece | Role |
| --- | --- |
| PageHeader | Title, yellow rule, optional description, action slot |
| FilterBar | The filter card (labelled controls stay inside) |
| StatusBadge | One colour map from `resources/js/lib/status.ts` |
| EmptyState | Short empty message and an optional action |
| FormField, FormSection, StickyActions | Form grouping and a sticky save bar |
| Money, DateText, Quantity | `resources/js/lib/format.ts` |
| MoneyInput, DatePicker, Toggle, Stepper | Money, date, switch, and step controls |

`StatusBadge` tones: success (paid, active, completed, approved, accepted, renewed), info (sent, assigned, in progress, estimating, proposed), warning (partial, on hold, pending, expiring, recommended), danger (overdue, void, canceled, expired, declined, inactive, disabled, missed, required), neutral (draft, archived, anything unknown).

Wired onto: customers, technicians, users, equipment flag, work orders (list, job, my day), dispatch cards, quotes (list and show), invoices (list and show, overdue uses the overdue tone), agreements (list and show, including visits), projects (list and show).

Print CSS in `resources/css/app.css` hides the sidebar, the top bar, and the progress bar.

## Viewports

Checked in the browser after `npm run build`, signed in as the Northwind admin (`admin@northwind.test`).

| Width | Pages | Result |
| --- | --- | --- |
| 1280 | Dashboard, work orders | No page overflow. Filters sit in a card. Status column is on the job list. |
| 768 | Dashboard | Two-column tiles. Sidebar is the menu button. No page overflow. |
| 375 | Work orders, invoices, dispatch | Work orders stack the filters. Invoice cards stay inside the screen; the invoice table scrolls inside its card. Dispatch was a wide hour grid. It now lists each technician as a card, and the hour grid stays for tablet and desktop. |

`vue-tsc --noEmit` passed. `resources/js/lib/status.test.ts` passed (2 tests).
