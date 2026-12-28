<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyRegistrationRequestResource;
use App\Models\PropertyRegistrationRequests;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * PMSS submits property to register; IMS staff accept or reject it later.
 */
class PropertyRegistrationRequestController extends Controller
{
    private const SOURCE = 'pmss';

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'external_ref' => ['required', 'string', 'max:191'],
            'equipment_type_code' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'property_number_claimed' => ['nullable', 'string', 'max:255'],
            'location_text' => ['nullable', 'string', 'max:255'],
            'custodian_name' => ['nullable', 'string', 'max:255'],
            'inventory_item_id' => ['nullable', 'integer', Rule::in(IctItemController::ictItemIds()->pluck('inventory_item_id'))],
        ]);

        /** @var User $user */
        $user = $request->user();

        $existing = $this->find($data['external_ref']);

        if ($existing === null) {
            try {
                $created = PropertyRegistrationRequests::create([
                    ...$data,
                    'source' => self::SOURCE,
                    'created_by_token_id' => $user->currentAccessToken()->getKey(),
                    'created_by_user_id' => $user->id,
                ]);

                return $this->respond($created, 201);
            } catch (UniqueConstraintViolationException) {
                $existing = $this->find($data['external_ref']);
            }
        }

        // The same reference sent again returns the stored request untouched.
        if ($existing === null || $existing->created_by_user_id !== $user->id) {
            return response()->json(['message' => 'This reference is already used.'], 409);
        }

        return $this->respond($existing, 200);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $found = PropertyRegistrationRequests::query()
            ->where('created_by_user_id', $request->user()?->id)
            ->findOrFail($id);

        return $this->respond($found, 200);
    }

    private function find(string $externalRef): ?PropertyRegistrationRequests
    {
        return PropertyRegistrationRequests::query()
            ->where('source', self::SOURCE)
            ->where('external_ref', $externalRef)
            ->first();
    }

    private function respond(PropertyRegistrationRequests $found, int $status): JsonResponse
    {
        $found->load('line.document');

        return (new PropertyRegistrationRequestResource($found))
            ->response()
            ->setStatusCode($status);
    }
}
