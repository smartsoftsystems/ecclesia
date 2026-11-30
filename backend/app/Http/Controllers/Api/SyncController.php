<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UnitLevel;
use App\Services\SyncService;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(private SyncService $sync) {}

    public function pull(Request $request)
    {
        $request->validate(['cursor' => 'nullable|integer|min:0', 'limit' => 'nullable|integer|min:1|max:2000']);

        return $this->sync->pull($request->user(), (int) $request->query('cursor', 0), (int) $request->query('limit', 500));
    }

    public function push(Request $request)
    {
        $data = $request->validate([
            'device_id' => 'nullable|string|max:100',
            'mutations' => 'present|array|max:500',
            'mutations.*.id' => 'required|uuid',
            'mutations.*.entity' => 'required|string',
            'mutations.*.op' => 'required|in:upsert,delete',
            'mutations.*.record_id' => 'required|uuid',
            'mutations.*.data' => 'nullable|array',
            'mutations.*.base_version' => 'nullable|integer',
            'mutations.*.changed' => 'nullable|array',
        ]);

        return $this->sync->push($request->user(), $data['device_id'] ?? null, $request->input('mutations', []));
    }

    /** Static configuration the client caches for offline use. */
    public function meta()
    {
        return [
            'levels' => UnitLevel::orderBy('rank')->get(['rank', 'key', 'label']),
            'roles' => collect(config('church.roles'))->map(fn ($r, $k) => ['key' => $k, 'label' => $r['label']])->values(),
            'official_roles' => config('church.official_roles'),
            'entities' => collect(config('church.entities'))->map(fn ($e) => [
                'module' => $e['module'], 'broadcast' => $e['broadcast'] ?? false, 'strict' => $e['strict'] ?? false,
            ]),
            'currency' => config('church.currency'),
        ];
    }
}
