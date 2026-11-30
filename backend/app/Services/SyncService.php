<?php

namespace App\Services;

use App\Exceptions\SyncConflictException;
use App\Models\SyncChange;
use App\Models\SyncMutation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Offline sync protocol.
 *
 * PULL  GET  /api/sync/pull?cursor=N
 *   Reads the append-only sync_changes feed after cursor N, filtered to what
 *   the user may see, collapses multiple changes per record and returns the
 *   latest state of each record (or a tombstone). The client stores the new
 *   cursor and repeats while has_more is true.
 *
 * PUSH  POST /api/sync/push   {device_id, mutations: [...]}
 *   Each mutation = {id, entity, op: upsert|delete, record_id, data,
 *   base_version, changed}. Mutations are idempotent by id, applied in order,
 *   each in its own DB transaction. Result per mutation:
 *     applied   - saved as sent
 *     merged    - concurrent edit; client's changed fields were applied
 *     conflict  - strict (financial) record changed on server; rejected
 *     invalid   - validation failed (errors returned)
 *     forbidden - user lacks permission
 */
class SyncService
{
    public function __construct(private EntityService $entities) {}

    public function pull(User $user, int $cursor, int $limit = 500): array
    {
        $access = $user->access();
        $ceiling = (int) SyncChange::max('id');

        $query = SyncChange::query()->where('id', '>', $cursor)->where('id', '<=', $ceiling);
        $access->constrainChanges($query);
        $rows = $query->orderBy('id')->limit($limit + 1)->get(['id', 'entity', 'record_id', 'deleted']);

        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $nextCursor = $hasMore ? (int) $rows->last()->id : $ceiling;

        $changes = [];
        $deleted = [];
        foreach ($rows->groupBy('entity') as $entity => $entityRows) {
            if (! config("church.entities.$entity")) {
                continue;
            }
            $class = $this->entities->modelClass($entity);
            $ids = $entityRows->pluck('record_id')->unique()->values();
            $records = $class::withTrashed()->whereIn('id', $ids)->get()->keyBy('id');

            foreach ($ids as $id) {
                $record = $records->get($id);
                if (! $record || $record->trashed()) {
                    $deleted[$entity][] = $id;
                } else {
                    $changes[$entity][] = $this->entities->present($record);
                }
            }
        }

        return [
            'cursor' => $nextCursor,
            'has_more' => $hasMore,
            'changes' => (object) $changes,
            'deleted' => (object) $deleted,
            'access_hash' => $this->accessHash($user),
            'server_time' => now()->toIso8601String(),
        ];
    }

    public function push(User $user, ?string $deviceId, array $mutations): array
    {
        $results = [];
        foreach ($mutations as $m) {
            $results[] = $this->applyOne($user, $deviceId, $m);
        }

        return ['results' => $results, 'server_time' => now()->toIso8601String()];
    }

    private function applyOne(User $user, ?string $deviceId, array $m): array
    {
        $mutationId = $m['id'] ?? null;
        $entity = $m['entity'] ?? '';
        $recordId = $m['record_id'] ?? ($m['data']['id'] ?? null);
        $base = ['id' => $mutationId, 'entity' => $entity, 'record_id' => $recordId];

        if (! $mutationId || ! $recordId || ! config("church.entities.$entity")) {
            return $base + ['status' => 'invalid', 'errors' => ['mutation' => ['Malformed mutation.']]];
        }

        if ($done = SyncMutation::where('id', $mutationId)->where('user_id', $user->id)->first()) {
            return $done->response; // idempotent replay
        }

        try {
            $outcome = ($m['op'] ?? 'upsert') === 'delete'
                ? $this->entities->delete($user, $entity, $recordId, $m['base_version'] ?? null)
                : $this->entities->upsert($user, $entity, $recordId, $m['data'] ?? [],
                    isset($m['base_version']) ? (int) $m['base_version'] : null, $m['changed'] ?? null, $deviceId);
            $result = $base + $outcome;
        } catch (SyncConflictException $e) {
            $result = $base + ['status' => 'conflict', 'message' => $e->getMessage(), 'record' => $e->serverRecord];
        } catch (ValidationException $e) {
            $result = $base + ['status' => 'invalid', 'errors' => $e->errors()];
        } catch (AuthorizationException $e) {
            $result = $base + ['status' => 'forbidden', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);

            // Transient server error: do not record, so the client retries.
            return $base + ['status' => 'error', 'message' => 'Server error, will retry.'];
        }

        SyncMutation::create([
            'id' => $mutationId, 'user_id' => $user->id, 'device_id' => $deviceId,
            'entity' => $entity, 'record_id' => $recordId, 'status' => $result['status'], 'response' => $result,
        ]);

        return $result;
    }

    /** Changes when the user's roles/offices change, telling clients to re-sync from scratch. */
    public function accessHash(User $user): string
    {
        $a = $user->access()->toArray();

        return substr(sha1(json_encode([$a['is_super_admin'], array_map(fn ($x) => [$x['unit_id'], $x['role']], $a['assignments']), array_keys($a['official_refs'])])), 0, 16);
    }
}
