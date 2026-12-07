<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Monitoring export row limits
    |--------------------------------------------------------------------------
    |
    | The most rows a Monitoring page export may hold. A larger export is
    | refused (never truncated) and the user is asked to narrow the filters.
    |
    */

    'xlsx_max_rows' => 10_000,

    'pdf_max_rows' => 1_000,

    /*
    | Lower (or higher) limits for single pages, keyed by the page's export
    | slug. Audit Logs rows hold long text, so their PDF is slow to render.
    */

    'page_limits' => [
        'audit-logs' => ['pdf' => 500],    ],

];
