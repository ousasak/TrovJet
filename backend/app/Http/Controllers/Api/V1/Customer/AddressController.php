<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\Customer\CustomerAddressResource;
use App\Models\Auth\User;
use App\Models\Customer\CustomerAddress;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $addresses = CustomerAddress::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        return ApiResponse::success(
            data: CustomerAddressResource::collection($addresses)->resolve($request),
            message: 'Customer addresses loaded',
        );
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $normalized = $this->normalizeInput($request);
        $validated = validator($normalized, [
            'label' => ['required', Rule::in(['Home', 'Work', 'Other'])],
            'recipient_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'min:6', 'max:32'],
            'province' => ['required', 'string', 'min:2', 'max:100'],
            'city' => ['required', 'string', 'min:2', 'max:100'],
            'district' => ['required', 'string', 'min:2', 'max:100'],
            'commune' => ['nullable', 'string', 'max:100'],
            'street' => ['required', 'string', 'min:1', 'max:180'],
            'house_number' => ['nullable', 'string', 'max:60'],
            'additional_info' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['sometimes', 'boolean'],
        ])->validate();

        $address = DB::transaction(function () use ($user, $validated): CustomerAddress {
            $hasExisting = CustomerAddress::query()->where('user_id', $user->id)->exists();
            $makeDefault = ! $hasExisting || (bool) ($validated['is_default'] ?? false);

            if ($makeDefault) {
                CustomerAddress::query()
                    ->where('user_id', $user->id)
                    ->update(['is_default' => false]);
            }

            return CustomerAddress::query()->create([
                'user_id' => $user->id,
                'label' => $validated['label'],
                'recipient_name' => trim((string) $validated['recipient_name']),
                'phone' => trim((string) $validated['phone']),
                'province' => trim((string) $validated['province']),
                'city' => trim((string) $validated['city']),
                'district' => trim((string) $validated['district']),
                'commune' => trim((string) ($validated['commune'] ?? '')),
                'street' => trim((string) $validated['street']),
                'house_number' => trim((string) ($validated['house_number'] ?? '')),
                'additional_info' => isset($validated['additional_info']) && $validated['additional_info'] !== ''
                    ? trim((string) $validated['additional_info'])
                    : null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'is_default' => $makeDefault,
            ]);
        });

        return ApiResponse::success(
            data: (new CustomerAddressResource($address))->resolve($request),
            message: 'Address saved',
            status: 201,
        );
    }

    public function update(Request $request, CustomerAddress $customerAddress): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($customerAddress->user_id !== $user->id) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $normalized = $this->normalizeInput($request, partial: true);
        $validated = validator($normalized, [
            'label' => ['sometimes', Rule::in(['Home', 'Work', 'Other'])],
            'recipient_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'string', 'min:6', 'max:32'],
            'province' => ['sometimes', 'string', 'min:2', 'max:100'],
            'city' => ['sometimes', 'string', 'min:2', 'max:100'],
            'district' => ['sometimes', 'string', 'min:2', 'max:100'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:100'],
            'street' => ['sometimes', 'string', 'min:1', 'max:180'],
            'house_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'additional_info' => ['sometimes', 'nullable', 'string', 'max:255'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['sometimes', 'boolean'],
        ])->validate();

        DB::transaction(function () use ($user, $customerAddress, $validated): void {
            if (! empty($validated['is_default'])) {
                CustomerAddress::query()
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $customerAddress->id)
                    ->update(['is_default' => false]);
            }

            $updates = [];
            foreach (['label', 'recipient_name', 'phone', 'province', 'city', 'district', 'street', 'latitude', 'longitude', 'is_default'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $updates[$field] = is_string($validated[$field]) ? trim($validated[$field]) : $validated[$field];
                }
            }
            if (array_key_exists('commune', $validated)) {
                $updates['commune'] = trim((string) ($validated['commune'] ?? ''));
            }
            if (array_key_exists('house_number', $validated)) {
                $updates['house_number'] = trim((string) ($validated['house_number'] ?? ''));
            }
            if (array_key_exists('additional_info', $validated)) {
                $val = trim((string) ($validated['additional_info'] ?? ''));
                $updates['additional_info'] = $val === '' ? null : $val;
            }

            if ($updates !== []) {
                $customerAddress->update($updates);
            }
        });

        $customerAddress->refresh();

        return ApiResponse::success(
            data: (new CustomerAddressResource($customerAddress))->resolve($request),
            message: 'Address updated',
        );
    }

    public function destroy(Request $request, CustomerAddress $customerAddress): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($customerAddress->user_id !== $user->id) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        DB::transaction(function () use ($user, $customerAddress): void {
            $wasDefault = (bool) $customerAddress->is_default;
            $customerAddress->delete();

            if ($wasDefault) {
                $fallback = CustomerAddress::query()
                    ->where('user_id', $user->id)
                    ->orderByDesc('id')
                    ->first();

                if ($fallback !== null) {
                    $fallback->update(['is_default' => true]);
                }
            }
        });

        return ApiResponse::success(data: null, message: 'Address deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeInput(Request $request, bool $partial = false): array
    {
        $map = [
            'label' => ['label'],
            'recipient_name' => ['recipientName', 'recipient_name'],
            'phone' => ['phone'],
            'province' => ['province'],
            'city' => ['city'],
            'district' => ['district'],
            'commune' => ['commune'],
            'street' => ['street'],
            'house_number' => ['houseNumber', 'house_number'],
            'additional_info' => ['additionalInfo', 'additional_info'],
            'latitude' => ['latitude'],
            'longitude' => ['longitude'],
            'is_default' => ['isDefault', 'is_default'],
        ];

        $out = [];
        foreach ($map as $target => $sources) {
            foreach ($sources as $source) {
                if ($request->has($source)) {
                    $out[$target] = $request->input($source);
                    break;
                }
            }
            if (! $partial && ! array_key_exists($target, $out) && in_array($target, ['label', 'province', 'commune', 'house_number'], true)) {
                $out[$target] = match ($target) {
                    'label' => 'Home',
                    'province' => 'Phnom Penh',
                    default => '',
                };
            }
        }

        return $out;
    }
}
