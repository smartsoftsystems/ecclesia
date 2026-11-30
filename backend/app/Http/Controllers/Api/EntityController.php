<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EntityService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Generic REST endpoints for every registered entity:
 *   GET    /api/entities/{entity}?unit_id=&q=&filter[field]=&per_page=
 *   GET    /api/entities/{entity}/{id}
 *   POST   /api/entities/{entity}
 *   PUT    /api/entities/{entity}/{id}   (send `version` for optimistic locking)
 *   DELETE /api/entities/{entity}/{id}
 */
class EntityController extends Controller
{
    private const SEARCHABLE = ['name', 'title', 'first_name', 'last_name', 'requester_name', 'description', 'celebration', 'member_no', 'phone'];

    public function __construct(private EntityService $service) {}

    public function index(Request $request, string $entity)
    {
        $cfg = $this->service->config($entity);
        $class = $cfg['model'];
        $access = $request->user()->access();
        $columns = $this->service->writableColumns($entity);

        $query = $class::query();
        if (! $access->isSuperAdmin()) {
            $units = $access->unitsWith($cfg['module'].'.read');
            if ($cfg['broadcast'] ?? false) {
                $units = array_merge($units, $access->visibleUnitIds());
            }
            if ($cfg['public'] ?? false) {
                $units = array_merge($units, $access->visibleUnitIds());
            }
            $query->where(function ($q) use ($units, $cfg, $entity, $request) {
                $q->whereIn('unit_id', array_unique($units));
                if ($cfg['broadcast'] ?? false) {
                    $q->orWhereNull('unit_id');
                }
                if ($entity === 'bookings') {
                    $q->orWhere('requested_by', $request->user()->id);
                }
            });
        }

        if ($unit = $request->query('unit_id')) {
            $query->where('unit_id', $unit);
        }
        foreach ((array) $request->query('filter', []) as $field => $value) {
            if (in_array($field, $columns, true)) {
                $query->where($field, $value);
            }
        }
        if ($term = $request->query('q')) {
            $fields = array_intersect(self::SEARCHABLE, $columns);
            $query->where(function ($q) use ($fields, $term) {
                foreach ($fields as $f) {
                    $q->orWhere($f, 'like', "%$term%");
                }
            });
        }
        $sort = $request->query('sort', in_array('name', $columns, true) ? 'name' : 'created_at');
        $dir = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $sort = ltrim($sort, '-');
        if (in_array($sort, array_merge($columns, ['created_at', 'updated_at']), true)) {
            $query->orderBy($sort, $dir);
        }

        return $query->paginate(min((int) $request->query('per_page', 50), 500));
    }

    public function show(Request $request, string $entity, string $id)
    {
        $record = $this->service->modelClass($entity)::findOrFail($id);
        if (! $request->user()->access()->canRead($record)) {
            throw new AuthorizationException;
        }

        return $this->service->present($record);
    }

    public function store(Request $request, string $entity)
    {
        $result = $this->service->upsert($request->user(), $entity, $request->input('id'), $request->all());

        return response()->json($result['record'], 201);
    }

    public function update(Request $request, string $entity, string $id)
    {
        $this->service->modelClass($entity)::findOrFail($id);
        $version = $request->has('version') ? (int) $request->input('version') : null;
        $result = $this->service->upsert($request->user(), $entity, $id, $request->all(), $version, $request->input('_changed'));

        return $result['record'];
    }

    public function destroy(Request $request, string $entity, string $id)
    {
        $this->service->modelClass($entity)::findOrFail($id);
        $this->service->delete($request->user(), $entity, $id);

        return response()->noContent();
    }
}
