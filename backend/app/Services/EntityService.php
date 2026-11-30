<?php

namespace App\Services;

use App\Exceptions\SyncConflictException;
use App\Models\SyncConflict;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Single write path for every syncable entity. Used by the REST API and by
 * the offline sync push so validation, authorization, conflict handling and
 * side effects are identical online and offline.
 */
class EntityService
{
    private const SYSTEM_COLUMNS = ['version', 'created_at', 'updated_at', 'deleted_at', 'path', 'level', 'recorded_by', 'requested_by', 'booking_no', 'transaction_id'];

    private static array $columns = [];

    public function config(string $entity): array
    {
        $cfg = config("church.entities.$entity");
        if (! $cfg) {
            throw new NotFoundHttpException("Unknown entity [$entity].");
        }

        return $cfg;
    }

    /** @return class-string<Model> */
    public function modelClass(string $entity): string
    {
        return $this->config($entity)['model'];
    }

    public function writableColumns(string $entity): array
    {
        $class = $this->modelClass($entity);
        $table = (new $class)->getTable();

        return self::$columns[$table] ??= array_values(array_diff(Schema::getColumnListing($table), self::SYSTEM_COLUMNS));
    }

    /**
     * Create or update a record.
     *
     * @param  int|null  $baseVersion  version the client last saw (null = blind write / online form)
     * @param  array|null  $changed  fields the client actually edited (used for merges)
     * @return array{status: string, record: array, conflict?: bool}
     */
    public function upsert(User $user, string $entity, ?string $id, array $data, ?int $baseVersion = null,
        ?array $changed = null, ?string $deviceId = null): array
    {
        $cfg = $this->config($entity);
        $class = $cfg['model'];
        $access = $user->access();

        $data = collect($data)->only($this->writableColumns($entity))
            ->map(fn ($v) => $v === '' ? null : $v)->except(['id'])->all();

        try {
            return $this->doUpsert($user, $entity, $cfg, $class, $access, $id, $data, $baseVersion, $changed, $deviceId);
        } catch (SyncConflictException $e) {
            // Logged after the rollback so the audit row survives.
            if ($e->context) {
                SyncConflict::create($e->context + ['user_id' => $user->id, 'device_id' => $deviceId, 'resolution' => 'rejected']);
            }
            throw $e;
        }
    }

    private function doUpsert(User $user, string $entity, array $cfg, string $class, $access, ?string $id, array $data,
        ?int $baseVersion, ?array $changed, ?string $deviceId): array
    {
        return DB::transaction(function () use ($user, $entity, $cfg, $class, $access, $id, $data, $baseVersion, $changed, $deviceId) {
            /** @var Model|null $record */
            $record = $id ? $class::withTrashed()->lockForUpdate()->find($id) : null;
            $merged = false;

            if ($record) {
                if ($record->trashed()) {
                    throw new SyncConflictException($this->present($record), 'This record was deleted on the server.');
                }
                if (! $access->canWrite($record)) {
                    throw new AuthorizationException("You may not modify this $entity record.");
                }

                if ($baseVersion !== null && $baseVersion < $record->version) {
                    $serverData = $this->present($record);
                    if ($cfg['strict'] ?? false) {
                        throw new SyncConflictException($serverData,
                            'This financial record was changed elsewhere while you were offline. Review the latest version and re-apply your change.',
                            ['entity' => $entity, 'record_id' => $record->getKey(), 'client_base_version' => $baseVersion,
                                'server_version' => $record->version, 'client_data' => $data, 'server_data' => $serverData]);
                    }
                    // Field-level merge: only the fields this client edited win.
                    if ($changed !== null) {
                        $data = array_intersect_key($data, array_flip($changed));
                    }
                    $this->logConflict($user, $deviceId, $entity, $record, $baseVersion, $data, 'merged');
                    $merged = true;
                }
            } else {
                $record = new $class;
                if ($id) {
                    $record->id = $id;
                }
                if ($entity === 'bookings') {
                    $record->requested_by = $user->id;
                }
                if ($entity === 'transactions') {
                    $record->recorded_by = $user->id; // audit: who entered it (also when created offline)
                }
            }

            $record->fill($data);
            $record->resolveUnitId();

            $validator = Validator::make(
                array_merge($record->attributesToArray(), $data, ['unit_id' => $record->unit_id]),
                $class::rules($record->exists ? $record : null)
            );
            $validator->validate();

            if (! $access->canWrite($record)) {
                throw new AuthorizationException("You may not save this $entity record here.");
            }

            if ($errors = $record->validateBusinessRules()) {
                throw ValidationException::withMessages($errors);
            }

            $record->save();

            return ['status' => $merged ? 'merged' : 'applied', 'record' => $this->present($record->fresh())];
        });
    }

    public function delete(User $user, string $entity, string $id, ?int $baseVersion = null): array
    {
        $cfg = $this->config($entity);
        $class = $cfg['model'];

        return DB::transaction(function () use ($user, $entity, $cfg, $class, $id, $baseVersion) {
            $record = $class::withTrashed()->find($id);
            if (! $record || $record->trashed()) {
                return ['status' => 'applied', 'record' => ['id' => $id, '_deleted' => true]];
            }
            if (! $user->access()->canWrite($record)) {
                throw new AuthorizationException("You may not delete this $entity record.");
            }
            if (($cfg['strict'] ?? false) && $baseVersion !== null && $baseVersion < $record->version) {
                throw new SyncConflictException($this->present($record), 'This record changed on the server; deletion was not applied.');
            }
            $record->delete();

            return ['status' => 'applied', 'record' => ['id' => $id, '_deleted' => true]];
        });
    }

    public function present(Model $record): array
    {
        return $record->toSyncArray();
    }

    private function logConflict(User $user, ?string $deviceId, string $entity, Model $record, int $baseVersion, array $clientData, string $resolution): void
    {
        SyncConflict::create([
            'user_id' => $user->id,
            'device_id' => $deviceId,
            'entity' => $entity,
            'record_id' => $record->getKey(),
            'resolution' => $resolution,
            'client_base_version' => $baseVersion,
            'server_version' => $record->version,
            'client_data' => $clientData,
            'server_data' => $this->present($record),
        ]);
    }
}
