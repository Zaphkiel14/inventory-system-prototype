<?php

namespace App\Models;

use App\Enums\RegistrationRequestStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\PropertyRegistrationRequestsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A PMSS request to register existing property. A reviewer turns it into a
 * draft ICS/PAR line (accepted) or rejects it with a reason. Never moves stock.
 *
 * @property int $id
 * @property string $source
 * @property string $external_ref
 * @property string $equipment_type_code
 * @property string $description
 * @property string|null $brand
 * @property string|null $model
 * @property string|null $serial_number
 * @property string|null $property_number_claimed
 * @property string|null $location_text
 * @property string|null $custodian_name
 * @property int|null $inventory_item_id
 * @property RegistrationRequestStatus $status
 * @property int|null $property_document_line_id
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $reason
 * @property int|null $created_by_token_id
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PropertyRegistrationRequests extends Model
{
    use Auditable;

    /** @use HasFactory<PropertyRegistrationRequestsFactory> */
    use HasFactory;

    protected $table = 'property_registration_requests';

    /** @var array<string, mixed> */
    protected $attributes = [
        'source' => 'pmss',
        'status' => 'pending',
    ];

    /** Only what the API accepts; review fields are set by the server. */
    protected $fillable = [
        'source',
        'external_ref',
        'equipment_type_code',
        'description',
        'brand',
        'model',
        'serial_number',
        'property_number_claimed',
        'location_text',
        'custodian_name',
        'inventory_item_id',
        'created_by_token_id',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RegistrationRequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === RegistrationRequestStatus::Pending;
    }

    /**
     * @return BelongsTo<InventoryItems, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItems::class, 'inventory_item_id');
    }

    /**
     * @return BelongsTo<PropertyDocumentLines, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(PropertyDocumentLines::class, 'property_document_line_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
