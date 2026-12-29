# Changelog

All notable changes to the inventory system, grouped by date, newest first. Work that isn't committed yet sits under **Unreleased**. Earlier entries were rebuilt from the git history.

## 2026-12-29

### Added
- A **User Manual** inside the system. Click the book icon at the top of any signed-in page for 50 short guides, such as "How to receive a delivery", with current screenshots you can enlarge. It opens on an **Overview** page, with every guide listed beside it. Search them by keyword, or filter them by job: Requester, Receiving & stock, Approver, Issuer, Property officer or Administrator. Guides for administrators only show to administrators.
- A **?** beside **Item Name** when adding or editing an item, asking for the exact full name: brand, model or size, and what the product is, such as "Epson 005 Black Ink Bottle". The walkthrough and both manuals say the same, so similar items aren't mixed up.
- A weekly expiry email. Every Monday at 07:00, staff with stock alerts on get a list of the batches that expire within 30, 60 and 90 days, soonest first, so they can be used in time. It also says how many expired batches still need a write-off. No email is sent when there is nothing to report. The same **stock alerts** switch in Settings → Profile turns it on or off.

### Changed
- The Word manual is rewritten for the current screens and the HOARD name, with new screenshots. It now has the same guides as the manual inside the system.
- The sign-in page no longer shows a red asterisk (\*) beside Email Address and Password. Both are still required.
- The software packages behind the system are updated to fix known security problems. Confirming your password is now limited to 6 tries a minute.

### Fixed
- Deactivated users no longer get stock alert emails.

### Removed
- Sharing the site through Herd Expose, and the `TRUSTED_PROXIES` setting behind it. The system now always ignores forwarded headers, so faked ones can't change password reset links or get around the sign-in limit.

## 2026-12-28

### Added
- Administrators can choose who sees **Registration Requests**, with a switch in Configurations → Property Settings under Experimental Features.
- The request form shows how much of each item is available as a coloured badge, such as "33 x pieces available". The colours match Stock Monitoring: green is healthy, amber is at the reorder level, orange is critical and red is out of stock.
- A **?** beside the less obvious columns in the request windows explains what they mean, such as Free to approve, Outstanding, On Hand and Drawn From, without opening Details.

### Changed
- The system is now named **HOARD**, short for Hospital Operations Asset & Resource Database. Browser tabs and email senders use the short name. Point at the name in the sidebar to see the full name with the letters that form HOARD highlighted; signed-out pages show it under the short name, and emails sign off with it. When this update is installed, everyone needs to sign in again once.
- **Registration Requests** is now marked **Experimental Feature** and only administrators see it, until one of them shows it to all staff. The preventive maintenance system (PMSS) can still send requests while the page is hidden, and existing requests are kept.
- Required fields are marked with a red asterisk (\*) in every form, instead of a "Required" label.
- The requester's department or section is now called **Requesting Area** instead of Designation, on the request form, tracking page, request details and emails. Designation still means the job title of the people who approve, release and receive.
- The onboarding tour is now called the **walkthrough** everywhere, such as **Replay the walkthrough** in the user menu and Settings. On the public Supply Requests page, the button that starts it reads **Show me how**.

### Fixed
- The walkthrough now highlights every column a step describes. Before, "Committed and free" on Stock Monitoring lit up only Committed; steps on Adjustments, Transaction History and Stock Reconciliation had the same problem.

## 2026-12-23

### Added
- Sample ICT equipment for testing the PMSS connection: 300 computers, printers, network devices, UPS units, scanners and projectors on ICS and PAR documents across 40 offices. It is added by running `IctEquipmentSeeder` by hand, only adds records, moves no stock and refuses to run in production.

### Changed
- Field explanations in forms and windows moved into a **?** icon beside the field's name. Point at it, tap it or reach it with Tab to read the explanation; Esc closes it. Section instructions, warnings and error messages stay on screen.
- Receiving marks Attachments as Required, and corrections to a finalized ICS or PAR mark the reason as Required.

### Fixed
- PMSS no longer receives some ICT units twice, or risks missing recent changes, when it reads a long equipment list page by page.
- Fields side by side in a form stay level when one of them shows an error or has a long name. Before, the field next to it could shift out of line.

## 2026-12-22

### Added
- More lists can be sorted by clicking their column headers: Requisitions, Receiving, Adjustments, the Inventory Stock table, Stock Monitoring, Expiration Monitoring, Transaction History, Stock Reconciliation (both tables), Audit Logs, Property Tags, Registration Requests and Sticker Profiles. ICS can also be sorted by class, and the Property Register by status. Click a header again to reverse the order.
- **Get new requests** on Registration Requests asks PMSS to send its waiting requests now, so you don't have to wait for its next automatic send. The list updates as they arrive. Until PMSS is connected for this, the button only reloads the list and tells you so.

### Changed
- On phones, the column headers no longer show above the cards. One compact "Sort by" list with a direction button takes their place.
- Stock Monitoring, Expiration Monitoring, Transaction History and the Inventory Stock table no longer have separate sort controls on larger screens; use the column headers. Clear filters also puts the monitoring pages back in their usual order.
- PDF and Excel exports follow the order shown on screen, and name it when it isn't the usual one. Property tags still print in document order.
- Accepting a registration request from PMSS now fills in both the office and the location detail when the request gives them together, such as "Accounting Section (AS), Room 2". If the office isn't recognized, the full text goes in the location detail and you pick the office.

### Fixed
- Opening a searchable dropdown inside a window, such as **Inventory item** when accepting a registration request, no longer makes the whole window scroll. The list stays inside the window and only the options scroll. It opens upward when there is more room there. This applies to every searchable dropdown, including the office and item pickers.

## 2026-12-18

### Added
- The preventive maintenance system (PMSS) can now connect to the inventory system. With its own access key, it reads the list of ICT equipment and the computers, laptops and printers on finalized ICS/PAR documents, so maintenance is logged against real property records.
- A new **ICT Equipment** category. Laptops, desktops and printers that are property are already in it. Add other ICT items through the item form.
- **Registration Requests** under Property Management. When PMSS finds equipment that exists only on paper, it sends a request here. Accept it to open a draft ICS or PAR with the details filled in, then complete and finalize it as usual. Reject it with a reason. If the property number it gives is already used, the line is left blank and you're told to enter one. Removing the draft line puts the request back to Pending.

### Changed
- Deploying no longer wipes and reseeds the database. Data on the server, including the current demo records, is kept from one deploy to the next.

## Unreleased

### Added
- Adjustments and receipts now ask you to confirm, with a summary, before saving.
- Rejecting a request asks for the reason first, then asks you to confirm.
- The Items list shows current stock and can be sorted by it.
- Charts have a description and a data table for screen readers.
- Receiving and ICS/PAR forms ask before Cancel or X throws away typed work.
- Lists are readable on phones. Each table row becomes a card with its labels, status and buttons in view, so there is no more sideways scrolling.
- Inventory Stock has a Cards / Table switch. Cards stay the default, and the browser remembers your choice.
- Approving a request now asks first, with a summary of the lines and units and a note when a line is approved for less than requested. Nothing leaves stock until the request is released.
- Short explanations for FEFO, FIFO, RIS, ICS and PAR. Point at, tap or tab to the underlined term.
- Friendly error pages with a way back, for pages that don't exist, expired forms, missing access, server errors and maintenance.
- A "Skip to main content" link for keyboard users, and names on every dialog for screen readers.
- Requests, Approvals and Issuances are now one Requisitions page. Click a status chip (Needs action, Pending, Approved, Partially Issued, Issued, Rejected, Cancelled, All) to filter, with live counts. Open any request to review and approve it, release it, close its balance, cancel it or print its RIS in one window that follows its status. The old addresses still work and send you to the matching filter, and the sidebar has a single Requisitions item with a count of what needs action.
- Staff get an email for each new request, with a button that opens it. Turn it on or off with "New request alerts" in your profile settings, or in user management.
- Records now link to each other. Ledger references (receipt, issuance, adjustment) open their record. Items link to their batches and history, stock batches to their item and receipt, suppliers to their deliveries, and a request lists its issuances, RIS, ICS/PAR documents and audit entries. Links open the record straight away, and an unknown record shows a "not found" message.
- "Adjust" on a batch in Inventory Stock, Stock Monitoring and Expiration Monitoring opens the adjustment window with that batch already chosen (expired batches start as an expiry write-off). Adjustments can also be opened for viewing from the list.
- Close a request's remaining balance (Requisitions, in the window of an approved or partly issued request). When approved stock will never be released, give a reason and close it. The request ends as Issued with a "Closed with balance" note, the reserved quantity goes back to free stock, no stock moves, and the requester gets an email with the reason. The request tracker shows the closure too.
- Categories can now be edited, deactivated and reactivated from the menu on each row.
- The sidebar shows how many requests wait for approval and how many are ready to release.
- Items can be filtered by status and category, with a clear-filters button. Empty lists now say whether nothing matches your filters or nothing exists yet.
- Search and filters on Requests, Approvals, Issuances, Receiving, Adjustments, Items, Categories, Audit Logs and the tag queue are kept in the page address, so refreshing or going back keeps them and a filtered view can be bookmarked or shared.
- Receive Stock now has a searchable item picker.

### Changed
- The system is now named GBTRGHSC INVENTORY MANAGEMENT SYSTEM. The sidebar shows its short form, GIMS, so the name is no longer cut off.
- Searchable dropdowns work better with a keyboard and screen reader: they are named, return focus after a choice or Escape, and announce the highlighted option. Long item names wrap, with availability on a second line.
- On the request page, screen readers and keyboard users are taken to each new step and told the tracking result. The header no longer cuts off the system name on phones.
- Failed saves on long forms move to the first problem.
- Sortable table headers announce their direction, and row buttons name the record they act on.
- Button, heading and field wording uses consistent capitals and names.
- Remove buttons on multi-select tags are bigger and reachable with Tab.
- Audit Logs details and exports show readable field names and Yes/No.
- Error pages lead requesters to the request page, status emails show units and thousands separators, and result counts are announced.
- Escape now closes the guided tour.
- The approval window shows only Requested, Free to approve and the approved quantity. On hand and committed figures are under Details. Required fields are marked, and Reject sits apart from Approve.
- The release window stays open until the release goes through. If it fails, the reason shows there.
- Reject, cancel, delete and role changes use the app's own confirmation window instead of the browser's pop-up.
- Receiving is now called Receiving everywhere, and its button Receive Stock. The Delivery switch is now Delivery status, and the two dates explain what they mean.
- Each page has one green main button, its own browser tab title and a proper heading. Phones show the page name at the top.
- Sidebar labels wrap instead of being cut off, and Configurations opens to all three of its pages.
- The request portal uses plainer error messages, such as "Enter your name", and moves to the first field that needs attention. It also says that without an email, the tracking number is the only way to follow a request.
- The guided tour's requisition steps now show the single Requisitions page, its status chips and its request window.
- The old Requests, Approvals and Issuances addresses are gone. Use Requisitions and its status chips.
- The site can be shared through Herd Expose with correct https links, when TRUSTED_PROXIES is set locally. Unset, as in production, forwarded headers are ignored.
- Cancelled requests now show in rose, and "Needs action" in orange, everywhere a status is shown.
- The receiving, adjustment and ICS/PAR windows no longer close by accident from Esc or a click outside while you are typing. Use Cancel or the X.
- The request tracker is clearer. A cancelled request says Cancelled, "Released" is only ticked when the whole request is released ("Partly released" otherwise), and each status says what happens next.

### Fixed
- Buttons, links, grey text, badges and coloured numbers are easier to read in both light and dark themes (WCAG AA contrast).
- The large blank gap under the title card on the Reports page is gone.
- Livewire is updated to 4.4.9, which closes a security issue where a changed Host header could skip the password-confirmation and active-user checks.
- A cancelled request no longer shows "Pending" under Approved on the tracking page.
- The rejection email now includes the approver's remarks.
- Serial numbers that only look the same are now caught as duplicates. Full-width letters, hidden characters (such as zero-width spaces) and odd spaces no longer let the same serial be issued twice for one item.
- Every page now stops other websites from embedding it in a frame, so it can't be used for look-alike click tricks.
- "Forgot password" gives the same answer whether or not the email has an account, so nobody can use it to find out who has one.
- Adjustments and receiving now reject absurdly large quantities (over 1,000,000) with a clear message, instead of failing in the database.
- The public request tracker only opens a request through its tracking number. Before, a crafted request could open someone else's by guessing its id.
- Names and other text typed on the public request form always show as plain text in emails. Before, typed formatting could become a real link in an email sent by the system.
- The count beside Requisitions in the sidebar now appears on the first page load.
- A batch that expires today no longer shows "Expired" on Inventory Stock. It can still be issued that day, and the label now agrees with that.

## 2026-12-14

### Removed
- Two-factor authentication. Signing in now takes only your email and password, with no authenticator code or recovery codes. The two-factor section is gone from Settings → Security, which now only changes your password. Anyone who had it switched on will just use their password from now on.
- Laravel Nightwatch monitoring. Every page and dashboard update was waiting about half a second at the end to send monitoring data to an agent that wasn't running, so pages felt slow even when the work behind them took a fraction of that.

### Fixed
- The request portal's home page no longer hangs for up to 17 seconds when the hospital intranet is slow or down. The department and section list now comes from the saved copy first. When it has to be fetched, the page waits at most about 5 seconds. If the intranet doesn't answer, the last list that loaded is shown and the intranet is left alone for a minute before the next try. The form only shows its "can't load designations" message if the list has never loaded at all.
- Leaving the onboarding tour with "Open the real page" and then clicking Dashboard no longer sends you back to the first tour step. This happened every time after replaying the tour. The tour still starts by itself once per sign-in until you finish or skip it.
- The first login after a deployment no longer shows a "500 Server Error" on the dashboard. The dashboard loads several sections at once. The first time after a deploy, those requests could clash while preparing the same page templates on the Windows server, and one of them failed. Now they share the work safely.

## 2026-12-13

### Added
- Property Register (Property Management → Property Register). It lists every item on a finalized ICS or PAR with its accountable person, location, document and status. Pick a person to see everything under their name, with their item count and total cost. Filter by type, location and status (Active by default), search by item, property or serial number, open the source document, and export to PDF or Excel.
- ICS and PAR now record where the property is kept: an office (prefilled from the RIS office) and an optional room or detail. An office is required when finalizing, and changing it on a finalized document needs a reason, like any other correction.
- QR panel on property tags (temporary). A switch at Configurations → Property Settings, off by default. When it is on, the sticker stays one piece: the green tag and its header keep their full width, the field rows narrow, and a white QR box sits beside them, lined up with the fields. The QR code holds the tag's Inventory Item No. (ICS) or Property No. (PAR), and the number is printed under it. With the switch off, stickers print exactly as before.
- This changelog. The agent docs (CLAUDE.md, `.claude/agents/*`, ONBOARDING.md) now say to add an entry for every finished change.
- Laravel Nightwatch monitoring.

### Changed
- Deploys install Composer packages without dev dependencies.

### Fixed
- The first step of the Supply Requests page tour now highlights only the "Submit a request" / "Track a request" buttons instead of the full-width row around them.

## 2026-12-08

### Changed
- Faster login, new lookup indexes, and date filters that can use indexes.

### Removed
- Passkey sign-in.

## 2026-12-07

### Added
- PDF and Excel exports on every Monitoring page: Stock Monitoring, Expiration Monitoring, Transaction History, Stock Reconciliation and Audit Logs.
- Reports Excel export: totals rows, native charts and conditional formatting.
- Public read-only Reports API v1, with a guide.

### Changed
- The Reports Excel export is written with PhpSpreadsheet.

### Fixed
- Deploy clears the config cache before seeding.

### Security
- Updated vite-plus to 1.9.0 (GHSA-p79r-mf8q-r78h, GHSA-5qr3-w62x-jmwx).

## 2026-12-06

### Added
- Shared analytics service for Reports, with PDF and Excel exports.
- Receiving requires a PO number for purchases.
- The onboarding tour demonstrates the Add Category and Add Item modals.

### Fixed
- Migrations for the normalized serial-number unique index: the index is added before the old one is dropped, and its name is shorter.

## 2026-12-04

### Added
- Batch printing of ICS and PAR documents.
- Batch printing of RIS from requests, approvals and issuances.
- Project README and a user manual with screenshots and tools to regenerate them.

### Fixed
- RIS serial numbers continue onto the next panel.
- The onboarding tour describes user creation as it actually works.

## 2026-12-02

### Added
- The onboarding tour has a Back button, an All steps list and real demo modals. It closes only from its X.
- The single Monitoring step in the tour is now one step per page (Stock Monitoring, Expiration Monitoring, Transaction History, Stock Reconciliation, Reports, Audit Logs), each with demo data.

## 2026-12-01

### Added
- An onboarding tour for guests and staff on how the system works.
- Admin user management. Accounts are created by admins only.

### Changed
- Pages behind modals are dimmed, and date pickers stay inside modals.

### Fixed
- The Users sidebar item now shows as active when it should.

## 2026-11-30

### Added
- PAR letterhead and signatures. ICS and PAR have thicker borders and 10/8 pt type.

### Changed
- Major UI improvements.

### Fixed
- ICS/PAR are drafted when stock is released, so issued property is never left without a document.
- Charts draw on deferred pages after the loading skeleton is replaced.
- Findings from the Property Management QA sweep.

## 2026-11-29

### Added
- Emerald property tag sticker with a yellow border and a bold header.
- RIS: landscape half-sheet panels, printing at every stage, and a letterhead with both logos.
- ICS letterhead with the seal, a form box and a double rule.
- Seed data for property items, requisitions and ICS/PAR.
- GBTRGHSC and Bagong Pilipinas logos for property documents.
- Loading states, transitions and modals that open instantly.

### Fixed
- Long RIS header and footer text wraps to fit, and the title row is centred.

### Changed
- Transaction History finds the receipt supplier and request number with a join, for speed.

## 2026-11-27

### Added
- Property documents:
  - Property Settings.
  - A cost-based classifier: PPE, SPHV or SPLV.
  - A property flag on items.
- RIS (Requisition and Issue Slip) on the requisition flow.
- ICS (Inventory Custodian Slip), PAR (Property Acknowledgment Receipt) and an audit trail.
- Property tags with batch printing and sticker sheet profiles.
- Laravel Debugbar for development (`DEBUGBAR_ENABLED`).

### Changed
- Sidebar pages are prefetched on hover.

## 2026-11-26

### Added
- Laravel Telescope behind `TELESCOPE_ENABLED`.
- A searchable batch picker on adjustments.

### Changed
- Faster data loading, queries, caching and navigation:
  - Pages are deferred behind loading skeletons.
  - Dashboard widgets load lazily.
  - Components are compiled with Blaze.
- The Instrument Sans font is bundled locally.
- The receipt list, receipt details and follow-up modals are less cluttered.
- Deploy resets to `origin/main` and seeds after `migrate:fresh`.

### Fixed
- Receiving shows the selected receipt type and always shows the batch fields.

## 2026-11-25

### Added
- Stock Reconciliation page, with a PDF export and exception types per item.
- Partial deliveries and the donation option when receiving stock.
- Modals for receipt details and attachments, and for item details.
- Receiving shows who received each receipt and links each receipt to its batches.
- Inventory stock can be filtered by category.
- Issuance releases are confirmed in a modal. Adjustment rows expand to show full details.

## 2026-11-24

### Added
- Operational Dashboard.
- Suppliers page: create, edit, deactivate and delete.
- Email alerts when items fall to reorder level, critical or out of stock.
- Email theme that works across email clients, with a configurable logo.
- Date and date-time pickers. Receiving dates now include a time.
- Switch between the homepage and the dashboard from the profile menu.
- Claude Code onboarding guide with the agent team.

### Changed
- The app runs on Asia/Manila time.

## 2026-11-23

### Added
- Public request and tracking portal on the welcome page.
- Optional requester email, with status notifications.
- Storage locations CRUD.
- Searchable designation and item pickers on the request form.

### Removed
- Departments, sections and units, which are replaced by the administrative areas API.

### Fixed
- The administrative areas response is cached as a plain array and fetched from the full endpoint.
- Database naming issues.

## 2026-11-20

### Added
- Stock Monitoring, Transaction History, Reports and Expiration Monitoring pages.
- Reusable chart components.
- Factories and seeders for inventory.
- GitHub Actions deploy workflow.

### Fixed
- Duplicate foreign keys and over-long pivot table names.

## 2026-11-19

### Added
- Receiving item batches, with generated batch and lot numbers when left blank.
- Inventory stock view with filters and search.
- Adjustments.
- Requests, and issuances that pick batches FEFO/FIFO.

### Changed
- FIFO or FEFO is now decided by `requires_expiry`, and the allocation-method field is gone.
- Profile menu, theme toggle and breadcrumbs are in the secondary header.

## 2026-11-18

### Added
- Inventory categories and items: create and edit, with a multi-select pillbox for categories.
- Administrative areas from the external API, replacing the old organisation structure.
- Page templates, routes and sidebar navigation.

## 2026-11-17

### Added
- Migrations and models for inventory items, requests and approvals.
- Livewire Form objects for inventory models.
- Item management table and the Configurations section layout.

## 2026-11-16

### Added
- Initial project, with the Flux UI Emerald/Zinc theme and the first inventory migrations.
