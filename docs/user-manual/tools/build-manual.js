// Builds ../User-Manual.docx from the guides in resources/manual (shared with the in-app manual) and the
// screenshots in ../images.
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
    new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'HOARD: Hospital Operations Asset & Resource Database', size: 28, color: GREEN, bold: true })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 240, after: 240 }, children: [new TextRun({ text: 'User Manual', size: 64, bold: true })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Supplies, Requisitions and Property Management', size: 28, color: GREY })] }),
    new Paragraph({ spacing: { before: 2400 }, alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Governor Benjamin T. Romualdez General Hospital and Schistosomiasis Center', size: 22 })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Palo, Leyte', size: 22 })] }),
    new Paragraph({ spacing: { before: 600 }, alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Version 2.0 · December 2026', size: 20, color: GREY })] }),
    new Paragraph({ children: [new PageBreak()] }),
    new Paragraph({ spacing: { after: 200 }, children: [new TextRun({ text: 'Contents', bold: true, size: 36, color: GREEN })] }),
    new TableOfContents('Contents', { hyperlink: true, headingStyleRange: '1-2' }),
];

// ---------- content ----------

// The text lives in resources/manual and is shared with the in-app User Manual: manual.json lists the
// sections and guides, guides/<slug>.md holds each guide. Edit it there, never here.

const manualDir = path.resolve(__dirname, '../../../resources/manual');
const manifest = JSON.parse(fs.readFileSync(path.join(manualDir, 'manual.json'), 'utf8'));
const chapterOf = {};
manifest.sections.forEach((section, i) => section.guides.forEach((guide, j) => { chapterOf[guide.slug] = `${i + 1}.${j + 1}`; }));

/** Guide links become "text (section 3.2)"; escaped characters lose their backslash. */
function inline(text) {
    return text
        .replace(/\[([^\]]+)\]\(guide:([a-z0-9-]+)[^)]*\)/g, (_, label, slug) => {
            if (!chapterOf[slug]) throw new Error('Link to an unknown guide: ' + slug);
            return `${label} (section ${chapterOf[slug]})`;
        })
        .replace(/\\([*_#|\[\]\\])/g, '$1');
}

const tableCells = (line) => line.trim().replace(/^\||\|$/g, '').split('|').map((cell) => inline(cell.trim()));

/** Column widths follow the longest text in each column, within limits. */
function columnWidths(rows) {
    return rows[0].map((_, i) => Math.min(6, Math.max(1.8, Math.max(...rows.map((r) => r[i].length)) / 12)));
}

/** Renders the Markdown subset the guides use. Anything else is an error, so nothing is dropped silently. */
function guideBody(slug) {
    const lines = fs.readFileSync(path.join(manualDir, 'guides', slug + '.md'), 'utf8').split(/\r?\n/);
    let i = 0;
    const take = (test) => { const out = []; while (i < lines.length && test(lines[i])) out.push(lines[i++]); return out; };

    while (i < lines.length) {
        const line = lines[i];
        let m;
        if (!line.trim()) { i++; continue; }
        if ((m = line.match(/^#{2,3} (.+)$/))) { h3(inline(m[1])); i++; continue; }
        if ((m = line.match(/^!\[([^\]]+)\]\(([^)]+)\.png\)$/))) { figure(m[2], m[1]); i++; continue; }
        if ((m = line.match(/^> \*\*(Note|Tip|Important):\*\* (.+)$/))) { callout(m[1].toLowerCase(), inline(m[2])); i++; continue; }
        if (/^- /.test(line)) { bullets(take((l) => /^- /.test(l)).map((l) => inline(l.slice(2)))); continue; }
        if (/^\d+\. /.test(line)) { steps(take((l) => /^\d+\. /.test(l)).map((l) => inline(l.replace(/^\d+\. /, '')))); continue; }
        if (/^\|/.test(line)) {
            const [head, , ...rows] = take((l) => /^\|/.test(l)).map(tableCells);
            table(head, rows, columnWidths([head, ...rows]));
            continue;
        }
        if (/^[#>!|]|^\s/.test(line)) throw new Error(`${slug}.md line ${i + 1}: unsupported Markdown: ${line}`);
        p(inline(line));
        i++;
    }
}

h1('About this manual');
p('This manual explains how to use HOARD, the hospital\'s inventory system. The same guides are in the system itself: click the book icon at the top of any page to search them or to show only the guides for your job.');
bullets([
    '**Bold text** is a button, field, column or menu name as it appears on screen.',
    '**Inventory → Receiving** means: open the **Inventory** group in the sidebar, then click **Receiving**.',
    'Important boxes describe rules that are easy to miss or actions that can\'t be undone.',
    'Screenshots show demonstration data. Names, numbers and amounts on your screen will differ.',
]);

manifest.sections.forEach((section, i) => {
    h1(`${i + 1}. ${section.title}`);
    section.guides.forEach((guide) => {
        h2(`${chapterOf[guide.slug]} ${guide.title}`);
        p(guide.summary);
        guideBody(guide.slug);
    });
});

// ---------- document ----------

const doc = new Document({
    creator: 'HOARD',
    title: 'HOARD — User Manual',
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
                children: [new TextRun({ text: 'HOARD', size: 18, color: GREY }), new TextRun({ text: '\tUser Manual', size: 18, color: GREY })],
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
