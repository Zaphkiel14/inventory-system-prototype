{{--
ICS dompdf styles, loaded after pdf.partials.property-form-styles. The PAR
loads them too for the shared pdf.partials.coa-letterhead.
Sizes are in pt so they match the printed form. The letterhead and title use
Helvetica (Arial metrics), which keeps the entity name narrow enough to wrap
after "GENERAL" next to the seal and the form box on A4.
--}}
<style>
    .ics-appendix { text-align: right; font-style: italic; font-size: 10px; }

    table.ics-letterhead { margin-top: 4px; font-family: Helvetica, Arial, sans-serif; }
    table.ics-letterhead td { vertical-align: middle; padding: 0; }
    /* The seal cell carries the gap after the seal, so the heading text and the rule start at the same x. */
    table.ics-letterhead .ics-seal-cell { width: 64pt; }
    /* As tall as the heading: two 15.4pt name lines + two 13.2pt lines. */
    table.ics-letterhead .ics-seal { height: 57pt; width: auto; }
    /* 547pt = A4 width less the 32px page margins: 64pt seal + 405pt heading + 78pt box. */
    table.ics-letterhead .ics-heading { text-align: left; width: 405pt; }
    table.ics-letterhead .ics-heading-wide { width: 469pt; }
    /* Capped between "...GENERAL" (340.7pt) and "...GENERAL HOSPITAL" (415.4pt) in Helvetica Bold 14pt, so the default name breaks after GENERAL on any paper size. */
    table.ics-letterhead .ics-entity { font-size: 14pt; line-height: 15.4pt; font-weight: bold; max-width: 375pt; }
    table.ics-letterhead .ics-address { font-size: 12pt; line-height: 13.2pt; }
    table.ics-letterhead .ics-section { font-size: 12pt; line-height: 13.2pt; font-weight: bold; font-style: italic; }
    /* Bottom-aligned so the box ends level with the PROPERTY AND SUPPLY SECTION line, just above the rule. */
    table.ics-letterhead td.ics-box-cell { width: 78pt; vertical-align: bottom; }
    .ics-box { border: 1px solid #000; padding: 3pt 3pt; font-size: 7.5pt; line-height: 9pt; text-align: left; white-space: nowrap; }
    table.ics-letterhead td.ics-rule-cell { vertical-align: top; }

    .ics-rule-thick { border-top: 2.25pt solid #000; margin-top: 4pt; height: 0; }
    .ics-rule-thin { border-top: 0.75pt solid #000; margin-top: 1.5pt; height: 0; }

    .ics-title { text-align: center; font-family: Helvetica, Arial, sans-serif; font-size: 16pt; font-weight: bold; font-style: italic; margin: 10px 0 8px 0; }

    /* Thicker item grid than the RIS (property-form-styles keeps 1px there); collapsed borders draw each shared edge once. */
    table.grid th, table.grid td { border-width: 1.5pt; }

    /* Type sizes for the ICS and PAR (the RIS keeps the smaller px sizes in property-form-styles): plain grid text 8pt, bold grid text 10pt, 8pt subtext. */
    table.grid td { font-size: 8pt; }
    table.grid th, table.grid .item, table.grid .total td { font-size: 10pt; }
    table.grid .item-type, table.grid .unit-line { font-size: 8pt; }
    table.meta td { font-size: 10pt; }
    .meta-strong { font-weight: bold; }

    /* No top border: the grid's bottom edge is the join, so it is never doubled. */
    table.ics-sign { border: 1.5pt solid #000; border-top: none; }
    table.ics-sign td.ics-sign-col { width: 50%; padding: 4px 18px 8px 18px; vertical-align: top; }
    table.ics-sign td.ics-sign-divider { border-left: 1.5pt solid #000; }
    .ics-sign-head { font-size: 10pt; text-align: left; font-weight: bold; }
    .ics-sign-space { height: 26px; }
    /* Tall enough for one 10pt line. */
    .ics-sign-line { border-bottom: 1px solid #000; text-align: center; font-size: 10pt; min-height: 13pt; height: 13pt; padding: 0 2px; }
    .ics-sign-name { font-weight: bold; }
    .ics-sign-caption { text-align: center; font-size: 8pt; margin-bottom: 7px; }
    /* Opt-in (PAR): room for a two-line name caption in every column, so the position and date lines stay level. */
    .ics-sign-caption-2 { line-height: 9.6pt; height: 19.2pt; }
</style>
