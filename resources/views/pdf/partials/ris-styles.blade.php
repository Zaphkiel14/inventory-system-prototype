{{-- RIS (Appendix 63) print styles, shared by pdf/ris and pdf/ris-batch. Include after property-form-styles. --}}
<style>
    /*
     * RIS-only. RisDocument splits the lines into panels (one full RIS page each) and the controller prints
     * on a landscape sheet, so each sheet holds two panels side by side (table.ris-sheet, two fixed 50% cells):
     * panel 1 on the left, 2 on the right, 3 on the next sheet's left, and so on. An odd last panel leaves the
     * right half blank. Every panel repeats the whole form; only the item rows change:
     *   table.ris-top    Appendix 63 letterhead (both logos, form box) and Fund Cluster
     *   table.ris-meta   Division/RC Code, Office/RIS No. (colspan 3 / 5 so the divider meets the
     *                    Description|Quantity line), then the column-group and column headings
     *   div.ris-body     fixed-height item area: the panel's item rows, then `blank_rows` ruled empty rows
     *                    that fill it to the bottom; on the last panel the first blank row's Description
     *                    cell reads NOTHING FOLLOWS. The last row is padded by the space left under whole rows,
     *                    and table.ris-rules (an empty full-height copy of the columns behind the rows) keeps
     *                    the column lines running if wrapped text came out shorter than the splitter estimated
     *   table.ris-foot   Purpose and a thin decorative spacer row
     *   div.ris-sign     the shared signature block, a sibling table so its edges line up with the rows
     *   div.ris-page     "Page x of y", counting panels
     * The server paginates, so nothing here relies on dompdf breaking or repeating table headers.
     */
    @page { margin: 18pt 20pt; }
    body { font-size: 7pt; }

    table.ris-sheet { table-layout: fixed; }
    table.ris-sheet td.ris-half { width: 50%; padding: 0; vertical-align: top; }
    table.ris-sheet td.ris-half-left { padding-right: 9pt; }
    table.ris-sheet td.ris-half-right { padding-left: 9pt; }
    .ris-sheet-break { page-break-after: always; }

    .ris-panel .appendix { font-size: 7.5pt; margin-bottom: 1pt; }
    .ris-panel table.grid { margin-top: 0; table-layout: fixed; }
    .ris-panel table.grid th, .ris-panel table.grid td { padding: 1.5pt 2.5pt; }
    .ris-panel table.grid th { font-size: 5pt; padding: 1.5pt 0.5pt; }

    table.ris-top td { border: 1px solid #000; padding: 2pt 3pt; vertical-align: middle; }

    /*
     * Letterhead: one table, left logo | heading | right logo + form box. Its first row holds only the title,
     * in the heading column, so the title shares the entity name's centre whatever the column widths.
     */
    table.ris-top td.ris-head-cell { padding: 3pt 4pt 3pt 4pt; }
    table.ris-head td { border: none; padding: 0; vertical-align: middle; }
    table.ris-head td.ris-logo { width: 15%; padding-left: 16pt;}
    table.ris-head td.ris-logo-right { width: 13%; text-align: right; padding-right: 5pt; }
    table.ris-head td.ris-formbox-cell { width: 10%; }
    .ris-logo-img { height: 41pt; width: auto; }
    .ris-heading { text-align: center; }
    /*
     * The title is wider than the heading column. A zero-width block centred in the column keeps the title from
     * widening it, and dompdf centres the overflowing nowrap line on that point, so both sides overflow equally.
     */
    .ris-title { width: 0; margin: 0 auto; white-space: nowrap; font-size: 14pt; font-weight: bold; letter-spacing: 0.4pt; line-height: 1.5; }
    .ris-entity { margin-top: -2pt; font-size: 10pt; font-weight: bold; text-transform: uppercase; line-height: 1.2;}
    .ris-entity span { border-bottom: 1px solid #000; padding: 0 6pt 1pt 6pt; }
    .ris-caption { margin-top: 1pt; font-size: 5.5pt; font-style: italic; }
    .ris-formbox { border: 1px solid #000; padding: 0.5pt 1pt; text-align: left; font-size: 5pt; line-height: 1; }
    table.ris-top td.ris-head-cell { border-bottom: none; }
    table.ris-top td.ris-fund { border-top: none; border-bottom: none; }
    table.ris-top table.ris-fund-row td { border: none; padding: 0; height: 10pt; vertical-align: bottom; }
    table.ris-top table.ris-fund-row td.ris-fund-spacer { width: 60%; }
    table.ris-top table.ris-fund-row td.ris-fund-block { width: 40%; }
    table.ris-top table.ris-fund-row td.ris-fund-label { width: 50pt; white-space: nowrap; }
    table.ris-top table.ris-fund-row td.ris-fund-fill { border-bottom: 1px solid #000; padding: 0 2pt; white-space: nowrap; overflow: hidden; }

    /* Division/Office rows, column groups */
    table.grid tr.ris-sizer td { height: 0; padding: 0; border: none; font-size: 0; line-height: 0; }
    table.grid td.ris-meta-cell { text-align: left; vertical-align: middle; height: 10pt; }
    .group { font-style: italic; font-size: 6.5pt; }

    /*
     * Item area: item rows, then ruled blank rows down to the bottom. Every text line is 9pt and a
     * one-line row is 15pt (RisPanelSplitter's ROW_HEIGHT_PT, plus 9pt per extra line).
     */
    .ris-body { position: relative; overflow: hidden; }
    .ris-panel table.ris-rules { position: absolute; top: 0; left: 0; }
    .ris-panel table.ris-rules td { border-top: none; padding: 0; }
    .ris-panel table.ris-rows { position: relative; }
    .ris-panel table.ris-rows tr:first-child td { border-top: none; }
    .ris-panel table.ris-rows td { padding-top: 2.625pt; padding-bottom: 2.625pt; height: 9pt; line-height: 7.03125pt; vertical-align: middle; }
    table.ris-rows .item, table.ris-rows .unit-line { line-height: 7.03125pt; margin-top: 0; }
    .tick { font-size: 7.5pt; }
    table.ris-rows td.ris-code { font-size: 6.5pt; }
    .unit-line { font-size: 5.5pt; }
    table.ris-rows td.nothing { text-align: center; font-weight: bold; font-size: 6pt; letter-spacing: 0.5pt; white-space: nowrap; }

    /* Footer: Purpose, then the signatures nested in a full-width cell (no border of their own, no top line) */
    table.grid td.ris-purpose { height: 18pt; border-top: none; }
    table.grid td.ris-spacer { height: 2pt; padding: 0; font-size: 0; line-height: 0; border-top: none; }
    /* Signatures: same type, line height and padding as the item rows; no top line (the spacer row's bottom is it) */
    .ris-sign table.sign td { padding: 2.625pt 2.5pt; height: 9pt; font-size: 7pt; line-height: 7.03125pt; vertical-align: middle; }
    .ris-sign table.sign-shared td.sig { height: 18pt; vertical-align: top; }
    .ris-sign table.sign tr:first-child td { border-top: none; }
    /* The empty top-left cell and "Signature:" read as one label cell: no line between them */
    .ris-sign table.sign-shared tr:first-child td.row-head { border-bottom-style: hidden; }

    .ris-page { text-align: right; font-size: 6.5pt; color: #555; margin-top: 2pt; }
</style>
