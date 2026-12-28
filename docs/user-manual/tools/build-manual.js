// Builds ../User-Manual.docx from the content below and the screenshots in ../images.
// Usage (from this folder): node build-manual.js [outputPath]   (default: ../User-Manual.docx; close it in Word first)
// Then run word.ps1 so Word fills in the table of contents and page numbers.
const fs = require('fs');
const path = require('path');
const {
    Document, Packer, Paragraph, TextRun, ImageRun, HeadingLevel, AlignmentType, Table, TableRow, TableCell,
    WidthType, ShadingType, BorderStyle, LevelFormat, TableOfContents, Header, Footer, PageNumber, PageBreak,
    TabStopType,
} = require('docx');

const imgDir = path.resolve(__dirname, '../images');
const outFile = path.resolve(process.argv[2] || path.join(__dirname, '../User-Manual.docx'));

const FONT = 'Arial';
const CONTENT_W = 9026; // A4 width 11906 minus 2 × 1440 margins (DXA)
const GREEN = '047857';
const GREY = '5F6368';

// ---------- helpers ----------

/** Parses **bold** spans into runs. */
function runs(text, base = {}) {
    return text.split(/(\*\*[^*]+\*\*)/).filter(Boolean).map((part) =>
        part.startsWith('**') ? new TextRun({ ...base, text: part.slice(2, -2), bold: true }) : new TextRun({ ...base, text: part }));
}

const body = [];
let figureNo = 0;
let listInstance = 0;
const add = (...items) => body.push(...items);

const h1 = (t, pageBreak = true) => add(new Paragraph({ heading: HeadingLevel.HEADING_1, pageBreakBefore: pageBreak, children: [new TextRun(t)] }));
const h2 = (t) => add(new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(t)] }));
const h3 = (t) => add(new Paragraph({ heading: HeadingLevel.HEADING_3, children: [new TextRun(t)] }));
const p = (t) => add(new Paragraph({ children: runs(t), spacing: { after: 120 } }));
const where = (t) => add(new Paragraph({ children: [new TextRun({ text: 'Where to find it: ', bold: true, color: GREEN }), ...runs(t)], spacing: { after: 120 } }));

function bullets(items) {
    items.forEach((t) => add(new Paragraph({ numbering: { reference: 'bullets', level: 0 }, children: runs(t), spacing: { after: 60 } })));
    add(new Paragraph({ spacing: { after: 60 }, children: [] }));
}

function steps(items) {
    listInstance++;
    items.forEach((t) => add(new Paragraph({ numbering: { reference: 'steps', level: 0, instance: listInstance }, children: runs(t), spacing: { after: 60 } })));
    add(new Paragraph({ spacing: { after: 60 }, children: [] }));
}

const CALLOUTS = {
    note: { label: 'Note', fill: 'E8F1FB', border: '2F6FB5' },
    important: { label: 'Important', fill: 'FDF1E1', border: 'C77700' },
    tip: { label: 'Tip', fill: 'E6F4EE', border: GREEN },
};

function callout(kind, text) {
    const c = CALLOUTS[kind];
    const side = { style: BorderStyle.SINGLE, size: 4, color: c.fill };
    add(new Table({
        width: { size: CONTENT_W, type: WidthType.DXA },
        columnWidths: [CONTENT_W],
        rows: [new TableRow({ children: [new TableCell({
            width: { size: CONTENT_W, type: WidthType.DXA },
            shading: { type: ShadingType.CLEAR, fill: c.fill, color: 'auto' },
            borders: { top: side, bottom: side, right: side, left: { style: BorderStyle.SINGLE, size: 24, color: c.border } },
            margins: { top: 100, bottom: 100, left: 160, right: 160 },
            children: [new Paragraph({ children: [new TextRun({ text: c.label + ': ', bold: true, color: c.border }), ...runs(text)] })],
        })] })],
    }));
    add(new Paragraph({ spacing: { after: 80 }, children: [] }));
}

function table(headers, rows, widths) {
    const total = widths.reduce((a, b) => a + b, 0);
    const scaled = widths.map((w) => Math.floor((w / total) * CONTENT_W));
    scaled[scaled.length - 1] += CONTENT_W - scaled.reduce((a, b) => a + b, 0);
    const border = { style: BorderStyle.SINGLE, size: 4, color: 'C8CCD0' };
    const borders = { top: border, bottom: border, left: border, right: border };
    const cell = (text, i, head) => new TableCell({
        width: { size: scaled[i], type: WidthType.DXA },
        borders,
        shading: head ? { type: ShadingType.CLEAR, fill: 'E6F4EE', color: 'auto' } : undefined,
        margins: { top: 60, bottom: 60, left: 100, right: 100 },
        children: [new Paragraph({ children: runs(text, head ? { bold: true, size: 20 } : { size: 20 }) })],
    });
    add(new Table({
        width: { size: CONTENT_W, type: WidthType.DXA },
        columnWidths: scaled,
        rows: [
            new TableRow({ tableHeader: true, children: headers.map((h, i) => cell(h, i, true)) }),
            ...rows.map((r) => new TableRow({ children: r.map((c, i) => cell(c, i, false)) })),
        ],
    }));
    add(new Paragraph({ spacing: { after: 120 }, children: [] }));
}

function pngSize(file) {
    const b = fs.readFileSync(file);
    return { w: b.readUInt32BE(16), h: b.readUInt32BE(20) };
}

/** Embeds a screenshot at full content width (max height ~ 5.6 in) with a numbered caption. */
function figure(name, caption) {
    const file = path.join(imgDir, name + '.png');
    const { w, h } = pngSize(file);
    let width = 600; // px at 96 dpi ≈ 6.25 in
    let height = Math.round((h / w) * width);
    if (height > 540) { width = Math.round((540 / height) * width); height = 540; }
    figureNo++;
    add(new Paragraph({
        alignment: AlignmentType.CENTER, keepNext: true, spacing: { before: 120, after: 60 },
        children: [new ImageRun({ type: 'png', data: fs.readFileSync(file), transformation: { width, height },
            altText: { title: caption, description: caption, name } })],
    }));
    add(new Paragraph({
        alignment: AlignmentType.CENTER, spacing: { after: 200 },
        children: [new TextRun({ text: `Figure ${figureNo}. `, bold: true, size: 18, color: GREY }), new TextRun({ text: caption, italics: true, size: 18, color: GREY })],
    }));
    return figureNo;
}

// ---------- cover ----------

const cover = [
    new Paragraph({ spacing: { before: 2400 }, children: [] }),
    new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'GBTRGHSC Inventory System', size: 28, color: GREEN, bold: true })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 240, after: 240 }, children: [new TextRun({ text: 'User Manual', size: 64, bold: true })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Supplies, Requisitions and Property Management', size: 28, color: GREY })] }),
    new Paragraph({ spacing: { before: 2400 }, alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Governor Benjamin T. Romualdez General Hospital and Schistosomiasis Center', size: 22 })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Palo, Leyte', size: 22 })] }),
    new Paragraph({ spacing: { before: 600 }, alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Version 1.0 · December 2026', size: 20, color: GREY })] }),
    new Paragraph({ children: [new PageBreak()] }),
    new Paragraph({ spacing: { after: 200 }, children: [new TextRun({ text: 'Contents', bold: true, size: 36, color: GREEN })] }),
    new TableOfContents('Contents', { hyperlink: true, headingStyleRange: '1-2' }),
];

// ---------- content ----------

h1('About this manual');
p('This manual explains how to use the GBTRGHSC Inventory System: what each module is for and how to carry out everyday tasks in it. It is written for the hospital\'s supply and property staff, and has a short chapter for the offices that request supplies.');
p('Each module chapter follows the same pattern: what the page is for, where to find it, a screenshot, step-by-step tasks, and the rules to keep in mind.');
h3('Conventions');
bullets([
    '**Bold text** is a button, field, column or menu name exactly as it appears on screen, for example **Receive Stock** or **RIS No.**',
    '**Inventory → Receiving** means: open the **Inventory** group in the left sidebar, then click **Receiving**.',
    'Note, Tip and Important boxes highlight rules that are easy to miss. Important boxes describe actions that cannot be undone.',
    'Screenshots were taken with demonstration data. Names, numbers and amounts on your screen will differ.',
]);

// 1
h1('1. Introduction');
h2('1.1 What the system does');
p('The system keeps track of the hospital\'s supplies from the moment they are delivered to the moment they are handed to an office. It covers:');
bullets([
    '**Inventory**: items, deliveries (receiving), stock on hand per batch, and corrections (adjustments).',
    '**Requisitions**: requests from offices, their approval, and the release (issuance) of stock, with the printed Requisition and Issue Slip (RIS).',
    '**Property management**: Inventory Custodian Slips (ICS), Property Acknowledgment Receipts (PAR) and property tag stickers for equipment and semi-expendable items.',
    '**Monitoring**: reports, stock health, expiry tracking, the transaction ledger, reconciliation and an audit trail.',
]);
h2('1.2 Who uses it');
table(['User', 'How they use the system'], [
    ['Requester (any office)', 'Uses the public **Supply Requests** page to submit a request and track it. No account is needed.'],
    ['Staff', 'Signs in and can use every inventory, requisition, property and monitoring page.'],
    ['Administrator', 'A staff member with the **Admin** setting turned on. In addition, can open the **Users** page to add, edit and deactivate accounts.'],
], [2, 6]);
h2('1.3 Key ideas');
h3('Items and batches');
p('An **item** is a kind of thing you stock, such as "Paracetamol 500 mg" or "Laptop Computer 14\". A **batch** is one delivered quantity of that item, with its own batch and lot numbers, storage location, unit cost and (for items that expire) expiration date. Stock is always counted per batch; an item\'s stock is the total of its batches.');
h3('The stock ledger');
p('Every time stock moves, the system writes one entry in the stock ledger: a **Receipt** when a delivery is recorded, an **Issuance** when stock is released, and an **Adjustment** for corrections. Each entry keeps the quantity, the balance after the movement, who recorded it and the document that caused it. Reports, Stock Monitoring, Reconciliation and Transaction History are all built from this ledger.');
h3('FEFO and FIFO');
p('When stock is released, the system chooses the batches for you:');
bullets([
    '**FEFO (first expiry, first out)** for items marked **Requires Expiry**: the batch that expires soonest goes first.',
    '**FIFO (first in, first out)** for all other items: the oldest batch goes first.',
    'Expired batches are never issued.',
]);
h3('Usable, committed and free stock');
bullets([
    '**Usable** stock is unexpired stock on hand.',
    '**Committed** stock has been approved for a request but not yet released.',
    '**Free** stock is usable minus committed: what can still be promised to new requests.',
]);
h3('Stock status');
p('Each active item is given a status by comparing its usable stock with the item\'s **Minimum Stock** and **Reorder Level**:');
table(['Status', 'Meaning'], [
    ['Healthy', 'Above reorder level'],
    ['Reorder', 'At or below reorder level'],
    ['Critical', 'At or below minimum stock'],
    ['Out of stock', 'No usable stock'],
], [2, 6]);
h3('Only issuance moves stock');
p('Approving a request does not take anything off the shelf. It only commits quantities. Stock leaves inventory when it is released on the **Issuances** page.');
h3('Permanent records');
p('Some records can never be edited or deleted, so that the history stays complete: stock adjustments, the audit log, tag print records, and finalized ICS and PAR documents (which can only be corrected with a reason). To fix a mistake, you record a new entry rather than changing an old one.');
h2('1.4 The supply cycle at a glance');
steps([
    '**Receive** a delivery. Each line becomes a batch in stock (Inventory → Receiving).',
    'An office **requests** items on the public Supply Requests page.',
    'Staff **approve** the request, deciding how much of each item to give, and record the RIS details (Requisitions → Approvals).',
    'Staff **release** the approved quantities. Stock is deducted batch by batch (Requisitions → Issuances).',
    'For equipment and semi-expendable property, the release creates **ICS or PAR drafts**, which staff complete and finalize (Property Management).',
    'Finalized documents queue **property tags**, which are printed on sticker sheets (Property Management → Property Tags).',
]);

// 2
h1('2. Getting started');
h2('2.1 Signing in');
p('Staff accounts are created by an administrator (see chapter 9). To sign in:');
steps([
    'Open the system\'s address in your browser and click **Log in** at the top right of the Supply Requests page.',
    'Enter your **Email Address** and **Password**.',
    'Tick **Remember Me** if you are on your own computer, then click **Log in**.',
]);
figure('01-login', 'The sign-in page.');
callout('note', 'If you forget your password, click **Forgot your password?** on the sign-in page and follow the e-mailed link. An account that an administrator has made inactive cannot sign in.');
h2('2.2 Finding your way around');
bullets([
    'The **sidebar** on the left groups the pages: **Dashboard**, **Inventory**, **Requisitions**, **Property Management** and **Monitoring**. **Users** (administrators only) and **Configurations** sit at the bottom.',
    'The **breadcrumb** at the top shows where you are. Click a part of it to go back up.',
    'The **moon/sun** icon switches between dark and light mode.',
    'Your **name** at the top right opens a menu with **Settings** and **Log out**.',
    'Most lists have a **search** box, filters and sortable column headings. Click a column heading to sort by it.',
]);
h2('2.3 The Dashboard');
p('The Dashboard is the first page after signing in. It shows what needs attention today.');
figure('05-dashboard', 'The Dashboard.');
bullets([
    '**Shortcut buttons**: **New receipt**, **New adjustment**, **Review approvals** and **Issue stock**.',
    '**Summary tiles**: pending approvals, requests ready to release, items out of stock or critical, and batches expiring within 30 days.',
    '**Requisition queue**: the oldest requests waiting for approval or release.',
    '**Stock health**: active items by status (Healthy, Reorder, Critical, Out of stock).',
    '**Low stock** and **Expiring soon**: the most urgent items and batches, with **View all** links.',
    '**Stock movement** and **Recent activity**: units received, issued and written down, and the latest ledger entries.',
]);
h2('2.4 The onboarding guide');
p('The first time you sign in, a getting started checklist and a walkthrough take you through every module using demonstration data. **Nothing you do in the walkthrough is saved.** To see it again, open your user menu or **Settings → Profile** and click **Replay the walkthrough**.');
h2('2.5 Your settings');
p('Open your name at the top right, then **Settings**.');
bullets([
    '**Profile**: change your **Name** and **Email**. Changing your e-mail needs your **Current password**. Turn on **Email Me Stock Alerts** to get an e-mail when an item drops to Reorder, Critical or Out of stock.',
    '**Appearance**: choose **Light**, **Dark** or **System** (follow your computer\'s setting).',
]);
figure('34-profile', 'Settings → Profile, with the stock alert switch and the Replay the walkthrough button.');

// 3
h1('3. Requester guide: the Supply Requests page');
p('Offices request supplies on the public **Supply Requests** page, the system\'s home page. Requesters do not need an account. A short walkthrough starts on the first visit and can be replayed with **Show me how**.');
figure('02-portal', 'The public Supply Requests page.');
h2('3.1 Submitting a request');
steps([
    'Click **Submit a request**.',
    'Enter **Your Name** and your **Immediate Supervisor\'s Name**.',
    'Optionally enter an **Email**. You will be e-mailed when the status of the request changes.',
    'Choose your **Designation** (your office or section). Start typing to search the list.',
    'Describe the **Purpose**, for example "Monthly office supplies for the records section".',
    'Under **Items**, select an **Item** and enter the **Quantity**. Click **Add item** for each additional item.',
    'Click **Review request**. Check everything on the summary; nothing is sent until you confirm.',
    'Click **Confirm & submit** (or **Back to edit** to make changes).',
    'Write down or copy the **tracking number** that appears. You need it to check on your request.',
]);
figure('03-portal-request', 'The request form.');
callout('note', 'The form shows how much of each item is currently available. You may request more than is on hand, but an approver decides how much is dispensed, so you may receive less than you asked for.');
h2('3.2 Tracking a request');
steps([
    'On the Supply Requests page, click **Track a request**.',
    'Enter your tracking number (for example **TRK-7F3K9Q2M**) and click **Track**.',
    'The page shows the request\'s status, the quantities requested, approved and released for each item, and any **Approver remarks**.',
]);
figure('04-portal-track', 'Tracking a request.');
callout('tip', 'If no request is found, check the tracking number for typing mistakes. After several failed attempts the page asks you to wait a short time before trying again.');
h2('3.3 What the request statuses mean');
table(['Status', 'Meaning'], [
    ['Pending Approval', 'The request was received and is waiting for an approver.'],
    ['Approved', 'Quantities were approved. The items are waiting to be released.'],
    ['Partially Issued', 'Some of the approved items have been released; the rest will follow.'],
    ['Issued', 'Everything approved has been released.'],
    ['Rejected', 'The request was not approved. See the approver\'s remarks.'],
    ['Cancelled', 'The request was cancelled before approval.'],
], [2, 6]);

// 4
h1('4. Inventory');
p('Set up categories, suppliers, storage locations (chapter 8) and items before you record the first delivery.');

h2('4.1 Categories');
p('Categories, such as "Medicines" or "Office Supplies", group items so lists, filters and reports stay organised.');
where('Inventory → Categories');
figure('06-categories', 'The Categories page.');
steps([
    'Click **Add Category**.',
    'Enter a **Name** and, optionally, a **Description**.',
    'Leave **Active** ticked so the category can be assigned to items.',
    'Click **Save Category**.',
]);
callout('tip', 'Deactivate a category you no longer use instead of deleting it, so older items keep their history. Only active categories can be assigned to items.');

h2('4.2 Suppliers');
p('Suppliers are the companies that deliver or donate stock. Any supplier can do both; donations are marked on the delivery itself.');
where('Inventory → Suppliers');
figure('07-suppliers', 'The Suppliers page, with each supplier\'s delivery history.');
steps([
    'Click **Add Supplier**.',
    'Enter the **Supplier Name** (the only required field) and, if known, the **Contact Person**, **Contact Number**, **Email**, **Address** and **Notes** (payment terms, lead times, account numbers).',
    'Leave **Active** on and click **Save**.',
]);
callout('important', 'A supplier that already has deliveries cannot be deleted, only deactivated. Inactive suppliers are hidden from Receiving and cannot be picked for a new delivery.');

h2('4.3 Items');
p('An item is defined once, with its unit and stock thresholds. Stock is added later through Receiving.');
where('Inventory → Items');
figure('08-items', 'The Items page.');
steps([
    'Click **Add Item**.',
    'Fill in the fields described below.',
    'Click **Save Item**. The item is added with no stock yet.',
]);
figure('09-item-create', 'The Add Item form.');
table(['Field', 'What to enter'], [
    ['Item Code', 'Your code for the item, for example MED-001.'],
    ['Item Name', 'The name as it should appear on requests and reports.'],
    ['Categories', 'One or more active categories.'],
    ['Unit', 'The unit you count the item in: Pieces, Boxes, Bottles, Units and so on.'],
    ['Minimum Stock', 'At or below this, the item becomes **Critical**.'],
    ['Reorder Level', 'At or below this, the item becomes **Reorder** and staff with stock alerts get an e-mail.'],
    ['Requires Expiry', 'Tick for items with an expiration date. They are issued FEFO, and every batch needs an expiration date.'],
    ['Active', 'Inactive items are kept for history but are not available for use.'],
    ['Is Property (Equipment / Semi-Expendable)', 'Turn on for equipment and semi-expendable items. Each unit issued gets a brand, model and serial number and goes on an ICS or PAR instead of being consumed.'],
    ['Default Useful Life (Years)', 'For property items. Pre-filled on the item\'s ICS and PAR lines.'],
], [3, 6]);
p('Use the **⋯** menu on a row to **View** or **Edit** an item.');

h2('4.4 Receiving deliveries');
p('Receiving is the only way new stock enters the system. Each line of a delivery becomes a batch.');
where('Inventory → Receiving');
figure('10-receiving', 'The Receiving page. Filter by All receipts, Purchases or Donations.');
h3('Recording a delivery');
steps([
    'Click **Receive Stock**.',
    'Choose the **Receipt Type**: **Purchase** or **Donation**.',
    'Choose the **Delivery**: **Complete** if everything ordered arrived, or **Partial** if more is still to come.',
    'Select the **Supplier** and enter the **Reference Number** (delivery receipt or invoice number) and, for purchases, the **PO Number**.',
    'Check the **Received Date & Time** and **Delivery Date & Time**.',
    'For each batch in the delivery, fill in a line: **Item**, **Storage Location**, **Quantity** and **Unit Cost**. **Batch No.** and **Lot No.** are generated automatically if left blank. Enter the **Manufactured** and **Expiration** dates; expiration is required for items that track expiry. Click **Add line** for more batches.',
    'Add any **Remarks**.',
    'Under **Attachments**, upload at least one file: the delivery receipt, invoice or deed of donation.',
    'Click **Save Receipt**.',
]);
figure('11-receiving-create', 'The Receive Stock form.');
h3('Partial deliveries');
p('A **Partial** delivery stays open. When the rest arrives, open the delivery\'s **⋯** menu and choose **Receive remaining**. The form shows, per item, what was **Ordered**, **Received So Far** and what is **Outstanding**; enter what arrived now in **Receiving Now** (a line can receive 0).');
p('If the remaining quantities will never arrive, choose **Close delivery…** from the **⋯** menu and confirm. The remaining quantities are no longer expected. Closing changes no stock.');
table(['Receipt status', 'Meaning'], [
    ['Fully Delivered', 'Everything ordered has been received.'],
    ['Partial Delivery', 'Some items are still expected.'],
    ['Closed – Short', 'The delivery was closed before everything arrived.'],
], [2, 6]);
p('Choose **View details** from the **⋯** menu to see the batches, attachments and follow-up deliveries of a receipt.');

h2('4.5 Inventory Stock');
p('Inventory Stock lists every received batch with its remaining quantity, so you can see what is on the shelves and where it came from.');
where('Inventory → Inventory Stock');
figure('12-stocks', 'The Inventory Stock page: one card per batch.');
bullets([
    'The bar on each card shows how much of the batch is left. Issuances and adjustments draw it down.',
    'Search by item, category, batch, lot, reference or PO number. Filter by **Category** or by expiry (for example, batches expiring within 30 days), and choose the sort order.',
    'Donated batches are labelled **Donated**.',
]);

h2('4.6 Stock adjustments');
p('Use an adjustment when stock changes outside a request: damage, loss, an expiry write-off, a recount or a return. Each adjustment changes one batch and writes a ledger entry.');
where('Inventory → Adjustments');
figure('13-adjustments', 'The Adjustments page.');
steps([
    'Click **New Adjustment**.',
    'Choose the **Adjustment Type** (see the table below).',
    'Search for and select the **Batch**. The form shows the **Previous Qty**, the **Change** and the **New Qty**.',
    'Enter the quantity. The field label depends on the type.',
    'Describe what happened in **Reason**, for example "carton crushed during unloading".',
    'Enter who **Requested By** and **Approved By**.',
    'Save the adjustment.',
]);
figure('14-adjustment-create', 'The New Stock Adjustment form.');
table(['Adjustment type', 'Effect on the batch', 'Quantity you enter'], [
    ['Damage', 'Decreases stock', 'Quantity to remove'],
    ['Loss', 'Decreases stock', 'Quantity to remove'],
    ['Expiry Write-off', 'Decreases stock', 'Quantity to remove'],
    ['Count Correction', 'Sets stock to the counted amount', 'Actual counted quantity'],
    ['Return', 'Increases stock', 'Quantity returned to stock'],
], [2, 3, 3]);
callout('important', 'Adjustments are permanent. They can never be edited or deleted. To fix a mistake, record a new adjustment that corrects it.');

// 5
h1('5. Requisitions');
p('A request passes through three stages: **Requests** (received from offices), **Approvals** (decide quantities and record the RIS) and **Issuances** (release the stock).');

h2('5.1 Requests');
p('Requests submitted on the public Supply Requests page arrive here with the status **Pending Approval**.');
where('Requisitions → Requests');
figure('15-requests', 'The Requests page.');
bullets([
    'Search by request or tracking number, purpose, item, requester or designation, and filter by status.',
    'Click **View** to see a request\'s lines: requested, available, approved, released and outstanding quantities.',
    'Click the **printer** icon to print the request\'s Requisition and Issue Slip (RIS). See section 5.4.',
    '**Cancel** appears only on a pending request that you submitted yourself while signed in. Cancelling cannot be undone.',
]);

h2('5.2 Approvals');
p('Approvers decide how much of each item may be dispensed and record the RIS header. **Approval commits quantities but moves no stock.**');
where('Requisitions → Approvals');
figure('16-approvals', 'The Approvals page.');
h3('Approving a request');
steps([
    'Click **Review** on a pending request.',
    'For each item, compare **Requested** with **On Hand Now**, **Committed** and **Free**, then enter the quantity in **Approve**. You can approve all, part or none of a line. **Fill maximum** fills in the most that can be given.',
    'Fill in the **Requisition and Issue Slip** section: **RIS No.**, **Fund Cluster**, **Division** and **Office**, and optionally the **Responsibility Center Code** (suggested from the office\'s last RIS when there is one).',
    'Check **Approved By**, **Designation** and **Date Approved**, and add optional **Remarks**.',
    'Click **Approve**.',
]);
figure('17-approval-review', 'Reviewing a request. Point at a ? to see what a column means.');
callout('note', 'If the RIS No. does not match the usual numbering pattern (set in Property Settings), the form warns you and asks for an **Override Reason**. The reason is written to the audit log.');
h3('Rejecting a request');
p('Open the request with **Review**, enter the reason in **Remarks** (required when rejecting; the RIS fields can be left blank), click **Reject** and confirm. Rejecting cannot be undone.');

h2('5.3 Issuances');
p('Issuance releases approved quantities and is the only step that takes stock off the shelves.');
where('Requisitions → Issuances');
figure('18-issuances', 'The Issuances page, filtered to requests that are ready to release.');
steps([
    'Click **Release** on an approved request.',
    'For each item, enter the quantity in **Release Now** (up to the **Outstanding** quantity). **Drawn From** shows which batches the system will use: FEFO for items that expire, FIFO for the rest.',
    'Under **Line details**, add optional **RIS Remarks**. For property items, enter the **Brand**, **Model** and **Serial no.** of each unit being released.',
    'Fill in **Received By** (the person collecting the items) and their designation, and check **Released By** and its designation.',
    'Click **Release Items**, review the summary, then click **Confirm Release**.',
]);
figure('19-issuance-release', 'Releasing a request. Each property unit shows its cost and class.');
callout('important', 'The release is all or nothing. If any line does not have enough usable stock, nothing is released, and you are told which line is short. Expired batches are never used.');
bullets([
    'A request can be released over several partial issuances. Until everything is released its status is **Partially Issued**; then it becomes **Issued**.',
    'Serial numbers must be unique for each item (capital and small letters count as the same).',
    'When property items are released, the page offers **Open drafts** to go straight to the ICS and PAR drafts that were created (chapter 6).',
]);

h2('5.4 Printing the RIS');
p('The RIS (Appendix 63) can be printed from the Requests, Approvals and Issuances pages:');
bullets([
    'Click the **printer** icon on a row to open that request\'s RIS as a PDF.',
    'To print several at once, tick the rows (or use **Select page** / **Select all matching**) and click the print button in the selection bar.',
]);
p('The RIS takes its header from the approval and its stock-available figures from the stock records; they are never typed in.');

// 6
h1('6. Property Management');
p('Equipment and semi-expendable items (items marked **Is Property**) are tracked per unit. When they are released, the system drafts the custody documents for you: an Inventory Custodian Slip (ICS) or a Property Acknowledgment Receipt (PAR).');
h2('6.1 How property is classified');
p('Each issued unit is classified by its unit cost, using the thresholds in Configurations → Property Settings:');
table(['Class', 'Default rule', 'Document'], [
    ['Semi-expendable (Low Value), SPLV', 'Unit cost at or below ₱5,000', 'ICS'],
    ['Semi-expendable (High Value), SPHV', 'Between the SPLV and PPE thresholds', 'ICS'],
    ['PPE (property, plant and equipment)', 'Unit cost at or above ₱50,000', 'PAR'],
    ['Consumable', 'Items not marked as property', 'RIS only'],
], [3, 3, 1.5]);
h2('6.2 ICS and PAR lists');
where('Property Management → Inventory Custodian Slips, or Property Management → Property Acknowledgment Receipts');
figure('21-par', 'The Property Acknowledgment Receipts page. The ICS page works the same way.');
bullets([
    'Search by document number, property number, serial, item, accountable person, office, RIS number or fund cluster, and filter by status.',
    'Turn on **Renewal Due Within 30 Days** to see documents that are due for renewal.',
    'Click **Open** (or **Edit** on a draft) to open a document, and the **printer** icon to print it.',
    'To print several, tick them (or use **Select page** / **Select all matching**) and click **Print selected** (up to 50 documents or 200 lines per batch).',
]);
h2('6.3 Completing and finalizing a draft');
steps([
    'Open the draft from the ICS or PAR list (or with **Open drafts** right after a release).',
    'Type the document number (**PAR No.** or ICS No.), **Fund Cluster** and **Date**, and the optional **IAR No.** Numbers stay blank until you type them; nothing is generated for you.',
    'Check **Issued by** (the person issuing the property) and **Received by** (the accountable person), with their **Position/Office** and dates.',
    'For each line, enter the **Property Number**, and check the **Type / description**, **Brand**, **Model**, **Serial No.**, **Useful life (years)** and **Date acquired**.',
    'Click **Save draft** to keep working later, or **Finalize** when everything is complete.',
    'Read the confirmation and finalize. The document becomes the active custody record.',
]);
figure('22-document-editor', 'A PAR open in the document editor. Locked fields came from the issuance.');
callout('note', 'Lines that came from an issuance are marked **From issuance**. Their **Quantity**, **Unit** and **Unit cost** come from the issued unit and cannot be changed.');
callout('important', 'After finalizing, lines can no longer be added or removed, and the document cannot be deleted. Any later correction needs a reason and is written to the audit log.');
h2('6.4 Correcting a finalized document');
p('Open the document, make the change, enter the **Reason for this correction**, and click **Save correction**. The old and new values are recorded in the audit log.');
h2('6.5 Changing a document\'s status');
p('When property is returned, transferred, renewed or disposed of, open the finalized document, choose the **New status** under **Change status**, enter a **Reason** (at least 5 characters) and click **Change status**. Only an **Active** document can change status.');
table(['Status', 'Meaning'], [
    ['Draft', 'Being prepared. Can be edited freely or deleted.'],
    ['Active', 'Finalized; the current custody record.'],
    ['Returned', 'The property was returned.'],
    ['Transferred', 'The property was transferred to another person.'],
    ['Renewed', 'The custody record was renewed (by default every 3 years).'],
    ['Disposed', 'The property was disposed of.'],
], [2, 6]);
h2('6.6 Encoding a document by hand');
p('For property issued before the system was in use, click **New ICS** or **New PAR** and enter the lines yourself. Hand-encoded documents are labelled **Hand-encoded** in the list.');
h2('6.7 Deleting a draft');
p('Open the draft and click **Delete draft**. Its issued units go back to waiting for a document. Finalized documents cannot be deleted.');
h2('6.8 Printing property tags');
p('Finalizing a PAR, and an ICS when Property Settings say so, adds one **Pending** tag per line to the tag queue.');
where('Property Management → Property Tags');
figure('23-tags', 'The Property Tags page, with the queue on the left and the print panel on the right.');
steps([
    'Tick the tags to print. Use the search and filters (status, document type, fund cluster, office, document date) to find them.',
    'Under **Sticker Sheet**, choose the sheet layout loaded in the printer. An A4 2 × 5 sheet is always available; **Manage** opens Sticker Profiles.',
    'If the sheet is partly used, click the first unused sticker so printing starts there (**Start at Slot**).',
    'Click **Preview & print**. This opens a PDF; previewing changes nothing.',
    'Print the PDF, then answer **Did these tags print correctly?** Untick any tag that came out wrong and click **Confirm printed**. Ticked tags become **Printed**; unticked tags stay Pending so you can print them again.',
]);
bullets([
    'Reprinting a tag that was already printed needs a **Reprint Reason**. Every print is logged.',
    '**Blank Stickers** prints empty stickers (enter the number, then **Print blank stickers**).',
    '**Calibration page** prints a test page to check that tags line up with the stickers. Adjust the offsets in the sticker profile if they do not.',
]);

// 7
h1('7. Monitoring');
h2('7.1 Reports');
p('Stock value, movement, stock health and activity for a period you choose.');
where('Monitoring → Reports');
figure('24-reports', 'The Reports page.');
bullets([
    'Choose the **Period** at the top (from the last 30 days to a custom range). Every figure covers that period.',
    'Summary tiles show stock value on hand, units received and issued (with the change from the previous period), net adjustments, and what needs reordering or expires soon.',
    'Charts show **Stock movement**, **Stock health**, **Receiving by supplier**, **Stock value by location**, **Top issued items**, **Adjustments by type** and **Requisitions by status**.',
    '**Items needing reorder** lists active items at or below their reorder level with the shortfall. It always reflects current stock, not the chosen period.',
]);
h2('7.2 Stock Monitoring');
p('Usable, committed and free stock per item against its thresholds, and how long the stock will last.');
where('Monitoring → Stock Monitoring');
figure('25-stock-monitoring', 'The Stock Monitoring page.');
bullets([
    'The tiles count items by status. Click a tile to filter the list.',
    '**Usage / Day** and **Days of Cover** show how long free stock lasts at recent daily usage. Red means a week or less, amber a month or less.',
    'Expand an item to see its **Batches in issue order**: the order issuance will draw from them.',
    'Filter by **Needs attention** or category, and sort by urgency, days of cover, lowest stock or name.',
    '**Export** saves the filtered item list as a **PDF** or **Excel (.xlsx)** file.',
]);
h2('7.3 Expiration Monitoring');
p('Track batches nearing expiry, see the value at risk, and write off expired stock.');
where('Monitoring → Expiration Monitoring');
figure('26-expiration', 'The Expiration Monitoring page.');
bullets([
    'The tiles show batches already expired and those expiring within 7, 30 and 90 days, with units and value. Click a tile to filter.',
    '**Value at risk** shows the value already expired and the value expiring in each of the next six months.',
    'Each batch shows the days left or how long ago it expired. Red is expired or due today; orange is within a week.',
    '**Export** saves the filtered batch list as a **PDF** or **Excel (.xlsx)** file.',
]);
h3('Writing off expired stock');
steps([
    'Click the **Write off** (trash) button on an expired batch, or tick several expired batches.',
    'Check the list of batches, units and value that will leave stock.',
    'The reason is filled in from your disposal policy. Add who requested and who approved the write-off.',
    'Click **Write off**.',
]);
callout('important', 'Each batch is set to zero with a permanent **Expiry Write-off** adjustment. This cannot be undone.');
h2('7.4 Transaction History');
p('The stock ledger: every receipt, issuance and adjustment with its balance and source document.');
where('Monitoring → Transaction History');
figure('27-transactions', 'The Transaction History page.');
bullets([
    'Search by item, batch, lot, delivery, PO, issuance or request number.',
    'Filter by **Period**, **Type**, **Direction** (Stock in / Stock out) and **Recorded by**. The totals show entries, units in, units out and the net change for your filters.',
    'Each entry links to its source document: the delivery, the issuance and request, or the adjustment.',
    '**Export** saves the filtered entries as a **PDF** or **Excel (.xlsx)** file.',
]);
h2('7.5 Stock Reconciliation');
p('Checks that opening stock + received − issued ± adjusted equals the stock actually on hand.');
where('Monitoring → Stock Reconciliation');
figure('28-reconciliation', 'The Stock Reconciliation page.');
bullets([
    '**Expected** is worked out from the ledger; **Actual** is what the batches really hold; **Variance** is the difference.',
    '**Balanced** means every unit is accounted for. **Short** or **Overflow** means something moved without a matching ledger entry.',
    '**Ledger exceptions** lists individual entries and batches whose numbers do not add up.',
    'Choose a period, category or location, or show only items with a problem. **Export** saves the result as a **PDF** or **Excel (.xlsx)** file.',
]);
callout('tip', 'Fix a real discrepancy with a new adjustment, never by changing history. Expired stock is not an exception; it is tracked on Expiration Monitoring.');
h2('7.6 Audit Logs');
p('Who changed ICS, PAR and RIS records, when and why, with the old and new values.');
where('Monitoring → Audit Logs');
figure('29-audit-logs', 'The Audit Logs page.');
bullets([
    'The **Action** shows whether a record was created, updated, finalized, had its status changed or was deleted, or whether a RIS or document number pattern was overridden.',
    'The **Reason** column shows the reason given for corrections, status changes and pattern overrides.',
    'Open the **Changes** count to see each changed field, with the old value struck through and the new value beside it.',
    'Search by user, document, property or RIS number, or filter by action, record type, date range or user.',
    '**Export** saves the filtered log as a **PDF** or **Excel (.xlsx)** file.',
]);
callout('note', 'The audit log is permanent: entries can never be edited or deleted.');

// 8
h1('8. Configurations');
p('Configurations is at the bottom of the sidebar. It has three pages, listed on the left of the Configurations screen.');
h2('8.1 Storage Locations');
p('The rooms, shelves and bins where stock is kept. Receiving asks where each batch goes.');
figure('30-storage-locations', 'Configurations → Storage Locations.');
steps([
    'Click **Add Storage Location**.',
    'Enter a **Name**, for example "Shelf 1 - Ground Floor".',
    'Choose the **Type**: Shelf, Cabinet, Storage Rack or Storage Room.',
    'Save. The **Batches** column counts how many batches sit in each location.',
]);
h2('8.2 Property Settings');
p('Entity details, classification thresholds and numbering rules for the RIS, ICS and PAR forms.');
figure('31-property-settings', 'Configurations → Property Settings.');
table(['Setting', 'Purpose', 'Default'], [
    ['Entity Name / Entity Address', 'Printed on the letterhead of every property form.', 'The hospital\'s name; Palo, Leyte'],
    ['SPLV Threshold', 'Unit cost at or below this is SPLV.', '₱5,000.00'],
    ['PPE Threshold', 'Unit cost at or above this is PPE.', '₱50,000.00'],
    ['ICS Tagging', 'Which ICS lines get property tags: All ICS items, High-value (SPHV) only, or No ICS items. PAR lines always get tags.', 'All ICS items'],
    ['Paper Size', 'Paper for the printed forms: A4, Letter or Legal.', 'A4'],
    ['Renewal Period (Years)', 'When an ICS or PAR becomes due for renewal.', '3 years'],
    ['RIS / ICS / PAR Number patterns', 'The usual format of each number. A number that does not match needs an override reason, which is audited.', 'RIS: 8 digits; ICS: SPLV- or SPHV-YYYY-MM-NNN; PAR: YYYY-MM-NNN'],
], [2.2, 4, 2.6]);
callout('important', 'Changing the thresholds affects how newly issued units are classified. Agree on changes with your property officer first.');
h2('8.3 Sticker Profiles');
p('The layouts of the sticker sheets that property tags are printed on. All measurements are in millimetres, and the preview updates as you type.');
figure('32-sticker-profiles', 'Configurations → Sticker Profiles.');
steps([
    'Click **Add Sticker Profile**.',
    'Enter a **Name** (for example "A4 · 2 × 5"), the page, the number of **Columns** and **Rows**, and the sticker sizes and margins.',
    'Use the **Calibration Offsets** to shift the print if a calibration page shows the tags are not lined up.',
    'Check that the preview says **Fits**, then save.',
]);
callout('note', 'The default profile cannot be deleted, and neither can a profile that has been used for prints.');

// 9
h1('9. Users (administrators only)');
p('Only administrators see the **Users** page. You are asked to confirm your password when you open it.');
where('Users, at the bottom of the sidebar');
figure('33-users', 'The Users page.');
h2('9.1 Adding a user');
steps([
    'Click **Add User**.',
    'Enter the person\'s **Name** and **Email**, and a **Password** (twice).',
    'Turn on **Admin** only for people who should manage users.',
    'Leave **Active** on. Inactive users cannot sign in.',
    'Turn on **Email stock alerts** if the person should be e-mailed when an item drops to Reorder, Critical or Out of stock.',
    'Click **Save User**, then give the password to the person so they can sign in.',
]);
h2('9.2 Editing or deactivating a user');
p('Use the **⋯** menu on a row to edit a user. To keep their current password, leave **New password** blank. Deactivate someone who has left instead of deleting them, so their history stays intact. You cannot change your own role.');

// 10
h1('10. Notifications and automatic checks');
table(['Notification', 'Who receives it', 'When'], [
    ['Stock alert e-mail', 'Staff with stock alerts turned on', 'When an item gets worse: drops to Reorder, Critical or Out of stock. One action sends at most one e-mail, listing every item that got worse. Improvements send nothing.'],
    ['Request received e-mail', 'The requester, if they gave an e-mail address', 'Right after the request is submitted, confirming its number.'],
    ['Request status e-mail', 'The requester, if they gave an e-mail address', 'When the request\'s status changes.'],
], [2, 2.5, 4]);
p('Every morning at 6:00 the system also checks for batches that expired overnight without any stock movement, and updates the stock statuses (sending alerts if needed).');
callout('note', 'For IT staff: e-mails are sent by a background queue and the 6:00 check is run by the scheduler. Both must be kept running on the server, or e-mails and daily checks will stop.');

// Appendices
h1('Appendix A. Glossary');
table(['Term', 'Meaning'], [
    ['Batch', 'One delivered quantity of an item, with its own batch and lot numbers, location, cost and expiry.'],
    ['Committed', 'Stock approved for a request but not yet released.'],
    ['FEFO', 'First expiry, first out. Used for items that require expiry.'],
    ['FIFO', 'First in, first out. Used for all other items.'],
    ['Free stock', 'Usable stock minus committed stock.'],
    ['ICS', 'Inventory Custodian Slip: custody record for semi-expendable property (SPLV and SPHV).'],
    ['Ledger', 'The list of every stock movement (receipts, issuances, adjustments). See Transaction History.'],
    ['Lot No.', 'The manufacturer\'s or supplier\'s lot number for a batch.'],
    ['PAR', 'Property Acknowledgment Receipt: custody record for PPE.'],
    ['PPE', 'Property, plant and equipment: property with a unit cost at or above the PPE threshold.'],
    ['RIS', 'Requisition and Issue Slip (Appendix 63): the request, its approval and its issuance on one form.'],
    ['SPHV / SPLV', 'Semi-expendable property, high value / low value.'],
    ['Usable stock', 'Unexpired stock on hand.'],
], [2, 6]);

h1('Appendix B. Status and type reference');
h3('Requisition status');
table(['Status', 'Meaning'], [
    ['Pending Approval', 'Waiting for a decision.'], ['Approved', 'Quantities committed; waiting to be released.'],
    ['Partially Issued', 'Some approved quantities released.'], ['Issued', 'Everything approved has been released.'],
    ['Rejected', 'Not approved.'], ['Cancelled', 'Cancelled while pending.'],
], [2, 6]);
h3('Receipt status');
table(['Status', 'Meaning'], [
    ['Fully Delivered', 'Everything ordered was received.'], ['Partial Delivery', 'More is expected.'], ['Closed – Short', 'Closed before everything arrived.'],
], [2, 6]);
h3('Ledger transaction types');
table(['Type', 'Meaning'], [
    ['Receipt', 'Stock received from a delivery.'], ['Issuance', 'Stock released to a requester.'], ['Adjustment', 'A correction: damage, loss, expiry write-off, count correction or return.'],
], [2, 6]);
h3('Property tag status and print kinds');
table(['Value', 'Meaning'], [
    ['Pending', 'Waiting to be printed (or printed wrongly and not confirmed).'], ['Printed', 'Printed and confirmed.'],
    ['First print / Reprint', 'Logged for each confirmed print. A reprint needs a reason.'],
    ['Blank stickers / Calibration page', 'Logged when blank stickers or a calibration page are printed.'],
], [2, 6]);
h3('Audit log actions');
table(['Action', 'Meaning'], [
    ['Created / Updated / Deleted', 'A record was added, changed or removed.'], ['Finalized', 'An ICS or PAR was finalized.'],
    ['Status changed', 'An ICS or PAR moved to Returned, Transferred, Renewed or Disposed.'],
    ['RIS No. pattern override / Document No. pattern override', 'A number that does not match the usual pattern was accepted with a reason.'],
], [3, 5]);

h1('Appendix C. Frequently asked questions');
const faq = [
    ['Why can\'t I release a request?', 'The release is all or nothing. If any line does not have enough usable (unexpired) stock, nothing is released. Check the item on Stock Monitoring, receive more stock, or release a smaller quantity now and the rest later.'],
    ['I approved a request but the stock did not go down.', 'That is expected. Approval only commits quantities. Stock is deducted at Issuance.'],
    ['I recorded a wrong adjustment. How do I delete it?', 'You cannot. Adjustments are permanent. Record a new adjustment that reverses the mistake, and explain it in the reason.'],
    ['A supplier is missing from the Receiving form.', 'The supplier is probably inactive. Reactivate it on Inventory → Suppliers.'],
    ['The expiration date is required but the item does not expire.', 'The item has **Requires Expiry** turned on. Edit the item and turn it off if it really has no expiry.'],
    ['The form says my RIS or document number does not match the pattern.', 'Check the number for typing mistakes. If it is correct, enter an override reason. The reason is recorded in the audit log.'],
    ['How do I change a finalized ICS or PAR?', 'Open it, make the change, enter the reason for the correction and save. Lines cannot be added or removed after finalizing.'],
    ['The tags printed out of line with the stickers.', 'Print a calibration page, then adjust the calibration offsets of the sticker profile (Configurations → Sticker Profiles).'],
    ['I am not getting stock alert e-mails.', 'Turn on **Email Me Stock Alerts** in Settings → Profile. Alerts are only sent when an item gets worse. If nobody receives e-mails, ask IT to check that the background queue is running.'],
    ['A requester lost their tracking number.', 'Find the request on Requisitions → Requests by name, purpose or designation. The tracking number is shown with the request.'],
];
faq.forEach(([q, a]) => { h3(q); p(a); });

// ---------- document ----------

const doc = new Document({
    creator: 'GBTRGHSC Inventory System',
    title: 'GBTRGHSC Inventory System — User Manual',
    styles: {
        default: { document: { run: { font: FONT, size: 22 } } },
        paragraphStyles: [
            { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
                run: { font: FONT, size: 36, bold: true, color: GREEN }, paragraph: { spacing: { before: 240, after: 200 }, keepNext: true, outlineLevel: 0 } },
            { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
                run: { font: FONT, size: 28, bold: true, color: '1F2937' }, paragraph: { spacing: { before: 320, after: 120 }, keepNext: true, outlineLevel: 1 } },
            { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true,
                run: { font: FONT, size: 23, bold: true, color: '374151' }, paragraph: { spacing: { before: 200, after: 80 }, keepNext: true, outlineLevel: 2 } },
        ],
    },
    numbering: {
        config: [
            { reference: 'bullets', levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 270 } } } }] },
            { reference: 'steps', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 360 } } } }] },
        ],
    },
    sections: [
        { properties: { page: { margin: { top: 1440, bottom: 1440, left: 1440, right: 1440 } } }, children: cover },
        {
            properties: { page: { margin: { top: 1440, bottom: 1440, left: 1440, right: 1440 }, pageNumbers: { start: 1 } } },
            headers: { default: new Header({ children: [new Paragraph({
                border: { bottom: { style: BorderStyle.SINGLE, size: 4, color: 'C8CCD0', space: 4 } },
                tabStops: [{ type: TabStopType.RIGHT, position: CONTENT_W }],
                children: [new TextRun({ text: 'GBTRGHSC Inventory System', size: 18, color: GREY }), new TextRun({ text: '\tUser Manual', size: 18, color: GREY })],
            })] }) },
            footers: { default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER,
                children: [new TextRun({ children: ['Page ', PageNumber.CURRENT, ' of ', PageNumber.TOTAL_PAGES], size: 18, color: GREY })] })] }) },
            children: body,
        },
    ],
});

Packer.toBuffer(doc).then((buf) => {
    fs.writeFileSync(outFile, buf);
    console.log('wrote', outFile, buf.length, 'bytes,', figureNo, 'figures');
});
