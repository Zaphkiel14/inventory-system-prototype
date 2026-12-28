<!-- converted from User-Manual.docx -->


GBTRGHSC Inventory System
User Manual
Supplies, Requisitions and Property Management
Governor Benjamin T. Romualdez General Hospital and Schistosomiasis Center
Palo, Leyte
Version 1.0 · December 2026

Contents
About this manual	1
1. Introduction	2
1.1 What the system does	2
1.2 Who uses it	2
1.3 Key ideas	2
1.4 The supply cycle at a glance	3
2. Getting started	4
2.1 Signing in	4
2.2 Finding your way around	4
2.3 The Dashboard	5
2.4 The onboarding guide	5
2.5 Your settings	5
3. Requester guide: the Supply Requests page	7
3.1 Submitting a request	7
3.2 Tracking a request	8
3.3 What the request statuses mean	9
4. Inventory	10
4.1 Categories	10
4.2 Suppliers	10
4.3 Items	11
4.4 Receiving deliveries	13
4.5 Inventory Stock	15
4.6 Stock adjustments	15
5. Requisitions	18
5.1 Requests	18
5.2 Approvals	18
5.3 Issuances	20
5.4 Printing the RIS	22
6. Property Management	23
6.1 How property is classified	23
6.2 ICS and PAR lists	23
6.3 Completing and finalizing a draft	24
6.4 Correcting a finalized document	25
6.5 Changing a document's status	25
6.6 Encoding a document by hand	25
6.7 Deleting a draft	25
6.8 Printing property tags	25
7. Monitoring	27
7.1 Reports	27
7.2 Stock Monitoring	27
7.3 Expiration Monitoring	28
7.4 Transaction History	29
7.5 Stock Reconciliation	30
7.6 Audit Logs	31
8. Configurations	33
8.1 Storage Locations	33
8.2 Property Settings	33
8.3 Sticker Profiles	34
9. Users (administrators only)	36
9.1 Adding a user	36
9.2 Editing or deactivating a user	36
10. Notifications and automatic checks	37
Appendix A. Glossary	38
Appendix B. Status and type reference	39
Appendix C. Frequently asked questions	41


# About this manual
This manual explains how to use the GBTRGHSC Inventory System: what each module is for and how to carry out everyday tasks in it. It is written for the hospital's supply and property staff, and has a short chapter for the offices that request supplies.
Each module chapter follows the same pattern: what the page is for, where to find it, a screenshot, step-by-step tasks, and the rules to keep in mind.
### Conventions
- Bold text is a button, field, column or menu name exactly as it appears on screen, for example Receive Stock or RIS No.
- Inventory → Receiving means: open the Inventory group in the left sidebar, then click Receiving.
- Note, Tip and Important boxes highlight rules that are easy to miss. Important boxes describe actions that cannot be undone.
- Screenshots were taken with demonstration data. Names, numbers and amounts on your screen will differ.

# 1. Introduction
## 1.1 What the system does
The system keeps track of the hospital's supplies from the moment they are delivered to the moment they are handed to an office. It covers:
- Inventory: items, deliveries (receiving), stock on hand per batch, and corrections (adjustments).
- Requisitions: requests from offices, their approval, and the release (issuance) of stock, with the printed Requisition and Issue Slip (RIS).
- Property management: Inventory Custodian Slips (ICS), Property Acknowledgment Receipts (PAR) and property tag stickers for equipment and semi-expendable items.
- Monitoring: reports, stock health, expiry tracking, the transaction ledger, reconciliation and an audit trail.

## 1.2 Who uses it
| User | How they use the system |
| --- | --- |
| Requester (any office) | Uses the public Supply Requests page to submit a request and track it. No account is needed. |
| Staff | Signs in and can use every inventory, requisition, property and monitoring page. |
| Administrator | A staff member with the Admin setting turned on. In addition, can open the Users page to add, edit and deactivate accounts. |

## 1.3 Key ideas
### Items and batches
An item is a kind of thing you stock, such as "Paracetamol 500 mg" or "Laptop Computer 14". A batch is one delivered quantity of that item, with its own batch and lot numbers, storage location, unit cost and (for items that expire) expiration date. Stock is always counted per batch; an item's stock is the total of its batches.
### The stock ledger
Every time stock moves, the system writes one entry in the stock ledger: a Receipt when a delivery is recorded, an Issuance when stock is released, and an Adjustment for corrections. Each entry keeps the quantity, the balance after the movement, who recorded it and the document that caused it. Reports, Stock Monitoring, Reconciliation and Transaction History are all built from this ledger.
### FEFO and FIFO
When stock is released, the system chooses the batches for you:
- FEFO (first expiry, first out) for items marked Requires Expiry: the batch that expires soonest goes first.
- FIFO (first in, first out) for all other items: the oldest batch goes first.
- Expired batches are never issued.

### Usable, committed and free stock
- Usable stock is unexpired stock on hand.
- Committed stock has been approved for a request but not yet released.
- Free stock is usable minus committed: what can still be promised to new requests.

### Stock status
Each active item is given a status by comparing its usable stock with the item's Minimum Stock and Reorder Level:
| Status | Meaning |
| --- | --- |
| Healthy | Above reorder level |
| Reorder | At or below reorder level |
| Critical | At or below minimum stock |
| Out of stock | No usable stock |

### Only issuance moves stock
Approving a request does not take anything off the shelf. It only commits quantities. Stock leaves inventory when it is released on the Issuances page.
### Permanent records
Some records can never be edited or deleted, so that the history stays complete: stock adjustments, the audit log, tag print records, and finalized ICS and PAR documents (which can only be corrected with a reason). To fix a mistake, you record a new entry rather than changing an old one.
## 1.4 The supply cycle at a glance
- Receive a delivery. Each line becomes a batch in stock (Inventory → Receiving).
- An office requests items on the public Supply Requests page.
- Staff approve the request, deciding how much of each item to give, and record the RIS details (Requisitions → Approvals).
- Staff release the approved quantities. Stock is deducted batch by batch (Requisitions → Issuances).
- For equipment and semi-expendable property, the release creates ICS or PAR drafts, which staff complete and finalize (Property Management).
- Finalized documents queue property tags, which are printed on sticker sheets (Property Management → Property Tags).

# 2. Getting started
## 2.1 Signing in
Staff accounts are created by an administrator (see chapter 9). To sign in:
- Open the system's address in your browser and click Log in at the top right of the Supply Requests page.
- Enter your Email Address and Password.
- Tick Remember Me if you are on your own computer, then click Log in.


Figure 1. The sign-in page.
| Note: If you forget your password, click Forgot your password? on the sign-in page and follow the e-mailed link. An account that an administrator has made inactive cannot sign in. |
| --- |

## 2.2 Finding your way around
- The sidebar on the left groups the pages: Dashboard, Inventory, Requisitions, Property Management and Monitoring. Users (administrators only) and Configurations sit at the bottom.
- The breadcrumb at the top shows where you are. Click a part of it to go back up.
- The moon/sun icon switches between dark and light mode.
- Your name at the top right opens a menu with Settings and Log out.
- Most lists have a search box, filters and sortable column headings. Click a column heading to sort by it.

## 2.3 The Dashboard
The Dashboard is the first page after signing in. It shows what needs attention today.

Figure 2. The Dashboard.
- Shortcut buttons: New receipt, New adjustment, Review approvals and Issue stock.
- Summary tiles: pending approvals, requests ready to release, items out of stock or critical, and batches expiring within 30 days.
- Requisition queue: the oldest requests waiting for approval or release.
- Stock health: active items by status (Healthy, Reorder, Critical, Out of stock).
- Low stock and Expiring soon: the most urgent items and batches, with View all links.
- Stock movement and Recent activity: units received, issued and written down, and the latest ledger entries.

## 2.4 The onboarding guide
The first time you sign in, an onboarding checklist and guided tour walk you through every module using demonstration data. Nothing you do in the guide is saved. To take the tour again, open Settings → Profile and click Replay onboarding.
## 2.5 Your settings
Open your name at the top right, then Settings.
- Profile: change your Name and Email. Changing your e-mail needs your Current password. Turn on Email Me Stock Alerts to get an e-mail when an item drops to Reorder, Critical or Out of stock.
- Appearance: choose Light, Dark or System (follow your computer's setting).


Figure 3. Settings → Profile, with the stock alert switch and the Replay onboarding button.
# 3. Requester guide: the Supply Requests page
Offices request supplies on the public Supply Requests page, the system's home page. Requesters do not need an account. A short guided tour starts on the first visit and can be replayed with Take the tour.

Figure 4. The public Supply Requests page.
## 3.1 Submitting a request
- Click Submit a request.
- Enter Your Name and your Immediate Supervisor's Name.
- Optionally enter an Email. You will be e-mailed when the status of the request changes.
- Choose your Designation (your office or section). Start typing to search the list.
- Describe the Purpose, for example "Monthly office supplies for the records section".
- Under Items, select an Item and enter the Quantity. Click Add item for each additional item.
- Click Review request. Check everything on the summary; nothing is sent until you confirm.
- Click Confirm & submit (or Back to edit to make changes).
- Write down or copy the tracking number that appears. You need it to check on your request.


Figure 5. The request form.
| Note: The form shows how much of each item is currently available. You may request more than is on hand, but an approver decides how much is dispensed, so you may receive less than you asked for. |
| --- |

## 3.2 Tracking a request
- On the Supply Requests page, click Track a request.
- Enter your tracking number (for example TRK-7F3K9Q2M) and click Track.
- The page shows the request's status, the quantities requested, approved and released for each item, and any Approver remarks.


Figure 6. Tracking a request.
| Tip: If no request is found, check the tracking number for typing mistakes. After several failed attempts the page asks you to wait a short time before trying again. |
| --- |

## 3.3 What the request statuses mean
| Status | Meaning |
| --- | --- |
| Pending Approval | The request was received and is waiting for an approver. |
| Approved | Quantities were approved. The items are waiting to be released. |
| Partially Issued | Some of the approved items have been released; the rest will follow. |
| Issued | Everything approved has been released. |
| Rejected | The request was not approved. See the approver's remarks. |
| Cancelled | The request was cancelled before approval. |

# 4. Inventory
Set up categories, suppliers, storage locations (chapter 8) and items before you record the first delivery.
## 4.1 Categories
Categories, such as "Medicines" or "Office Supplies", group items so lists, filters and reports stay organised.
Where to find it: Inventory → Categories

Figure 7. The Categories page.
- Click Add Category.
- Enter a Name and, optionally, a Description.
- Leave Active ticked so the category can be assigned to items.
- Click Save Category.

| Tip: Deactivate a category you no longer use instead of deleting it, so older items keep their history. Only active categories can be assigned to items. |
| --- |

## 4.2 Suppliers
Suppliers are the companies that deliver or donate stock. Any supplier can do both; donations are marked on the delivery itself.
Where to find it: Inventory → Suppliers

Figure 8. The Suppliers page, with each supplier's delivery history.
- Click Add Supplier.
- Enter the Supplier Name (the only required field) and, if known, the Contact Person, Contact Number, Email, Address and Notes (payment terms, lead times, account numbers).
- Leave Active on and click Save.

| Important: A supplier that already has deliveries cannot be deleted, only deactivated. Inactive suppliers are hidden from Receiving and cannot be picked for a new delivery. |
| --- |

## 4.3 Items
An item is defined once, with its unit and stock thresholds. Stock is added later through Receiving.
Where to find it: Inventory → Items

Figure 9. The Items page.
- Click Add Item.
- Fill in the fields described below.
- Click Save Item. The item is added with no stock yet.


Figure 10. The Add Item form.
| Field | What to enter |
| --- | --- |
| Item Code | Your code for the item, for example MED-001. |
| Item Name | The name as it should appear on requests and reports. |
| Categories | One or more active categories. |
| Unit | The unit you count the item in: Pieces, Boxes, Bottles, Units and so on. |
| Minimum Stock | At or below this, the item becomes Critical. |
| Reorder Level | At or below this, the item becomes Reorder and staff with stock alerts get an e-mail. |
| Requires Expiry | Tick for items with an expiration date. They are issued FEFO, and every batch needs an expiration date. |
| Active | Inactive items are kept for history but are not available for use. |
| Is Property (Equipment / Semi-Expendable) | Turn on for equipment and semi-expendable items. Each unit issued gets a brand, model and serial number and goes on an ICS or PAR instead of being consumed. |
| Default Useful Life (Years) | For property items. Pre-filled on the item's ICS and PAR lines. |

Use the ⋯ menu on a row to View or Edit an item.
## 4.4 Receiving deliveries
Receiving is the only way new stock enters the system. Each line of a delivery becomes a batch.
Where to find it: Inventory → Receiving

Figure 11. The Receiving page. Filter by All receipts, Purchases or Donations.
### Recording a delivery
- Click Receive Stock.
- Choose the Receipt Type: Purchase or Donation.
- Choose the Delivery: Complete if everything ordered arrived, or Partial if more is still to come.
- Select the Supplier and enter the Reference Number (delivery receipt or invoice number) and, for purchases, the PO Number.
- Check the Received Date & Time and Delivery Date & Time.
- For each batch in the delivery, fill in a line: Item, Storage Location, Quantity and Unit Cost. Batch No. and Lot No. are generated automatically if left blank. Enter the Manufactured and Expiration dates; expiration is required for items that track expiry. Click Add line for more batches.
- Add any Remarks.
- Under Attachments, upload at least one file: the delivery receipt, invoice or deed of donation.
- Click Save Receipt.


Figure 12. The Receive Stock form.
### Partial deliveries
A Partial delivery stays open. When the rest arrives, open the delivery's ⋯ menu and choose Receive remaining. The form shows, per item, what was Ordered, Received So Far and what is Outstanding; enter what arrived now in Receiving Now (a line can receive 0).
If the remaining quantities will never arrive, choose Close delivery… from the ⋯ menu and confirm. The remaining quantities are no longer expected. Closing changes no stock.
| Receipt status | Meaning |
| --- | --- |
| Fully Delivered | Everything ordered has been received. |
| Partial Delivery | Some items are still expected. |
| Closed – Short | The delivery was closed before everything arrived. |

Choose View details from the ⋯ menu to see the batches, attachments and follow-up deliveries of a receipt.
## 4.5 Inventory Stock
Inventory Stock lists every received batch with its remaining quantity, so you can see what is on the shelves and where it came from.
Where to find it: Inventory → Inventory Stock

Figure 13. The Inventory Stock page: one card per batch.
- The bar on each card shows how much of the batch is left. Issuances and adjustments draw it down.
- Search by item, category, batch, lot, reference or PO number. Filter by Category or by expiry (for example, batches expiring within 30 days), and choose the sort order.
- Donated batches are labelled Donated.

## 4.6 Stock adjustments
Use an adjustment when stock changes outside a request: damage, loss, an expiry write-off, a recount or a return. Each adjustment changes one batch and writes a ledger entry.
Where to find it: Inventory → Adjustments

Figure 14. The Adjustments page.
- Click New Adjustment.
- Choose the Adjustment Type (see the table below).
- Search for and select the Batch. The form shows the Previous Qty, the Change and the New Qty.
- Enter the quantity. The field label depends on the type.
- Describe what happened in Reason, for example "carton crushed during unloading".
- Enter who Requested By and Approved By.
- Save the adjustment.


Figure 15. The New Stock Adjustment form.
| Adjustment type | Effect on the batch | Quantity you enter |
| --- | --- | --- |
| Damage | Decreases stock | Quantity to remove |
| Loss | Decreases stock | Quantity to remove |
| Expiry Write-off | Decreases stock | Quantity to remove |
| Count Correction | Sets stock to the counted amount | Actual counted quantity |
| Return | Increases stock | Quantity returned to stock |

| Important: Adjustments are permanent. They can never be edited or deleted. To fix a mistake, record a new adjustment that corrects it. |
| --- |

# 5. Requisitions
A request passes through three stages: Requests (received from offices), Approvals (decide quantities and record the RIS) and Issuances (release the stock).
## 5.1 Requests
Requests submitted on the public Supply Requests page arrive here with the status Pending Approval.
Where to find it: Requisitions → Requests

Figure 16. The Requests page.
- Search by request or tracking number, purpose, item, requester or designation, and filter by status.
- Click View to see a request's lines: requested, available, approved, released and outstanding quantities.
- Click the printer icon to print the request's Requisition and Issue Slip (RIS). See section 5.4.
- Cancel appears only on a pending request that you submitted yourself while signed in. Cancelling cannot be undone.

## 5.2 Approvals
Approvers decide how much of each item may be dispensed and record the RIS header. Approval commits quantities but moves no stock.
Where to find it: Requisitions → Approvals

Figure 17. The Approvals page.
### Approving a request
- Click Review on a pending request.
- For each item, compare Requested with On Hand Now, Committed and Free, then enter the quantity in Approve. You can approve all, part or none of a line. Fill maximum fills in the most that can be given.
- Fill in the Requisition and Issue Slip section: RIS No., Fund Cluster, Division and Office, and optionally the Responsibility Center Code (suggested from the office's last RIS when there is one).
- Check Approved By, Designation and Date Approved, and add optional Remarks.
- Click Approve.


Figure 18. Reviewing a request. Available* is the stock on hand when the request was submitted.
| Note: If the RIS No. does not match the usual numbering pattern (set in Property Settings), the form warns you and asks for an Override Reason. The reason is written to the audit log. |
| --- |

### Rejecting a request
Open the request with Review, enter the reason in Remarks (required when rejecting; the RIS fields can be left blank), click Reject and confirm. Rejecting cannot be undone.
## 5.3 Issuances
Issuance releases approved quantities and is the only step that takes stock off the shelves.
Where to find it: Requisitions → Issuances

Figure 19. The Issuances page, filtered to requests that are ready to release.
- Click Release on an approved request.
- For each item, enter the quantity in Release Now (up to the Outstanding quantity). Drawn From shows which batches the system will use: FEFO for items that expire, FIFO for the rest.
- Under Line details, add optional RIS Remarks. For property items, enter the Brand, Model and Serial no. of each unit being released.
- Fill in Received By (the person collecting the items) and their designation, and check Released By and its designation.
- Click Release Items, review the summary, then click Confirm Release.


Figure 20. Releasing a request. Each property unit shows its cost and class.
| Important: The release is all or nothing. If any line does not have enough usable stock, nothing is released, and you are told which line is short. Expired batches are never used. |
| --- |

- A request can be released over several partial issuances. Until everything is released its status is Partially Issued; then it becomes Issued.
- Serial numbers must be unique for each item (capital and small letters count as the same).
- When property items are released, the page offers Open drafts to go straight to the ICS and PAR drafts that were created (chapter 6).

## 5.4 Printing the RIS
The RIS (Appendix 63) can be printed from the Requests, Approvals and Issuances pages:
- Click the printer icon on a row to open that request's RIS as a PDF.
- To print several at once, tick the rows (or use Select page / Select all matching) and click the print button in the selection bar.

The RIS takes its header from the approval and its stock-available figures from the stock records; they are never typed in.
# 6. Property Management
Equipment and semi-expendable items (items marked Is Property) are tracked per unit. When they are released, the system drafts the custody documents for you: an Inventory Custodian Slip (ICS) or a Property Acknowledgment Receipt (PAR).
## 6.1 How property is classified
Each issued unit is classified by its unit cost, using the thresholds in Configurations → Property Settings:
| Class | Default rule | Document |
| --- | --- | --- |
| Semi-expendable (Low Value), SPLV | Unit cost at or below ₱5,000 | ICS |
| Semi-expendable (High Value), SPHV | Between the SPLV and PPE thresholds | ICS |
| PPE (property, plant and equipment) | Unit cost at or above ₱50,000 | PAR |
| Consumable | Items not marked as property | RIS only |

## 6.2 ICS and PAR lists
Where to find it: Property Management → Inventory Custodian Slips, or Property Management → Property Acknowledgment Receipts

Figure 21. The Property Acknowledgment Receipts page. The ICS page works the same way.
- Search by document number, property number, serial, item, accountable person, office, RIS number or fund cluster, and filter by status.
- Turn on Renewal Due Within 30 Days to see documents that are due for renewal.
- Click Open (or Edit on a draft) to open a document, and the printer icon to print it.
- To print several, tick them (or use Select page / Select all matching) and click Print selected (up to 50 documents or 200 lines per batch).

## 6.3 Completing and finalizing a draft
- Open the draft from the ICS or PAR list (or with Open drafts right after a release).
- Type the document number (PAR No. or ICS No.), Fund Cluster and Date, and the optional IAR No. Numbers stay blank until you type them; nothing is generated for you.
- Check Issued by (the person issuing the property) and Received by (the accountable person), with their Position/Office and dates.
- For each line, enter the Property Number, and check the Type / description, Brand, Model, Serial No., Useful life (years) and Date acquired.
- Click Save draft to keep working later, or Finalize when everything is complete.
- Read the confirmation and finalize. The document becomes the active custody record.


Figure 22. A PAR open in the document editor. Locked fields came from the issuance.
| Note: Lines that came from an issuance are marked From issuance. Their Quantity, Unit and Unit cost come from the issued unit and cannot be changed. |
| --- |

| Important: After finalizing, lines can no longer be added or removed, and the document cannot be deleted. Any later correction needs a reason and is written to the audit log. |
| --- |

## 6.4 Correcting a finalized document
Open the document, make the change, enter the Reason for this correction, and click Save correction. The old and new values are recorded in the audit log.
## 6.5 Changing a document's status
When property is returned, transferred, renewed or disposed of, open the finalized document, choose the New status under Change status, enter a Reason (at least 5 characters) and click Change status. Only an Active document can change status.
| Status | Meaning |
| --- | --- |
| Draft | Being prepared. Can be edited freely or deleted. |
| Active | Finalized; the current custody record. |
| Returned | The property was returned. |
| Transferred | The property was transferred to another person. |
| Renewed | The custody record was renewed (by default every 3 years). |
| Disposed | The property was disposed of. |

## 6.6 Encoding a document by hand
For property issued before the system was in use, click New ICS or New PAR and enter the lines yourself. Hand-encoded documents are labelled Hand-encoded in the list.
## 6.7 Deleting a draft
Open the draft and click Delete draft. Its issued units go back to waiting for a document. Finalized documents cannot be deleted.
## 6.8 Printing property tags
Finalizing a PAR, and an ICS when Property Settings say so, adds one Pending tag per line to the tag queue.
Where to find it: Property Management → Property Tags

Figure 23. The Property Tags page, with the queue on the left and the print panel on the right.
- Tick the tags to print. Use the search and filters (status, document type, fund cluster, office, document date) to find them.
- Under Sticker Sheet, choose the sheet layout loaded in the printer. An A4 2 × 5 sheet is always available; Manage opens Sticker Profiles.
- If the sheet is partly used, click the first unused sticker so printing starts there (Start at Slot).
- Click Preview & print. This opens a PDF; previewing changes nothing.
- Print the PDF, then answer Did these tags print correctly? Untick any tag that came out wrong and click Confirm printed. Ticked tags become Printed; unticked tags stay Pending so you can print them again.

- Reprinting a tag that was already printed needs a Reprint Reason. Every print is logged.
- Blank Stickers prints empty stickers (enter the number, then Print blank stickers).
- Calibration page prints a test page to check that tags line up with the stickers. Adjust the offsets in the sticker profile if they do not.

# 7. Monitoring
## 7.1 Reports
Stock value, movement, stock health and activity for a period you choose.
Where to find it: Monitoring → Reports

Figure 24. The Reports page.
- Choose the Period at the top (from the last 30 days to a custom range). Every figure covers that period.
- Summary tiles show stock value on hand, units received and issued (with the change from the previous period), net adjustments, and what needs reordering or expires soon.
- Charts show Stock movement, Stock health, Receiving by supplier, Stock value by location, Top issued items, Adjustments by type and Requisitions by status.
- Items needing reorder lists active items at or below their reorder level with the shortfall. It always reflects current stock, not the chosen period.

## 7.2 Stock Monitoring
Usable, committed and free stock per item against its thresholds, and how long the stock will last.
Where to find it: Monitoring → Stock Monitoring

Figure 25. The Stock Monitoring page.
- The tiles count items by status. Click a tile to filter the list.
- Usage / Day and Days of Cover show how long free stock lasts at recent daily usage. Red means a week or less, amber a month or less.
- Expand an item to see its Batches in issue order: the order issuance will draw from them.
- Filter by Needs attention or category, and sort by urgency, days of cover, lowest stock or name.
- Export saves the filtered item list as a PDF or Excel (.xlsx) file.

## 7.3 Expiration Monitoring
Track batches nearing expiry, see the value at risk, and write off expired stock.
Where to find it: Monitoring → Expiration Monitoring

Figure 26. The Expiration Monitoring page.
- The tiles show batches already expired and those expiring within 7, 30 and 90 days, with units and value. Click a tile to filter.
- Value at risk shows the value already expired and the value expiring in each of the next six months.
- Each batch shows the days left or how long ago it expired. Red is expired or due today; orange is within a week.
- Export saves the filtered batch list as a PDF or Excel (.xlsx) file.

### Writing off expired stock
- Click the Write off (trash) button on an expired batch, or tick several expired batches.
- Check the list of batches, units and value that will leave stock.
- The reason is filled in from your disposal policy. Add who requested and who approved the write-off.
- Click Write off.

| Important: Each batch is set to zero with a permanent Expiry Write-off adjustment. This cannot be undone. |
| --- |

## 7.4 Transaction History
The stock ledger: every receipt, issuance and adjustment with its balance and source document.
Where to find it: Monitoring → Transaction History

Figure 27. The Transaction History page.
- Search by item, batch, lot, delivery, PO, issuance or request number.
- Filter by Period, Type, Direction (Stock in / Stock out) and Recorded by. The totals show entries, units in, units out and the net change for your filters.
- Each entry links to its source document: the delivery, the issuance and request, or the adjustment.
- Export saves the filtered entries as a PDF or Excel (.xlsx) file.

## 7.5 Stock Reconciliation
Checks that opening stock + received − issued ± adjusted equals the stock actually on hand.
Where to find it: Monitoring → Stock Reconciliation

Figure 28. The Stock Reconciliation page.
- Expected is worked out from the ledger; Actual is what the batches really hold; Variance is the difference.
- Balanced means every unit is accounted for. Short or Overflow means something moved without a matching ledger entry.
- Ledger exceptions lists individual entries and batches whose numbers do not add up.
- Choose a period, category or location, or show only items with a problem. Export saves the result as a PDF or Excel (.xlsx) file.

| Tip: Fix a real discrepancy with a new adjustment, never by changing history. Expired stock is not an exception; it is tracked on Expiration Monitoring. |
| --- |

## 7.6 Audit Logs
Who changed ICS, PAR and RIS records, when and why, with the old and new values.
Where to find it: Monitoring → Audit Logs

Figure 29. The Audit Logs page.
- The Action shows whether a record was created, updated, finalized, had its status changed or was deleted, or whether a RIS or document number pattern was overridden.
- The Reason column shows the reason given for corrections, status changes and pattern overrides.
- Open the Changes count to see each changed field, with the old value struck through and the new value beside it.
- Search by user, document, property or RIS number, or filter by action, record type, date range or user.
- Export saves the filtered log as a PDF or Excel (.xlsx) file.

| Note: The audit log is permanent: entries can never be edited or deleted. |
| --- |

# 8. Configurations
Configurations is at the bottom of the sidebar. It has three pages, listed on the left of the Configurations screen.
## 8.1 Storage Locations
The rooms, shelves and bins where stock is kept. Receiving asks where each batch goes.

Figure 30. Configurations → Storage Locations.
- Click Add Storage Location.
- Enter a Name, for example "Shelf 1 - Ground Floor".
- Choose the Type: Shelf, Cabinet, Storage Rack or Storage Room.
- Save. The Batches column counts how many batches sit in each location.

## 8.2 Property Settings
Entity details, classification thresholds and numbering rules for the RIS, ICS and PAR forms.

Figure 31. Configurations → Property Settings.
| Setting | Purpose | Default |
| --- | --- | --- |
| Entity Name / Entity Address | Printed on the letterhead of every property form. | The hospital's name; Palo, Leyte |
| SPLV Threshold | Unit cost at or below this is SPLV. | ₱5,000.00 |
| PPE Threshold | Unit cost at or above this is PPE. | ₱50,000.00 |
| ICS Tagging | Which ICS lines get property tags: All ICS items, High-value (SPHV) only, or No ICS items. PAR lines always get tags. | All ICS items |
| Paper Size | Paper for the printed forms: A4, Letter or Legal. | A4 |
| Renewal Period (Years) | When an ICS or PAR becomes due for renewal. | 3 years |
| RIS / ICS / PAR Number patterns | The usual format of each number. A number that does not match needs an override reason, which is audited. | RIS: 8 digits; ICS: SPLV- or SPHV-YYYY-MM-NNN; PAR: YYYY-MM-NNN |

| Important: Changing the thresholds affects how newly issued units are classified. Agree on changes with your property officer first. |
| --- |

## 8.3 Sticker Profiles
The layouts of the sticker sheets that property tags are printed on. All measurements are in millimetres, and the preview updates as you type.

Figure 32. Configurations → Sticker Profiles.
- Click Add Sticker Profile.
- Enter a Name (for example "A4 · 2 × 5"), the page, the number of Columns and Rows, and the sticker sizes and margins.
- Use the Calibration Offsets to shift the print if a calibration page shows the tags are not lined up.
- Check that the preview says Fits, then save.

| Note: The default profile cannot be deleted, and neither can a profile that has been used for prints. |
| --- |

# 9. Users (administrators only)
Only administrators see the Users page. You are asked to confirm your password when you open it.
Where to find it: Users, at the bottom of the sidebar

Figure 33. The Users page.
## 9.1 Adding a user
- Click Add User.
- Enter the person's Name and Email, and a Password (twice).
- Turn on Admin only for people who should manage users.
- Leave Active on. Inactive users cannot sign in.
- Turn on Email stock alerts if the person should be e-mailed when an item drops to Reorder, Critical or Out of stock.
- Click Save User, then give the password to the person so they can sign in.

## 9.2 Editing or deactivating a user
Use the ⋯ menu on a row to edit a user. To keep their current password, leave New password blank. Deactivate someone who has left instead of deleting them, so their history stays intact. You cannot change your own role.
# 10. Notifications and automatic checks
| Notification | Who receives it | When |
| --- | --- | --- |
| Stock alert e-mail | Staff with stock alerts turned on | When an item gets worse: drops to Reorder, Critical or Out of stock. One action sends at most one e-mail, listing every item that got worse. Improvements send nothing. |
| Request received e-mail | The requester, if they gave an e-mail address | Right after the request is submitted, confirming its number. |
| Request status e-mail | The requester, if they gave an e-mail address | When the request's status changes. |

Every morning at 6:00 the system also checks for batches that expired overnight without any stock movement, and updates the stock statuses (sending alerts if needed).
| Note: For IT staff: e-mails are sent by a background queue and the 6:00 check is run by the scheduler. Both must be kept running on the server, or e-mails and daily checks will stop. |
| --- |

# Appendix A. Glossary
| Term | Meaning |
| --- | --- |
| Batch | One delivered quantity of an item, with its own batch and lot numbers, location, cost and expiry. |
| Committed | Stock approved for a request but not yet released. |
| FEFO | First expiry, first out. Used for items that require expiry. |
| FIFO | First in, first out. Used for all other items. |
| Free stock | Usable stock minus committed stock. |
| ICS | Inventory Custodian Slip: custody record for semi-expendable property (SPLV and SPHV). |
| Ledger | The list of every stock movement (receipts, issuances, adjustments). See Transaction History. |
| Lot No. | The manufacturer's or supplier's lot number for a batch. |
| PAR | Property Acknowledgment Receipt: custody record for PPE. |
| PPE | Property, plant and equipment: property with a unit cost at or above the PPE threshold. |
| RIS | Requisition and Issue Slip (Appendix 63): the request, its approval and its issuance on one form. |
| SPHV / SPLV | Semi-expendable property, high value / low value. |
| Usable stock | Unexpired stock on hand. |

# Appendix B. Status and type reference
### Requisition status
| Status | Meaning |
| --- | --- |
| Pending Approval | Waiting for a decision. |
| Approved | Quantities committed; waiting to be released. |
| Partially Issued | Some approved quantities released. |
| Issued | Everything approved has been released. |
| Rejected | Not approved. |
| Cancelled | Cancelled while pending. |

### Receipt status
| Status | Meaning |
| --- | --- |
| Fully Delivered | Everything ordered was received. |
| Partial Delivery | More is expected. |
| Closed – Short | Closed before everything arrived. |

### Ledger transaction types
| Type | Meaning |
| --- | --- |
| Receipt | Stock received from a delivery. |
| Issuance | Stock released to a requester. |
| Adjustment | A correction: damage, loss, expiry write-off, count correction or return. |

### Property tag status and print kinds
| Value | Meaning |
| --- | --- |
| Pending | Waiting to be printed (or printed wrongly and not confirmed). |
| Printed | Printed and confirmed. |
| First print / Reprint | Logged for each confirmed print. A reprint needs a reason. |
| Blank stickers / Calibration page | Logged when blank stickers or a calibration page are printed. |

### Audit log actions
| Action | Meaning |
| --- | --- |
| Created / Updated / Deleted | A record was added, changed or removed. |
| Finalized | An ICS or PAR was finalized. |
| Status changed | An ICS or PAR moved to Returned, Transferred, Renewed or Disposed. |
| RIS No. pattern override / Document No. pattern override | A number that does not match the usual pattern was accepted with a reason. |

# Appendix C. Frequently asked questions
### Why can't I release a request?
The release is all or nothing. If any line does not have enough usable (unexpired) stock, nothing is released. Check the item on Stock Monitoring, receive more stock, or release a smaller quantity now and the rest later.
### I approved a request but the stock did not go down.
That is expected. Approval only commits quantities. Stock is deducted at Issuance.
### I recorded a wrong adjustment. How do I delete it?
You cannot. Adjustments are permanent. Record a new adjustment that reverses the mistake, and explain it in the reason.
### A supplier is missing from the Receiving form.
The supplier is probably inactive. Reactivate it on Inventory → Suppliers.
### The expiration date is required but the item does not expire.
The item has Requires Expiry turned on. Edit the item and turn it off if it really has no expiry.
### The form says my RIS or document number does not match the pattern.
Check the number for typing mistakes. If it is correct, enter an override reason. The reason is recorded in the audit log.
### How do I change a finalized ICS or PAR?
Open it, make the change, enter the reason for the correction and save. Lines cannot be added or removed after finalizing.
### The tags printed out of line with the stickers.
Print a calibration page, then adjust the calibration offsets of the sticker profile (Configurations → Sticker Profiles).
### I am not getting stock alert e-mails.
Turn on Email Me Stock Alerts in Settings → Profile. Alerts are only sent when an item gets worse. If nobody receives e-mails, ask IT to check that the background queue is running.
### A requester lost their tracking number.
Find the request on Requisitions → Requests by name, purpose or designation. The tracking number is shown with the request.