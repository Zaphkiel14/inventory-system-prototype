<!-- converted from User-Manual.docx -->


HOARD: Hospital Operations Asset & Resource Database
User Manual
Supplies, Requisitions and Property Management
Governor Benjamin T. Romualdez General Hospital and Schistosomiasis Center
Palo, Leyte
Version 2.0 · December 2026

Contents
About this manual	1
1. Getting started	2
1.1 Overview	2
1.2 How to sign in or reset your password	3
1.3 How to find your way around	3
1.4 How to read the Dashboard	4
1.5 How to replay the walkthrough	5
1.6 How to change your profile, password and email alerts	5
2. Requesting supplies	8
2.1 How to submit a supply request	8
2.2 How to track a request	9
2.3 What the request statuses mean	9
3. Inventory	11
3.1 How to add a category	11
3.2 How to add a supplier	11
3.3 How to add an item	12
3.4 How to receive a delivery	15
3.5 How to finish or close a partial delivery	16
3.6 How to find a batch in stock	17
3.7 How to adjust stock	17
3.8 How to fix a wrong adjustment	18
4. Requisitions	20
4.1 How to find requests that need action	20
4.2 How to approve a request	20
4.3 How to reject a request	21
4.4 How to release items	21
4.5 How to close a remaining balance	22
4.6 How to cancel a request	23
4.7 How to print the RIS	23
5. Property management	25
5.1 How property is classified	25
5.2 How to complete and finalize an ICS or PAR	25
5.3 How to correct a finalized ICS or PAR	27
5.4 How to record a return, transfer, renewal or disposal	27
5.5 How to encode an ICS or PAR by hand	28
5.6 How to find who is accountable for a property	28
5.7 How to print property tags	29
5.8 How to handle registration requests from PMSS	29
6. Monitoring	31
6.1 How to read the reports	31
6.2 How to check stock levels	31
6.3 How to check what is about to expire	32
6.4 How to write off expired stock	33
6.5 How to trace a stock movement	33
6.6 How to check that stock adds up	34
6.7 How to see who changed a record	35
6.8 How to export to PDF or Excel	36
7. Configurations	38
7.1 How to add a storage location	38
7.2 How to change the property settings	38
7.3 How to set up a sticker sheet	39
8. Administration	41
8.1 How to add a user	41
8.2 How to edit or deactivate a user	41
8.3 How to show or hide Registration Requests	42
9. Reference	43
9.1 Key ideas: batches, FEFO and free stock	43
9.2 Emails and automatic checks	43
9.3 Glossary	44
9.4 Frequently asked questions	44


# About this manual
This manual explains how to use HOARD, the hospital's inventory system. The same guides are in the system itself: click the book icon at the top of any page to search them or to show only the guides for your job.
- Bold text is a button, field, column or menu name as it appears on screen.
- Inventory → Receiving means: open the Inventory group in the sidebar, then click Receiving.
- Important boxes describe rules that are easy to miss or actions that can't be undone.
- Screenshots show demonstration data. Names, numbers and amounts on your screen will differ.

# 1. Getting started
## 1.1 Overview
What HOARD does, how a supply moves from delivery to the office that asked for it, and how to use this manual.
HOARD (Hospital Operations Asset & Resource Database) keeps track of the hospital's supplies from the moment they are delivered to the moment they are handed to an office.
### What it covers
- Inventory: items, deliveries, stock on hand per batch, and corrections.
- Requisitions: requests from offices, their approval, and the release of stock, with the printed Requisition and Issue Slip (RIS).
- Property Management: Inventory Custodian Slips (ICS), Property Acknowledgment Receipts (PAR), the property register and property tags.
- Monitoring: reports, stock health, expiry, the stock ledger, reconciliation and the audit trail.

### The supply cycle
- Receive a delivery. Each line becomes a batch in stock.
- An office requests items on the public Supply Requests page.
- Staff approve the request and decide how much of each item to give.
- Staff release the approved quantities. This is the step that takes stock off the shelves.
- For equipment and semi-expendable property, the release drafts an ICS or PAR, which staff complete and finalize.
- Finalized documents queue property tags for printing.

### Who uses it
| User | How they use the system |
| --- | --- |
| Requester (any office) | Submits and tracks requests on the public Supply Requests page. No account is needed. |
| Staff | Signs in and uses the inventory, requisition, property and monitoring pages. |
| Administrator | Staff who can also manage user accounts and experimental features. |

### How to use this manual
- Pick a guide from the list. On a phone, tap All guides to open it.
- Type a word in Search the manual to find the guides that mention it.
- Choose your job under All jobs to list only the guides for that work.

| Note: The jobs in this manual's filter, such as Approver or Issuer, only help you find guides. They don't change what your account can do. |
| --- |

## 1.2 How to sign in or reset your password
Sign in to your staff account, or get a link to set a new password.
Staff accounts are created by an administrator, who gives you your first password.
### Sign in
- Open the system's address and click Log in at the top right of the Supply Requests page.
- Enter your Email Address and Password.
- Tick Remember Me only on your own computer, then click Log in.


Figure 1. The sign-in page.
### Reset a forgotten password
- On the sign-in page, click Forgot your password?
- Enter your email address and click Email password reset link.
- Open the link in the email, type a new password twice and click Reset password.

| Note: An account that an administrator has made inactive can't sign in. Ask an administrator to activate it. |
| --- |

## 1.3 How to find your way around
The sidebar, header, lists and ? hints that every page shares.
### The sidebar
The sidebar on the left groups the pages: Dashboard, Inventory, Requisitions, Property Management and Monitoring. Configurations is at the bottom, with Users above it for administrators. The number beside Requisitions is how many requests need action.
### The header
- The breadcrumb shows where you are. Click a part of it to go back or to switch to another page in the same group.
- The book icon opens this manual.
- The moon or sun icon switches between dark and light mode.
- Your name opens a menu with Homepage, Settings, Replay the walkthrough and Log out.

### Lists
- Type in the search box to narrow a list, or use the filters beside it.
- Click a column heading to sort by it, and click again to reverse the order. On a phone, use Sort by.
- Searches and filters stay in the page's address on most pages, so you can bookmark or share a filtered list.

### The ? hints
Point at, tap or Tab to the ? beside a field to read what it means. Press Esc to close it. A red asterisk (*) marks a required field.
## 1.4 How to read the Dashboard
See what needs attention today and jump straight to it.
The Dashboard is the first page after you sign in.

Figure 2. The Dashboard.
- Shortcut buttons: Receive Stock, New adjustment, Review approvals and Issue stock.
- Summary tiles: what is waiting for approval or release, items that are out or critical, and batches about to expire.
- Requisition queue: the requests that have waited longest.
- Stock health: how many active items are Healthy, Reorder, Critical or Out of stock.
- Low stock and Expiring soon: the most urgent items and batches.
- Stock movement and Recent activity: units received, issued and written down, and the latest ledger entries.

## 1.5 How to replay the walkthrough
Take the guided walkthrough of every module again, using demo data.
The first time you sign in, a walkthrough takes you through each module with demo data. Nothing you do in it is saved, so it is a safe place to learn.
- Click your name at the top right.
- Click Replay the walkthrough. The same button is in Settings → Profile.
- Follow the steps. You can jump to any module from its list, or leave at any time.

## 1.6 How to change your profile, password and email alerts
Update your name, email and password, and choose which emails you get.
Click your name at the top right, then Settings.
### Name, email and alerts
- Open Profile.
- Change your Name or Email. Changing your email needs your Current password.
- Turn on Email Me Stock Alerts to get an email when an item drops to Reorder, Critical or Out of stock, plus a weekly list of batches about to expire.
- Turn on New request alerts to get an email when an office submits a request.
- Click Save.


Figure 3. Settings → Profile, with the email alert switches.
### Password
Open Security, enter your current password, type the new one twice and click Save.

Figure 4. Settings → Security.
### Theme
Open Appearance and choose Light, Dark or System, which follows your computer.
# 2. Requesting supplies
## 2.1 How to submit a supply request
Ask for supplies on the public page. No account is needed.
Offices request supplies on the public Supply Requests page, the system's home page.
- Click Submit a request.
- Enter Your name and your Immediate supervisor's name.
- Enter an Email if you want updates. This is optional.
- Choose your Requesting area, which is your office or section. Type to search the list.
- Describe the Purpose, for example "Monthly office supplies for the records section".
- Pick an Item and enter the Quantity. Add more items if you need them.
- Click Review request and check everything. Nothing is sent until you confirm.
- Click Confirm & submit, or Back to edit to make changes.
- Copy the tracking number that appears. You need it to check on your request.


Figure 5. The Supply Requests page, with the request form.
| Important: Without an email, your tracking number is the only way to follow the request. Keep it somewhere safe. |
| --- |

| Note: You can ask for more than is on hand. The approver decides how much is given, so you may receive less than you asked for. |
| --- |

## 2.2 How to track a request
Check the status of a request with its tracking number.
- On the Supply Requests page, click Track a request.
- Enter your tracking number and search.
- The page shows the status, what happens next, the quantities requested, approved and released, and any Approver remarks.


Figure 6. Tracking a request.
| Tip: If nothing is found, check the number for typing mistakes. After several failed tries, the page asks you to wait before trying again. |
| --- |

If a requester has lost the number, staff can find the request on the Requisitions page by name, purpose or requesting area. The tracking number is at the top of the request window.
## 2.3 What the request statuses mean
What Pending Approval, Partially Issued and the other statuses tell you.
| Status | Meaning |
| --- | --- |
| Pending Approval | The request was received and is waiting for an approver. |
| Approved | Quantities were approved. The items are waiting to be released. |
| Partially Issued | Some approved items were released. The rest can still follow. |
| Issued | Everything approved was released, or the rest was closed. |
| Rejected | The request was not approved. The remarks say why. |
| Cancelled | The request was cancelled before approval. |

Closed with balance beside a status means that staff closed the part that would never be released. See closing a remaining balance (section 4.5).
# 3. Inventory
## 3.1 How to add a category
Group items so lists, filters and reports stay tidy.
Categories, such as "Medicines" or "Office Supplies", group your items.
- Go to Inventory → Categories and click Add category.
- Enter a Category Name and, if useful, a Description.
- Leave Active ticked so that items can use it.
- Click Save Category.


Figure 7. The Categories page.
To change one, open its ⋯ menu and choose Edit, or Deactivate when you no longer use it. Items keep a deactivated category, but it can't be given to new ones.
## 3.2 How to add a supplier
Record who delivers or donates stock.
Any supplier can both deliver and donate. A donation is marked on the delivery itself.
- Go to Inventory → Suppliers and click Add supplier.
- Enter the Supplier Name. This is the only required field.
- Add the contact details, address and notes if you have them.
- Leave Active on and click Save Supplier.


Figure 8. The Suppliers page, with each supplier's deliveries.
| Important: A supplier with deliveries can't be deleted, only deactivated. Inactive suppliers can't be picked when receiving stock. |
| --- |

## 3.3 How to add an item
Define an item once, with its exact full name, unit and stock levels.
An item is defined once. Its stock is added later, when you receive a delivery.
| Important: Enter the exact full name: brand, model or size, and what the product is. A vague name gets mixed up with similar items when people request, approve and release stock. |
| --- |

### Name the item clearly
| Enter this | Not this | Why |
| --- | --- | --- |
| Epson 005 Black Ink Bottle | Black ink, or Epson 005 | It gives the brand, the model and colour, and what the product is. |
| Paracetamol 500 mg Tablet | Paracetamol | The strength and form tell it apart from the syrup. |
| Bond Paper A4 80 gsm | Paper | The size and weight tell it apart from other paper. |

Copy the name from the product's label or the delivery receipt. If there is no brand, give the size, strength or type. Search the list first, so that the same product isn't added twice.

Figure 9. The ? beside Item Name explains what to enter.
### Add the item
- Go to Inventory → Items and click Add item.
- Fill in the fields below.
- Click Save Item. The item is added with no stock yet.


Figure 10. The add item window.
| Field | What to enter |
| --- | --- |
| Item Code | Your own code for the item, for example MED-001. No two items can share one. |
| Item Name | The exact full name, as described above. No two items can share one. |
| Categories | One or more active categories. |
| Unit | The unit you count in, such as Pieces, Boxes or Bottles. |
| Minimum Stock | At or below this, the item is Critical. |
| Reorder Level | At or below this, the item is Reorder. |
| Requires Expiry | Tick this for items with an expiration date. Every batch will then need one. |
| Active | Untick this when the item is no longer used. |
| Is Property (Equipment / Semi-Expendable) | Turn this on for equipment. Issued units go on an ICS or PAR. |
| Default Useful Life (Years) | For property. It is filled in on the item's ICS and PAR lines. |

| Note: For property, you still record the brand, model and serial number of each unit when you release it (section 4.4). The item name doesn't replace them. |
| --- |

### Edit an item
Open the ⋯ menu on its row. View shows its stock and links to its batches and history. Edit changes its details, including an unclear name.

Figure 11. The Items page.
## 3.4 How to receive a delivery
Record what arrived. Every line becomes a batch in stock.
Receiving is the only way new batches enter the system.
- Go to Inventory → Receiving and click Receive Stock.
- Choose the Receipt Type: Purchase or Donation.
- Choose the Delivery status: Complete if everything arrived, or Partial if more is still to come.
- Pick the Supplier and enter the Reference Number from the delivery receipt or invoice. Purchases also need a PO Number.
- Check the two dates. Delivery Date & Time is when the supplier delivered it. Received Date & Time is when it went into storage.
- For each batch, enter the Item, Storage Location, quantity and unit cost. Add the Expiration date for items that need one.
- Leave Batch No. and Lot No. blank to have them made for you. Click Add line for another batch.
- Under Attachments, add at least one file: the delivery receipt, invoice or deed of donation.
- Click Save Receipt, check the summary and confirm.


Figure 12. The Receive Stock window.
| Tip: If one item arrived with two expiration dates, use two lines. Each line is its own batch. |
| --- |

To see a past delivery, open its ⋯ menu and choose View details or View stock batches.

Figure 13. The Receiving page.
## 3.5 How to finish or close a partial delivery
Receive the rest of a delivery, or close it when the rest won't come.
A delivery saved as Partial stays open until the rest arrives.
### Receive the rest
- On Inventory → Receiving, open the delivery's ⋯ menu and choose Receive remaining.
- Enter what arrived now on each line. A line can receive 0.
- Add any new delivery receipt or invoice. The earlier files are reused.
- Save and confirm.

### Close it
- If the rest will never arrive, open the ⋯ menu and choose Close delivery…
- Give the reason and click Close Delivery.

Closing changes no stock. The missing quantities are just no longer expected.
| Receipt status | Meaning |
| --- | --- |
| Fully Delivered | Everything ordered has been received. |
| Partial Delivery | Some items are still expected. |
| Closed – Short | The delivery was closed before everything arrived. |

## 3.6 How to find a batch in stock
See what is on the shelves, where it is and where it came from.
Inventory → Inventory Stock lists every batch received, with what is left of it.

Figure 14. Inventory Stock, with one card per batch.
- Search by item, category, batch, lot, reference or PO number.
- Filter by category or expiry, for example Expires within 30 days, or pick a custom range.
- Switch between Cards and Table. The app remembers your choice.
- The bar shows how much of the batch is left. Donated batches are marked Donated.
- Click Adjust to correct that batch.

## 3.7 How to adjust stock
Record damage, loss, a recount, a return or an expiry write-off.
Use an adjustment when stock changes outside a request. Each one changes a single batch.
- Go to Inventory → Adjustments and click New Adjustment. You can also click Adjust on a batch in Inventory Stock.
- Choose the type. See the table below.
- Find and pick the Batch.
- Enter the quantity. The window shows the previous, change and new quantities.
- Describe what happened in Reason, for example "carton crushed during unloading".
- Check Requested By and enter Approved By.
- Click Record Adjustment, check the summary and confirm.


Figure 15. The New Stock Adjustment window.
| Type | What it does | What you enter |
| --- | --- | --- |
| Damage | Lowers the batch | Quantity to remove |
| Loss | Lowers the batch | Quantity to remove |
| Expiry Write-off | Lowers the batch | Quantity to remove |
| Count Correction | Sets the batch to what you counted | Actual counted quantity |
| Return | Raises the batch | Quantity returned to stock |

| Important: Adjustments are permanent. They can't be edited or deleted. |
| --- |

## 3.8 How to fix a wrong adjustment
Adjustments can't be edited or deleted. Record a new one to correct the mistake.
Adjustments are kept forever so that the history stays complete. To fix a mistake, record another adjustment on the same batch.
- Open the wrong adjustment on Inventory → Adjustments and note its batch and quantities.
- Count the batch if you can.
- Click New Adjustment and choose Count Correction.
- Pick the same batch and enter the quantity that is really there.
- In Reason, say what you are correcting, for example "corrects the damage entry of Dec 12, wrong batch".
- Click Record Adjustment and confirm.

Both entries stay in the ledger, and the stock is now right.

Figure 16. The Adjustments page.
# 4. Requisitions
## 4.1 How to find requests that need action
Every request is on one page. Use the status chips to see what is waiting.
Requisitions holds every request, whatever its stage.

Figure 17. The Requisitions page, showing what needs action.
- Needs action is selected first: requests to approve and requests to release.
- Click another chip, such as Partially Issued or All, to see other requests. Each chip shows its count.
- Search to find a request by its number, requester or purpose.
- The button on each row matches the stage: Review, Release or View. All three open the same request window.

The window also links to the request's issuances, its ICS or PAR, and its audit log entries.
## 4.2 How to approve a request
Decide how much of each item to give and record the RIS details.
Approving sets stock aside but doesn't move it. Stock leaves the shelves when the request is released.
- On Requisitions, click Review on a pending request.
- For each item, compare Requested with Free to approve and enter the quantity to approve. You can give all, part or none. Open Details to see the figures behind it.
- Click Fill maximum to enter the most that can be given on every line.
- Fill in the RIS No. and Fund Cluster. Division, Office and Responsibility Center Code are optional.
- Check Approved By, Designation and Date Approved.
- Click Approve, check the summary and click Approve request.


Figure 18. Reviewing a request.
| Note: If the RIS No. doesn't match the usual pattern, the window asks for an Override reason. The reason is written to the audit log. |
| --- |

## 4.3 How to reject a request
Turn down a request and tell the requester why.
- On Requisitions, click Review on the request.
- Enter the reason in Remarks. The requester sees it when tracking the request. Leave the RIS fields blank.
- Click Reject request and confirm.

| Important: Rejecting can't be undone. The office would have to submit a new request. |
| --- |

To give only some of the items, approve the request (section 4.2) and enter 0 on the lines you can't give.
## 4.4 How to release items
Hand over approved items. This is the step that takes stock off the shelves.
- On Requisitions, click Release on an approved request.
- Enter the quantity in Release Now for each item, up to its Outstanding quantity. Drawn From shows the batches that will be used.
- For property, enter the Brand, Model and Serial no. of each unit under Line details. You can also add RIS remarks there.
- Enter who collects the items in Received By, with their designation. Check your own designation under Released By Designation.
- Click Release items, check the batches in the summary and click Confirm release.


Figure 19. Releasing a request.
- Batches are picked for you: the soonest to expire first, or the oldest first for items that don't expire. Expired batches are never used.
- You can release part now and the rest later. The status is Partially Issued until everything is out.
- When property is released, Open drafts takes you to the ICS and PAR drafts made for it.

| Important: A release is all or nothing. If one line is short, nothing is released and the window says which line it is. Lower that line, or receive more stock first. |
| --- |

## 4.5 How to close a remaining balance
Free the stock set aside for a request when the rest will never be released.
Approved stock stays set aside until it is released. If the rest won't be given, close it so that others can have it.
- On Requisitions, open the approved or partly issued request.
- Click Close remaining balance.
- Enter the Reason. The requester sees it in the email and on the tracking page.
- Click Close balance.


Figure 20. Closing the balance of a request.
The request ends as Issued with a Closed with balance note. No stock is issued, and the quantities go back to free stock. This can't be undone.
## 4.6 How to cancel a request
Withdraw a pending request that you submitted while signed in.
You can cancel a request only while it is Pending Approval, and only if you submitted it yourself while signed in.
- On Requisitions, open the request.
- Click Cancel request at the bottom of the window and confirm.

Cancelling can't be undone. For a request sent by someone else, an approver can reject it (section 4.3) with a reason instead.
## 4.7 How to print the RIS
Print the Requisition and Issue Slip for one request or many.
### One request
Click the printer icon on its row in Requisitions. The RIS opens as a PDF.
### Several at once
- Tick the requests, or use Select page or Select all matching.
- Click Print RIS.

You can print up to 50 requisitions or 200 lines at a time. If the PDF doesn't open, your browser may have blocked it. Click Open it here.
The names, numbers and quantities come from the approval and the release, so correct them there and not on paper.
# 5. Property management
## 5.1 How property is classified
Unit cost decides whether an item goes on an ICS or a PAR.
Items marked Is Property are tracked per unit. When a unit is released, its cost decides its class and its document.
| Class | Usual unit cost | Document |
| --- | --- | --- |
| Semi-expendable (Low Value), SPLV | ₱5,000 or less | ICS |
| Semi-expendable (High Value), SPHV | Between the two limits | ICS |
| PPE (property, plant and equipment) | ₱50,000 or more | PAR |
| Consumable | Not marked as property | RIS only |

The limits are set in Configurations → Property Settings, so yours may differ.
## 5.2 How to complete and finalize an ICS or PAR
Fill in a draft made from a release, then lock it as the custody record.
Releasing property makes the drafts for you. ICS and PAR each have their own page under Property Management.

Figure 21. The Property Acknowledgment Receipts page. The ICS page works the same way.
- Click Edit on the draft, or Open drafts right after a release.
- Enter the document number, Fund Cluster and date. Numbers stay blank until you type them.
- Check who issued it and who received it, with their positions and dates.
- Under Location, choose the Office and add the room if it helps.
- On each line, enter the property number, the description and the date acquired. An ICS also needs the useful life.
- Click Save draft to finish later, or Finalize when everything is complete.
- Read the confirmation and finalize.


Figure 22. A PAR open in the editor.
| Important: After finalizing, lines can't be added or removed and the document can't be deleted. Corrections need a reason. |
| --- |

| Note: On lines marked From issuance, the quantity, unit and unit cost come from the released unit and can't be changed. |
| --- |

To drop a draft instead, open it and click Delete draft. Its units go back to waiting for a document.

Figure 23. The Inventory Custodian Slips page.
## 5.3 How to correct a finalized ICS or PAR
Change a finalized document and record why.
- Open the document from its ICS or PAR list, or from the Property Register.
- Make the change.
- Enter the Reason for this correction, at least 5 characters.
- Click Save correction.

The old and new values, your name and the reason go into the audit log (section 6.7). Lines can't be added or removed.
## 5.4 How to record a return, transfer, renewal or disposal
Update a finalized ICS or PAR when the property changes hands.
- Open the finalized document.
- Under Change status, choose the New status.
- Enter the Reason, at least 5 characters, and click Change status.

| Status | Meaning |
| --- | --- |
| Draft | Being prepared. It can still be edited freely or deleted. |
| Active | Finalized. This is the current custody record. |
| Returned | The property was returned. |
| Transferred | The property went to another person. |
| Renewed | The custody record was renewed. |
| Disposed | The property was disposed of. |

| Tip: Turn on Renewal Due Within 30 Days on the ICS or PAR page to see what needs renewing soon. |
| --- |

## 5.5 How to encode an ICS or PAR by hand
Add property that was issued before the system was in use.
- Go to Property Management → Inventory Custodian Slips or Property Acknowledgment Receipts.
- Click New PAR, New SPLV ICS (low value) or New SPHV ICS (high value).
- Fill in the document, then click Add line for each item. Use the exact full name of each one, as when adding an item (section 3.3).
- Click Save draft or Finalize.

Encoding by hand doesn't change any stock.
## 5.6 How to find who is accountable for a property
Search every item on a finalized ICS or PAR by person, place or number.
Property Management → Property Register lists every item on a finalized ICS or PAR.

Figure 24. The Property Register.
- Search by item, property number, serial, document number or person.
- Filter by document type, status, accountable person or location.
- Click a person's name to see everything they are accountable for.
- Click Open to see the document, or the printer icon to print it.

## 5.7 How to print property tags
Print the tags of finalized documents on sticker sheets.
Finalizing a PAR adds a tag for each line to the queue. An ICS does too, depending on Property Settings.

Figure 25. The Property Tags page.
- Go to Property Management → Property Tags and tick the tags to print.
- Choose the Sticker Sheet that is in the printer.
- If the sheet is partly used, click the first unused sticker so that printing starts there.
- Click Preview & print and print the PDF. Previewing changes nothing.
- Answer Did these tags print correctly? Untick the ones that came out wrong and click Confirm printed.

Tags you untick stay Pending, so you can print them again.
- Reprinting a tag needs a Reprint Reason, and every print is logged.
- Print blank stickers prints empty ones to fill in by hand.
- Calibration page checks that the tags line up with the stickers. If they don't, adjust the sticker profile (section 7.3).

## 5.8 How to handle registration requests from PMSS
Accept or reject equipment that the maintenance system found without a record here.
When the preventive maintenance system (PMSS) finds ICT equipment that has no record here, it sends a request. This page is an experimental feature.

Figure 26. The Registration Requests page.
- Go to Property Management → Registration Requests. Click Get new requests to check now.
- Click Accept if the equipment is real.
- Choose the document (ICS low value, ICS high value or PAR) and the inventory item, then check the location.
- Click Create draft. The draft opens so that you can complete and finalize it (section 5.2).

To turn one down, click Reject and give a reason. The reason is kept in the audit log.
# 6. Monitoring
## 6.1 How to read the reports
Stock value, movement, health and activity for the period you choose.
- Go to Monitoring → Reports.
- Choose the Period, from the last 30 days to a custom range.
- Read the tiles for totals and the charts for movement, suppliers, locations, top issued items, adjustments and requisitions.


Figure 27. The Reports page.
Items needing reorder lists the items at or below their reorder level and how many units they are short. It always shows current stock, whatever period you chose.
## 6.2 How to check stock levels
See which items are running low and how long the stock will last.
Go to Monitoring → Stock Monitoring. The most urgent items come first.

Figure 28. The Stock Monitoring page.
- Click a tile, such as Critical, to show only those items.
- Free is what you can still promise to new requests.
- Days of Cover is how long free stock lasts at recent usage. Red is a week or less, amber a month or less.
- Expand an item to see its batches in the order they will be released.

| Status | Meaning |
| --- | --- |
| Healthy | Above the reorder level |
| Reorder | At or below the reorder level |
| Critical | At or below the minimum stock |
| Out of stock | No usable stock |

## 6.3 How to check what is about to expire
Find batches near their expiry date while there is still time to use them.
Go to Monitoring → Expiration Monitoring. The soonest expiry comes first.

Figure 29. The Expiration Monitoring page.
- The tiles count batches that have expired and those that expire within 7, 30 and 90 days. Click one to filter the list.
- Value at risk shows the value expiring in each of the next six months.
- Red means expired or due today. Orange means within a week.

| Tip: Turn on stock alerts in your profile (section 1.6) to get this list by email every Monday. |
| --- |

## 6.4 How to write off expired stock
Take expired batches out of stock, one or many at a time.
Expired batches are never released, but they stay on record until you write them off.
- Go to Monitoring → Expiration Monitoring and click the Expired tile.
- Click the write-off button on a batch, or tick several and use the Write off button above the list.
- Check the batches, units and value that will leave stock.
- Check the Reason, then enter Requested By and Approved By.
- Click Write off.

| Important: Each batch is set to zero with a permanent adjustment. This can't be undone. |
| --- |

## 6.5 How to trace a stock movement
Search every receipt, issuance and adjustment, with its source.
Monitoring → Transaction History is the stock ledger. Every movement writes one entry.

Figure 30. The Transaction History page.
- Choose the period.
- Search for an item, batch or document, or filter by type, stock in or out, or the person who recorded it.
- Click the Reference to open the delivery, request or adjustment behind an entry.

The totals follow your filters. Balance After is the item's total on hand right after that entry.
## 6.6 How to check that stock adds up
Compare what the ledger says with what the batches hold.
Monitoring → Stock Reconciliation checks that opening + received − issued ± adjusted equals the stock on hand.

Figure 31. The Stock Reconciliation page.
- Expected comes from the ledger. Actual is what the batches hold. Variance is the difference.
- Balanced means every unit is accounted for. Short or Overflow means something moved without a matching entry.
- Ledger exceptions lists the entries and batches that don't add up.

| Tip: This compares the system with itself. To compare it with the shelves, count the stock and record a Count Correction (section 3.7) for any difference. |
| --- |

## 6.7 How to see who changed a record
Every change to ICS, PAR and RIS records, with the reason and the old values.
- Go to Monitoring → Audit Logs.
- Search by user, document, property or RIS number, or filter by action, record type, date or user.
- Open the count under Changes to see each field, with its old and new values.


Figure 32. The Audit Logs page.
Entries can never be edited or deleted.
## 6.8 How to export to PDF or Excel
Download a Monitoring page or the Property Register, with the filters you have set.
Every page under Monitoring, and the Property Register, can be exported.
- Set the period, filters and sorting you want. The file follows them.
- Click Export and choose PDF or Excel (.xlsx).
- On Reports, also pick the sections to include, then click Download.

The file covers every matching row, not just the page on screen.

Figure 33. The Export menu.
| Note: A PDF holds up to 1,000 rows (500 for Audit Logs) and an Excel file up to 10,000. Past that, the page asks you to narrow the dates or filters first. |
| --- |

# 7. Configurations
## 7.1 How to add a storage location
Set up the rooms, shelves and cabinets where stock is kept.
Receiving asks where each batch goes, so add your locations first.
- Go to Configurations → Storage Locations and click Add storage location.
- Enter a Name, for example "Shelf 1 - Ground Floor".
- Choose the Type and click Save Storage Location.


Figure 34. The Storage Locations page.
The Batches column counts the batches in each location.
## 7.2 How to change the property settings
The letterhead, cost limits, tagging and number patterns of the RIS, ICS and PAR.
- Go to Configurations → Property Settings.
- Change what you need. The table explains each setting.
- Click Save Settings.


Figure 35. The Property Settings page.
| Setting | What it does |
| --- | --- |
| Entity Name and Address | Printed at the top of every property form. |
| SPLV Threshold | A unit cost at or below this is low value. |
| PPE Threshold | A unit cost at or above this is PPE. |
| ICS Tagging | Which ICS items get a tag. PAR items always do. |
| Paper Size | The paper for RIS, ICS and PAR printouts. |
| Renewal Period (Years) | When an ICS or PAR is due for renewal. |
| QR code on property tags | Adds a QR code to each tag. |
| Control Number Patterns | The usual format of RIS, ICS and PAR numbers. Other numbers need an override reason. |

| Important: The cost limits decide how newly released property is classified. Agree on changes with your property officer first. |
| --- |

## 7.3 How to set up a sticker sheet
Match property tags to the sticker sheets you use.
- Go to Configurations → Sticker Profiles and click Add Sticker Profile.
- Enter a Name, the page size, the Columns and Rows, and the sticker sizes and margins in millimetres. The preview updates as you type.
- Check that the preview says Fits, then click Save Profile.


Figure 36. The Sticker Profiles page.
### If tags don't line up
- On Property Tags, print a Calibration page on a sticker sheet.
- Measure how far the outlines are from the sticker edges.
- Edit the profile and enter that under Calibration Offsets. Positive X moves right and positive Y moves down.

The default profile can't be deleted, and neither can one that has been used for prints.
# 8. Administration
## 8.1 How to add a user
Create a staff account and share its password.
Only administrators see the Users page. You are asked for your password when you open it.
- Click Users in the sidebar, then Add user.
- Enter the person's Name and Email, and a password twice.
- Turn on Admin only for people who should manage users.
- Leave Active on.
- Choose whether they get Email stock alerts and New request alerts.
- Click Save User, then give them the password yourself. No invitation is emailed.


Figure 37. The Users page.
| Tip: Ask new staff to change their password under Settings → Security after they first sign in. |
| --- |

## 8.2 How to edit or deactivate a user
Change someone's details or access, or stop them from signing in.
- Go to Users and open the ⋯ menu on the person's row.
- Choose Edit to change their details or password, Make admin or Remove admin, or Deactivate.

Deactivate people who have left. Their name stays on everything they recorded, but they can't sign in and get no alert emails.
| Note: You can't remove your own admin access or deactivate yourself. There must always be at least one active administrator. |
| --- |

## 8.3 How to show or hide Registration Requests
Choose whether all staff or only administrators see this experimental page.
- Go to Configurations → Property Settings.
- Under Experimental Features, turn Show Registration Requests to all staff on or off.
- Click Save Settings.

While it is off, only administrators see the page and its guide. PMSS can still send requests, and existing ones are kept.
# 9. Reference
## 9.1 Key ideas: batches, FEFO and free stock
The few ideas that explain how the system counts and releases stock.
### Items and batches
An item is a kind of thing you stock, such as "Paracetamol 500 mg Tablet". A batch is one delivered quantity of it, with its own lot number, location, cost and expiry. An item's stock is the total of its batches.
### Which batch goes out first
- FEFO (first expiry, first out): for items that expire, the batch that expires soonest goes first.
- FIFO (first in, first out): for everything else, the oldest batch goes first.
- Expired batches are never released.

### Usable, committed and free
- Usable is unexpired stock on hand.
- Committed is approved for a request but not yet released.
- Free is usable minus committed.

### What moves stock
Only receiving, releasing and adjusting move stock. Approving a request sets stock aside but doesn't move it. Each movement writes one entry in the ledger.
### Permanent records
Adjustments, the audit log and tag prints can never be edited or deleted. Finalized ICS and PAR documents can only be corrected with a reason.
## 9.2 Emails and automatic checks
Which emails the system sends, to whom and when.
| Email | Who gets it | When |
| --- | --- | --- |
| Stock alert | Staff with stock alerts on | When an item drops to Reorder, Critical or Out of stock. Several items changed at once come in one email. |
| Expiring stock | Staff with stock alerts on | Every Monday at 7:00 AM, with batches that expire within 30, 60 and 90 days. |
| New request | Staff with new request alerts on | When an office submits a request. |
| Request received | The requester, if they gave an email | Right after they submit. |
| Request update | The requester, if they gave an email | When the status changes. |

Every day at 6:00 AM the system also checks for batches that expired overnight and updates the stock statuses.
| Note: If nobody gets emails, ask IT to check that the queue worker and the scheduler are running on the server. |
| --- |

## 9.3 Glossary
What the terms and abbreviations mean.
| Term | Meaning |
| --- | --- |
| Batch | One delivered quantity of an item, with its own lot, location, cost and expiry. |
| Committed | Approved for a request but not yet released. |
| FEFO | First expiry, first out. Used for items that expire. |
| FIFO | First in, first out. Used for all other items. |
| Free stock | Usable stock minus committed stock. |
| HOARD | Hospital Operations Asset & Resource Database, this system. |
| ICS | Inventory Custodian Slip, for semi-expendable property. |
| Ledger | The list of every stock movement. See Transaction History. |
| Lot No. | The maker's or supplier's number for a batch. |
| PAR | Property Acknowledgment Receipt, for PPE. |
| PMSS | The preventive maintenance system, which connects to this one. |
| PPE | Property, plant and equipment, at or above the PPE cost limit. |
| Requesting area | The office or section that asked for the supplies. |
| RIS | Requisition and Issue Slip (Appendix 63). |
| SPHV and SPLV | Semi-expendable property, high value and low value. |
| Usable stock | Unexpired stock on hand. |

## 9.4 Frequently asked questions
Quick answers to common problems.
### Two items look the same. Which one do I pick?
One of the names is probably too vague. Check the item codes, then edit the unclear name so that it gives the brand, model or size, and what the product is, such as "Epson 005 Black Ink Bottle". See adding an item (section 3.3).
### I approved a request but the stock didn't go down.
That is expected. Approving only sets the stock aside. It goes down when the items are released (section 4.4).
### Why can't I release a request?
A release is all or nothing. If one line doesn't have enough usable stock, nothing goes out. Release less of that item now, or receive more first.
### How do I delete an adjustment?
You can't. Record another one that corrects it. See fixing a wrong adjustment (section 3.8).
### A supplier is missing when I receive stock.
It is probably inactive. Activate it on Inventory → Suppliers.
### It asks for an expiration date, but the item doesn't expire.
The item has Requires Expiry ticked. Edit the item and untick it if that is wrong.
### It says my RIS or document number doesn't match.
Check it for typing mistakes. If it is right, enter an Override reason. The reason goes into the audit log.
### The tags don't line up with the stickers.
Print a calibration page, then adjust the sticker profile (section 7.3).
### I'm not getting stock alert emails.
Turn on Email Me Stock Alerts in your profile (section 1.6). Alerts are sent only when an item gets worse.
### A requester lost their tracking number.
Find their request on Requisitions by name or purpose. The number is at the top of the request window.