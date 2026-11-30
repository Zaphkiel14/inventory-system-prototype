<?php

namespace App\Console\Commands;

use App\Enums\PropertyDocumentType;
use App\Models\IssuedPropertyUnits;
use App\Models\StockIssuances;
use App\Services\Property\PropertyDocumentDrafter;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * One-off backfill: drafts ICS/PAR documents for every issuance whose
 * property units were released without them (before release drafted them
 * automatically). Reuses the idempotent drafter, so running it twice is safe.
 * Never moves stock.
 */
class DraftPendingPropertyDocuments extends Command
{
    /**
     * @var string
     */
    protected $signature = 'property:draft-pending';

    /**
     * @var string
     */
    protected $description = 'Draft ICS/PAR documents for issued property units that are not on any document yet';

    public function handle(PropertyDocumentDrafter $drafter): int
    {
        $issuances = StockIssuances::query()
            ->whereHas('stockIssuanceItems.batches.issuedPropertyUnits', fn (Builder $query) => $query->withoutDocument())
            ->with('requisition')
            ->orderBy('id')
            ->get();

        if ($issuances->isEmpty()) {
            $this->info('Nothing to draft: every issued property unit is already on an ICS or PAR.');

            return self::SUCCESS;
        }

        $totalUnits = 0;

        foreach ($issuances as $issuance) {
            $units = IssuedPropertyUnits::query()->forIssuance($issuance->id)->withoutDocument()->count();
            $drafts = $drafter->forIssuance($issuance);

            $ics = $drafts->where('type', PropertyDocumentType::Ics)->count();
            $par = $drafts->where('type', PropertyDocumentType::Par)->count();
            $totalUnits += $units;

            $this->line(sprintf(
                '%s: %d %s drafted (%d ICS, %d PAR).',
                $issuance->issuance_number,
                $units,
                str('unit')->plural($units),
                $ics,
                $par,
            ));
        }

        $this->info(sprintf(
            'Drafted %d %s across %d %s.',
            $totalUnits,
            str('unit')->plural($totalUnits),
            $issuances->count(),
            str('issuance')->plural($issuances->count()),
        ));

        return self::SUCCESS;
    }
}
