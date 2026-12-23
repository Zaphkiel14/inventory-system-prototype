<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PropertyDocumentStatus;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Finalized ICS/PAR lines of ICT items, for the PMSS equipment list. A line's
 * updated_at is the later of the line's and its document's, so a status change
 * on the document shows up as an update.
 */
class IctPropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'updated_since' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $latest = DB::connection()->getDriverName() === 'sqlite'
            ? 'MAX(property_document_lines.updated_at, property_documents.updated_at)'
            : 'GREATEST(property_document_lines.updated_at, property_documents.updated_at)';

        $query = DB::table('property_document_lines')
            ->join('property_documents', 'property_documents.id', '=', 'property_document_lines.property_document_id')
            ->where('property_documents.status', '!=', PropertyDocumentStatus::Draft->value)
            ->whereIn('property_document_lines.inventory_item_id', IctItemController::ictItemIds())
            ->select([
                'property_document_lines.id',
                'property_document_lines.inventory_item_id',
                'property_document_lines.item_name',
                'property_document_lines.property_number',
                'property_document_lines.serial_number',
                'property_document_lines.brand',
                'property_document_lines.model',
                'property_document_lines.date_acquired',
                'property_documents.id as document_id',
                'property_documents.document_number',
                'property_documents.type as document_type',
                'property_documents.status as document_status',
                'property_documents.to_name',
                'property_documents.to_position',
                'property_documents.location',
                'property_documents.location_detail',
                DB::raw("{$latest} as latest_updated_at"),
            ]);

        if (filled($data['updated_since'] ?? null)) {
            // Inclusive, so a row changed in the same second as the last sync is never missed.
            $since = CarbonImmutable::parse($data['updated_since'])->setTimezone(config('app.timezone'));
            $query->whereRaw("{$latest} >= ?", [$since->format('Y-m-d H:i:s')]);
        }

        $page = $query
            ->orderByRaw("{$latest}")
            ->orderBy('property_document_lines.id')
            ->paginate((int) ($data['per_page'] ?? 100))
            ->withQueryString();

        $page->through(fn (stdClass $row): array => [
            'id' => (int) $row->id,
            'inventory_item_id' => (int) $row->inventory_item_id,
            'item_name' => $row->item_name,
            'property_number' => $row->property_number,
            'serial_number' => $row->serial_number,
            'brand' => $row->brand,
            'model' => $row->model,
            'date_acquired' => $row->date_acquired === null ? null : CarbonImmutable::parse($row->date_acquired)->toDateString(),
            'document_id' => (int) $row->document_id,
            'document_number' => $row->document_number,
            'document_type' => $row->document_type,
            'document_status' => $row->document_status,
            'to_name' => $row->to_name,
            'to_position' => $row->to_position,
            'location' => $row->location,
            'location_detail' => $row->location_detail,
            'updated_at' => CarbonImmutable::parse($row->latest_updated_at, config('app.timezone'))->toIso8601String(),
        ]);

        return response()->json($page);
    }
}
