## Items and batches

An **item** is a kind of thing you stock, such as "Paracetamol 500 mg Tablet". A **batch** is one delivered quantity of it, with its own lot number, location, cost and expiry. An item's stock is the total of its batches.

## Which batch goes out first

- **FEFO** (first expiry, first out): for items that expire, the batch that expires soonest goes first.
- **FIFO** (first in, first out): for everything else, the oldest batch goes first.
- Expired batches are never released.

## Usable, committed and free

- **Usable** is unexpired stock on hand.
- **Committed** is approved for a request but not yet released.
- **Free** is usable minus committed.

## What moves stock

Only receiving, releasing and adjusting move stock. Approving a request sets stock aside but doesn't move it. Each movement writes one entry in the ledger.

## Permanent records

Adjustments, the audit log and tag prints can never be edited or deleted. Finalized ICS and PAR documents can only be corrected with a reason.
