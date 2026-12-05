<?php

namespace App\Http\Controllers\Api\Planner;

use App\Http\Controllers\Controller;
use App\Models\StorageDevice;
use App\Support\StorageDevices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Chakra Planner reports the drives plugged into the computer it runs on:
 * health facts, free space and the footage folders on each. Any signed-in
 * teammate's app may report -- it is passive, and the portal judges health.
 * Documented in docs/chakra-planner/API.md, "Storage devices".
 */
class PlannerStorageController extends Controller
{
    /** What the portal already knows, so the app can show names it was given. */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => StorageDevice::query()->orderBy('name')->get()->map(fn (StorageDevice $d) => [
                'id' => $d->id, 'serial' => $d->serial, 'name' => $d->name, 'kind' => $d->kind,
                'health' => $d->health, 'status' => $d->status,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'computer' => ['nullable', 'string', 'max:120'],
            'devices' => ['required', 'array', 'min:1', 'max:40'],
            'devices.*.serial' => ['required', 'string', 'max:128'],
            'devices.*.name' => ['nullable', 'string', 'max:120'],
            'devices.*.model' => ['nullable', 'string', 'max:190'],
            'devices.*.kind' => ['nullable', Rule::in(array_keys(StorageDevice::KINDS))],
            'devices.*.capacity_bytes' => ['nullable', 'integer', 'min:0'],
            'devices.*.free_bytes' => ['nullable', 'integer', 'min:0'],
            'devices.*.smart' => ['nullable', 'array'],
            'devices.*.smart.passed' => ['nullable', 'boolean'],
            'devices.*.smart.health_percent' => ['nullable', 'integer', 'between:0,100'],
            'devices.*.smart.temperature_c' => ['nullable', 'integer', 'between:-40,150'],
            'devices.*.smart.power_on_hours' => ['nullable', 'integer', 'min:0'],
            'devices.*.smart.reallocated_sectors' => ['nullable', 'integer', 'min:0'],
            'devices.*.smart.pending_sectors' => ['nullable', 'integer', 'min:0'],
            'devices.*.folders' => ['nullable', 'array', 'max:2000'],
            'devices.*.folders.*.path' => ['required', 'string', 'max:1000'],
            'devices.*.folders.*.size_bytes' => ['nullable', 'integer', 'min:0'],
            'devices.*.folders.*.files_count' => ['nullable', 'integer', 'min:0'],
        ]);

        $saved = collect($data['devices'])->map(function (array $d) use ($request, $data) {
            $device = StorageDevices::record($d, $request->user(), 'planner', $data['computer'] ?? null);

            return [
                'id' => $device->id, 'serial' => $device->serial, 'name' => $device->name,
                'health' => $device->health, 'problem' => StorageDevices::problem($device),
                'folders_matched' => $device->folders()->whereNotNull('client_id')->count(),
            ];
        });

        return response()->json(['data' => $saved->values()]);
    }
}
