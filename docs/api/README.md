# Inventory Reports API (v1)

A read-only JSON API for the inventory system's report figures. It returns the same numbers, and takes the same filters, as the Reports page and its PDF and Excel exports.

- **Public.** No sign-in or token is needed. Anyone who can reach the server can call it.
- **Read-only.** Only `GET` (and `HEAD`) are accepted. Calling the API never changes data.
- **Rate-limited.** 60 requests per minute per IP address, shared by both endpoints.
- **Cross-origin.** Browsers on any website may call it (`Access-Control-Allow-Origin: *`).

## Contents

- [Quick start](#quick-start)
- [Endpoints](#endpoints)
- [Filters](#filters)
- [Response envelope](#response-envelope)
- [Sections](#sections)
- [Errors](#errors)
- [Rate limit and caching](#rate-limit-and-caching)
- [Conventions](#conventions)

## Quick start

The base URL is `https://<your-host>/api/v1`. The examples below use `https://inventory.example`.

```bash
# Every section for the last 90 days (the default)
curl -s https://inventory.example/api/v1/reports

# One section, last 30 days, grouped by week
curl -s "https://inventory.example/api/v1/reports/movement?range=30&group_by=week"

# Two sections for a custom range
curl -s "https://inventory.example/api/v1/reports?range=custom&from=2026-10-01&to=2026-11-15&sections[]=summary&sections[]=top-issued"

# The five batches expiring soonest within 90 days
curl -s "https://inventory.example/api/v1/reports/expiring?expiring_days=90&limit=5"
```

## Endpoints

| Method | Path | Returns |
|---|---|---|
| `GET` | `/api/v1/reports` | Several sections at once (all ten by default), keyed by section name |
| `GET` | `/api/v1/reports/{section}` | One section |

`{section}` is one of: `summary`, `movement`, `stock-health`, `reorder-items`, `receiving-by-supplier`, `stock-by-location`, `top-issued`, `adjustments-by-type`, `requisitions-by-status`, `expiring`. Any other value returns `404`.

## Filters

All filters are optional query-string parameters. Invalid values return `422` (see [Errors](#errors)). Nothing is silently corrected.

| Parameter | Values | Default | Notes |
|---|---|---|---|
| `range` | `30`, `90`, `180`, `365`, `ytd`, `custom` | `90` | Days ending today (inclusive), year to date, or a custom window. |
| `from` | `YYYY-MM-DD` | — | Required when `range=custom`. Not after `to` or today. |
| `to` | `YYYY-MM-DD` | — | Required when `range=custom`. Not after today. A custom range may span at most 1,096 days (3 years). |
| `group_by` | `day`, `week`, `month` | depends on the span | The bucket for `movement`. Default: `day` up to 31 days, `week` up to 120 days, otherwise `month`. |
| `sections[]` | section names | all ten | Only on `/api/v1/reports`. Repeat it to pick several: `sections[]=summary&sections[]=expiring`. On `/api/v1/reports/{section}` valid values are ignored, but invalid ones still return `422`. |
| `limit` | `1`–`100` | `100` | Maximum rows for the ranked sections: `reorder-items`, `receiving-by-supplier`, `stock-by-location`, `top-issued`, `expiring`. Others ignore it. |
| `expiring_days` | `1`–`365` | `30` | How far ahead the `expiring` section looks. Others ignore it. |

`from` and `to` are validated even when `range` is not `custom`, so send them only with `range=custom`.

### Period and snapshot sections

- **Period sections** count activity inside the selected window: `summary` (in part), `movement`, `receiving-by-supplier`, `top-issued`, `adjustments-by-type`, `requisitions-by-status`.
- **Snapshot sections** show stock as it is right now and ignore `range`, `from`, `to` and `group_by`: `stock-health`, `reorder-items`, `stock-by-location`, `expiring`. Their `meta.section.snapshot` is `true`.

## Response envelope

Every successful response is `200` with this shape:

```json
{
  "data": { },
  "meta": {
    "period": {
      "range": "30",
      "from": "2026-11-08",
      "to": "2026-12-07",
      "previous_from": "2026-10-09",
      "previous_to": "2026-11-07",
      "group_by": "day"
    },
    "limit": 100,
    "expiring_days": 30,
    "generated_at": "2026-12-07T11:28:32+08:00",
    "api_version": "v1"
  }
}
```

| Field | Meaning |
|---|---|
| `meta.period.range` | The range in force (your value, or `90`). |
| `meta.period.from` / `to` | The resolved window, inclusive whole days. |
| `meta.period.previous_from` / `previous_to` | The window of the same length just before it, used for comparisons in `summary`. |
| `meta.period.group_by` | The bucket actually used (your value or the default). |
| `meta.limit` | The row limit in force. Present even when the section ignores it. |
| `meta.expiring_days` | The look-ahead in force for `expiring`. |
| `meta.generated_at` | When the figures were computed (ISO 8601 with offset). |
| `meta.api_version` | Always `v1` on these endpoints. |

**`/api/v1/reports`**: `data` is an object keyed by section name, in the order listed under [Endpoints](#endpoints):

```json
{ "data": { "summary": { }, "movement": [ ] }, "meta": { } }
```

**`/api/v1/reports/{section}`**: `data` is that section's value, and `meta` also has a `section` object:

```json
"section": {
  "key": "top-issued",
  "label": "Top issued items",
  "description": "Items with the most units issued.",
  "snapshot": false
}
```

## Sections

Money is in Philippine pesos (₱), as a JSON number rounded to 2 decimals. Whole amounts serialise without decimals (`2388040`, not `2388040.00`). Quantities are whole units in each item's own unit of measure.

### `summary` (object)

Mixes current stock figures with activity in the period.

| Field | Type | Meaning |
|---|---|---|
| `stock_value` | number | Value of usable stock right now (not expired, quantity × unit cost). |
| `stock_units` | integer | Units of usable stock right now. |
| `expired_value` | number | Value of expired batches still holding stock. |
| `received` | integer | Units received in the period. |
| `received_delta` | number \| null | % change against the previous window, 1 decimal. `null` when the previous window had none. |
| `issued` | integer | Units issued in the period (positive). |
| `issued_delta` | number \| null | % change against the previous window, as above. |
| `adjusted` | integer | Net units adjusted in the period (signed: negative = stock written down). |
| `adjusted_previous` | integer | The same for the previous window. |
| `needs_reorder` | integer | Active items that are out of stock, critical or at their reorder level right now. |
| `out_of_stock` | integer | Active items with no available stock right now. |
| `expiring_soon` | integer | **Batches** expiring within 30 days. Always 30; ignores `expiring_days`. |

```json
{"stock_value":6765843.05,"stock_units":5377,"expired_value":66105.65,"received":3582,"received_delta":115,"issued":44,"issued_delta":null,"adjusted":-97,"adjusted_previous":0,"needs_reorder":9,"out_of_stock":3,"expiring_soon":5}
```

### `movement` (array, period)

One row per bucket, oldest first. Buckets with no activity are included with zeros.

| Field | Type | Meaning |
|---|---|---|
| `date` | string | Start of the bucket (`YYYY-MM-DD`). Weeks start on Monday and months on the 1st, so the first bucket may start before `meta.period.from`, and the first and last buckets can be partial. |
| `received` | integer | Units received. |
| `issued` | integer | Units issued (positive). |
| `written_down` | integer | Units removed by negative adjustments (positive). Positive adjustments are not counted, so this differs from `summary.adjusted`. |

```json
[{"date":"2026-11-09","received":1009,"issued":0,"written_down":52},{"date":"2026-11-16","received":315,"issued":16,"written_down":9}]
```

### `stock-health` (object, snapshot)

Active items counted by status. An item's available stock is compared with its own levels: `out` = 0 or less, `critical` = at or below its minimum stock, `reorder` = at or below its reorder level, otherwise `healthy`.

| Field | Type |
|---|---|
| `out`, `critical`, `reorder`, `healthy` | integer |

```json
{"out":3,"critical":5,"reorder":1,"healthy":30}
```

### `reorder-items` (array, snapshot, uses `limit`)

Active items at or below their reorder level. Most urgent first (out, then critical, then reorder), then the largest shortfall.

| Field | Type | Meaning |
|---|---|---|
| `name` | string | Item name. |
| `item_code` | string | Item code; identifies the item. |
| `unit` | string | Unit of measure. |
| `minimum_stock` | integer | Critical level. |
| `reorder_level` | integer | Reorder level. |
| `available_qty` | integer | Units in usable (unexpired, non-empty) batches. Quantities approved on requisitions but not yet issued are still included. |
| `last_received_at` | string \| null | When the item was last received (ISO 8601 with offset), or `null` if never. |
| `health` | string | `out`, `critical` or `reorder`. |
| `shortfall` | integer | Units needed to reach the reorder level (never negative). |

```json
[{"name":"Printer Ink Cartridge - Cyan","item_code":"INV-8864","unit":"Piece","minimum_stock":18,"reorder_level":46,"available_qty":0,"last_received_at":null,"health":"out","shortfall":46}]
```

### `receiving-by-supplier` (array, period, uses `limit`)

Deliveries received in the period, by the receipt's received date, highest value first.

| Field | Type | Meaning |
|---|---|---|
| `supplier` | string | Supplier name. |
| `value` | number | Total value received. |
| `units` | integer | Units received. |
| `donated_value` | number | Part of `value` that came as donations. |
| `purchased_value` | number | Part of `value` that was purchased. `donated_value + purchased_value = value`. |
| `deliveries` | integer | Number of separate receipts. |

```json
[{"supplier":"Weber, Treutel and Feeney Inc","value":2388040,"units":80,"donated_value":0,"purchased_value":2388040,"deliveries":2}]
```

### `stock-by-location` (array, snapshot, uses `limit`)

Usable stock by storage location, highest value first. Locations with no usable stock are left out.

| Field | Type |
|---|---|
| `location` | string |
| `value` | number |
| `units` | integer |

```json
[{"location":"Shelf 2 - Third Floor","value":1074432.53,"units":887}]
```

### `top-issued` (array, period, uses `limit`)

Items with the most units issued in the period, most first.

| Field | Type |
|---|---|
| `item` | string (item name) |
| `units` | integer |

```json
[{"item":"HDMI Cable","units":10},{"item":"Extension Cord","units":10}]
```

### `adjustments-by-type` (array, period)

Stock adjustments made in the period, by type, in a fixed order: `damage`, `loss`, `expiry_write_off`, `count_correction`, `return`. Types with no adjustments are left out, so the array may be empty.

| Field | Type | Meaning |
|---|---|---|
| `type` | string | Adjustment type key. |
| `label` | string | Display name. |
| `count` | integer | Number of adjustments. |
| `units` | integer | Net units (signed). |

```json
[{"type":"damage","label":"Damage","count":7,"units":-16},{"type":"count_correction","label":"Count Correction","count":7,"units":15}]
```

### `requisitions-by-status` (array, period)

Requisitions **submitted** in the period, counted by their **current** status. Fixed order: `pending`, `approved`, `rejected`, `partially_issued`, `issued`, `cancelled`. Statuses with no requisitions are left out.

| Field | Type |
|---|---|
| `status` | string |
| `label` | string (e.g. `Pending Approval`, `Partially Issued`) |
| `count` | integer |

```json
[{"status":"pending","label":"Pending Approval","count":3},{"status":"issued","label":"Issued","count":2}]
```

### `expiring` (array, snapshot, uses `limit` and `expiring_days`)

Batches with stock that expire between today and `expiring_days` from now, soonest first. Already-expired batches are not included (see `summary.expired_value`).

| Field | Type | Meaning |
|---|---|---|
| `item` | string | Item name. |
| `item_code` | string | Item code. |
| `batch_number` | string | Batch number (empty string if none). |
| `lot_number` | string \| null | Lot number. |
| `expiry_date` | string | `YYYY-MM-DD`. |
| `days_left` | integer | Days until expiry; `0` means today. |
| `remaining_qty` | integer | Units left in the batch. |
| `unit` | string | Unit of measure. |
| `value` | number | Remaining quantity × unit cost. |

```json
[{"item":"Disposable Gloves","item_code":"INV-5177","batch_number":"BAT-20260726-00002","lot_number":"LOT-20260726-00002","expiry_date":"2026-12-08","days_left":1,"remaining_qty":70,"unit":"Box","value":70087.5}]
```

## Errors

Errors are JSON with a `message`. Send `Accept: application/json` to be safe, although the API answers in JSON either way.

| Status | When | Body |
|---|---|---|
| `404` | Unknown section or path | `{"message": "The route api/v1/reports/nope could not be found."}` |
| `405` | Any method other than `GET`/`HEAD` | `{"message": "..."}` with an `Allow: GET, HEAD` header |
| `422` | Invalid filter | See below |
| `429` | Rate limit exceeded | `{"message": "Too Many Attempts."}` with `Retry-After` |
| `500` | Server error | `{"message": "Server Error"}` |

A `422` lists every invalid field:

```json
{
  "message": "The selected range is invalid. (and 1 more error)",
  "errors": {
    "range": ["The selected range is invalid."],
    "limit": ["The limit field must be between 1 and 100."]
  }
}
```

## Rate limit and caching

- **60 requests per minute per IP address**, counted across both endpoints. Every response from the two endpoints, including `422` and `429`, carries `X-RateLimit-Limit` and `X-RateLimit-Remaining` (`404` and `405` responses don't, because they never reach the limiter). After the limit you get `429` with `Retry-After` (seconds) until the minute resets.
- Fetch several sections in one `/api/v1/reports` call (with `sections[]`) instead of one call per section.
- Successful responses send `Cache-Control: public, max-age=60`, so clients and proxies may reuse a response for up to a minute. Figures can therefore be up to a minute old.

## Conventions

- **Timezone.** Dates and day boundaries use the server's timezone (Asia/Manila, UTC+08:00). `YYYY-MM-DD` values have no time zone; timestamps include the offset.
- **Ties.** In ranked lists, rows with equal values have no guaranteed order.
- **Two kinds of receiving date.** `summary.received` and `movement` count by the date stock entered the ledger; `receiving-by-supplier` counts by the receipt's received date. A backdated delivery can therefore fall into different periods in the two.
- **Versioning.** The path carries the version. Fields may be added within v1; existing fields won't be renamed or removed without a new version.
