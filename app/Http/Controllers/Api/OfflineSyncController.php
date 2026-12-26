<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CdeProject;
use App\Models\CrewAttendance;
use App\Models\DailySiteDiary;
use App\Models\SafetyIncident;
use App\Models\User;
use App\Rules\AssignableOnProject;
use App\Services\ProjectResponsibilityMatrix;
use App\Support\RecordNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Handles sync of offline-collected data from field workers.
 * Accepts individual records and creates them in the database.
 */
class OfflineSyncController extends Controller
{
    /**
     * Return list of workers for offline attendance dropdown cache.
     */
    public function workers(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([], 401);
        }

        $workers = User::memberOf($user->company_id)
            ->where('is_active', true)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json($workers);
    }

    /**
     * Map of URL resource slugs to Eloquent model classes.
     * Restricted to field/operational resources safe for offline sync.
     */
    private const RESOURCE_MAP = [
        'tasks' => \App\Models\Task::class,
        'work-orders' => \App\Models\WorkOrder::class,
        'daily-site-diaries' => \App\Models\DailySiteDiary::class,
        'crew-attendances' => \App\Models\CrewAttendance::class,
        'safety-incidents' => \App\Models\SafetyIncident::class,
        'snag-items' => \App\Models\SnagItem::class,
    ];

    private const NUMBERED = [
        'safety-incidents' => ['incident_number', 'INC-'],
        'snag-items' => ['snag_number', 'SNG-'],
    ];

    /** The permission group (see ModulePermissions) that covers each resource. */
    private const RESOURCE_MODULES = [
        'tasks' => 'tasks',
        'work-orders' => 'work_orders',
        'daily-site-diaries' => 'field_logs',
        'crew-attendances' => 'crew',
        'safety-incidents' => 'safety',
        'snag-items' => 'quality',
    ];

    private const IDEMPOTENCY_TTL_HOURS = 24;

    private function extractIdempotencyKey(Request $request): ?string
    {
        $key = $request->header('X-Idempotency-Key')
            ?? $request->input('idempotency_key')
            ?? $request->input('client_id')
            ?? data_get($request->input('data'), 'idempotency_key')
            ?? data_get($request->input('data'), 'client_id');

        if (! is_string($key) && ! is_int($key)) {
            return null;
        }

        $key = trim((string) $key);

        return $key !== '' ? mb_substr($key, 0, 128) : null;
    }

    private function idempotencyCacheKey(int $userId, string $resource, string $idempotencyKey): string
    {
        return sprintf('offline_sync:idempotency:%d:%s:%s', $userId, $resource, hash('sha256', $idempotencyKey));
    }

    /**
     * Deduplicate flaky field retries using a 24h cache-backed idempotency key
     * scoped per authenticated user and resource.
     */
    private function withIdempotency(Request $request, User $user, string $resource, callable $callback): JsonResponse
    {
        $idempotencyKey = $this->extractIdempotencyKey($request);
        if ($idempotencyKey === null) {
            return $callback();
        }

        $cacheKey = $this->idempotencyCacheKey((int) $user->id, $resource, $idempotencyKey);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && array_key_exists('body', $cached) && isset($cached['status'])) {
            return response()
                ->json($cached['body'], (int) $cached['status'])
                ->header('X-Idempotency-Replayed', 'true');
        }

        /** @var JsonResponse $response */
        $response = $callback();

        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            Cache::put($cacheKey, [
                'status' => $response->getStatusCode(),
                'body' => json_decode($response->getContent(), true),
            ], now()->addHours(self::IDEMPOTENCY_TTL_HOURS));
        }

        return $response;
    }

    /**
     * The only fields each resource accepts from an offline device. Anything
     * else is dropped, so sign-offs (approved, verified, investigated, permit
     * to work), costs and baselines can only change through their own screens.
     */
    private function genericRules(string $resource, int $companyId, bool $creating): array
    {
        $project = Rule::exists('cde_projects', 'id')->where('company_id', $companyId);
        $member = $this->companyMember($companyId);
        $own = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->where('company_id', $companyId)];
        $need = $creating ? 'required' : 'sometimes|required';
        $needs = fn (...$rules) => [...explode('|', $need), ...$rules];
        $text = 'nullable|string|max:10000';
        $short = 'nullable|string|max:255';
        $number = 'nullable|numeric|min:0';

        return match ($resource) {
            'tasks' => [
                'cde_project_id' => ['nullable', 'integer', $project],
                'work_order_id' => $own('work_orders'), 'parent_id' => $own('tasks'),
                'title' => $needs('string', 'max:255'), 'description' => $text, 'notes' => $text,
                'type' => $short, 'priority' => 'nullable|in:low,medium,high,urgent',
                'status' => 'nullable|in:to_do,in_progress,review,done,blocked,cancelled',
                'start_date' => 'nullable|date', 'due_date' => 'nullable|date',
                'actual_start' => 'nullable|date', 'actual_finish' => 'nullable|date',
                'estimated_hours' => $number, 'actual_hours' => $number,
                'progress_percent' => 'nullable|numeric|between:0,100',
                'assigned_to' => ['nullable', 'integer', $member],
                'chainage_from' => $short, 'chainage_to' => $short, 'road_layer' => $short,
            ],
            'work-orders' => [
                'cde_project_id' => ['nullable', 'integer', $project],
                'title' => $needs('string', 'max:255'), 'description' => $text, 'notes' => $text,
                'work_order_type_id' => $own('work_order_types'), 'client_id' => $own('clients'), 'asset_id' => $own('assets'),
                'priority' => 'nullable|in:low,medium,high,urgent',
                // Approval happens on the work order itself.
                'status' => 'nullable|in:pending,in_progress,on_hold,completed',
                'assigned_to' => ['nullable', 'integer', $member],
                'due_date' => 'nullable|date', 'preferred_date' => 'nullable|date',
                'preferred_time' => $short, 'preferred_notes' => $text,
                'started_at' => 'nullable|date', 'completed_at' => 'nullable|date',
            ],
            'daily-site-diaries' => [
                'cde_project_id' => $needs('integer', $project), 'diary_date' => $needs('date'),
                'weather' => $short, 'temperature' => 'nullable|numeric',
                'workers_on_site' => 'nullable|integer|min:0', 'subcontractor_workers' => 'nullable|integer|min:0',
                'equipment_on_site' => 'nullable|integer|min:0',
                'work_performed' => $text, 'work_planned_tomorrow' => $text, 'delays' => $text,
                'safety_observations' => $text, 'quality_observations' => $text, 'visitor_log' => $text, 'deliveries' => $text,
                'environmental_notes' => $text, 'traffic_management_notes' => $text,
                'humidity_percent' => 'nullable|numeric|between:0,100', 'wind_speed_kmh' => $number, 'wind_direction' => $short,
                'chainage_from' => $short, 'chainage_to' => $short, 'road_layer' => $short,
                'layer_thickness_mm' => $number, 'material_source' => $short, 'truck_loads' => 'nullable|integer|min:0',
            ],
            'crew-attendances' => [
                'user_id' => $needs('integer', $member), 'cde_project_id' => ['nullable', 'integer', $project],
                'attendance_date' => $needs('date'), 'clock_in' => $short, 'clock_out' => $short,
                'hours_worked' => $number, 'overtime_hours' => $number, 'status' => 'nullable|string|max:20',
                'site_location' => $short, 'notes' => $text,
            ],
            'safety-incidents' => [
                'cde_project_id' => ['nullable', 'integer', $project],
                'title' => $needs('string', 'max:255'), 'description' => $text,
                'type' => 'nullable|string|max:50', 'severity' => 'nullable|string|max:20',
                'status' => 'nullable|in:reported,investigating',
                'location' => $short, 'incident_date' => 'nullable|date',
                'ppe_requirements' => $text, 'incident_chainage' => $short,
            ],
            'snag-items' => [
                'cde_project_id' => $needs('integer', $project),
                'title' => $needs('string', 'max:255'), 'description' => $text,
                'category' => $short, 'severity' => 'nullable|string|max:20',
                // Verified and closed are signed off on the snag itself.
                'status' => 'nullable|in:open,in_progress,resolved',
                'location' => $short, 'trade' => $short, 'due_date' => 'nullable|date',
                'assigned_to' => ['nullable', 'integer', $member],
                'punch_category' => $short, 'discipline' => $short, 'chainage' => $short, 'road_side' => $short,
                'defect_length_m' => $number, 'defect_width_m' => $number, 'defect_depth_mm' => $number,
            ],
        };
    }

    /** The chosen person must belong to the same company. */
    /** Company permission for the module, plus the project's own rules when the record belongs to a project. */
    private function refuse(User $user, string $module, string $action, mixed $projectId): ?JsonResponse
    {
        $project = $projectId ? CdeProject::withoutGlobalScopes()->where('company_id', $user->company_id)->find($projectId) : null;
        if ($user->canModule($module, $action)
            && (! $project || app(ProjectResponsibilityMatrix::class)->can($user, $project, 'create_record'))) {
            return null;
        }

        return response()->json(['success' => false, 'message' => 'You do not have permission to sync this resource.'], 403);
    }

    /** Tasks, work orders and snags go to people on their project; whoever has the record already may stay on it. */
    private function wrongAssignee(string $resource, array $data, int $companyId, ?Model $record = null): ?JsonResponse
    {
        if (! in_array($resource, ['tasks', 'work-orders', 'snag-items'], true)) {
            return null;
        }
        $projectId = (int) ($data['cde_project_id'] ?? $record?->cde_project_id) ?: null;
        $moved = $record && (int) $record->cde_project_id !== (int) $projectId;
        $assignee = $data['assigned_to'] ?? ($moved ? $record->assigned_to : null);
        $validator = Validator::make(['assigned_to' => $assignee],
            ['assigned_to' => ['nullable', new AssignableOnProject($companyId, $projectId, $moved ? null : $record?->assigned_to)]]);

        return $validator->fails()
            ? response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422)
            : null;
    }

    private function companyMember(int $companyId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($companyId): void {
            if (! User::memberOf($companyId)->whereKey($value)->exists()) {
                $fail('Choose someone from your own company.');
            }
        };
    }

    /**
     * Generic sync endpoint — handles ANY whitelisted resource type.
     *
     * Accepts: { resource: 'tasks', action: 'create'|'update', record_id: null|int, data: {...} }
     */
    public function syncGeneric(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $request->validate([
            'resource' => 'required|string|max:50',
            'action' => 'required|string|in:create,update',
            'record_id' => 'nullable|integer',
            'data' => 'required|array',
        ]);

        $resource = $request->input('resource');
        $action = $request->input('action', 'create');
        $recordId = $request->input('record_id');
        $data = $request->input('data', []);

        // Validate resource type is whitelisted
        if (! isset(self::RESOURCE_MAP[$resource])) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid resource type.',
            ], 422);
        }

        return $this->withIdempotency($request, $user, $resource, function () use ($user, $resource, $action, $recordId, $data): JsonResponse {
            // Enforce module-level authorization for the requested action
            $module = self::RESOURCE_MODULES[$resource];
            $permissionAction = $action === 'update' ? 'update' : 'create';
            if (! $user->canModule($module, $permissionAction)) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have permission to sync this resource.',
                ], 403);
            }

            $validator = Validator::make(
                array_filter($data, fn ($value) => $value !== null && $value !== ''),
                $this->genericRules($resource, (int) $user->company_id, $action !== 'update'),
            );
            if ($validator->fails()) {
                return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
            }
            $cleanData = $validator->validated();
            if ($action === 'update' && ! $recordId) {
                return response()->json(['success' => false, 'message' => 'Which record should be updated?'], 422);
            }

            if ($refused = $this->refuse($user, $module, $permissionAction, $cleanData['cde_project_id'] ?? null)) {
                return $refused;
            }

            $modelClass = self::RESOURCE_MAP[$resource];

            try {
                // Get fillable fields from the model to filter out junk
                $model = new $modelClass;
                $fillable = $model->getFillable();

                // Auto-inject company_id if the model has it
                if (in_array('company_id', $fillable)) {
                    $cleanData['company_id'] = $user->company_id;
                }

                // Auto-inject user references based on common patterns
                $userFieldMap = [
                    'created_by' => $user->id,
                    'reported_by' => $user->id,
                    'prepared_by' => $user->id,
                    'assigned_to' => null, // Don't override
                ];
                foreach ($userFieldMap as $field => $value) {
                    if ($action !== 'update' && $value && in_array($field, $fillable) && ! isset($cleanData[$field])) {
                        $cleanData[$field] = $value;
                    }
                }

                if ($action === 'update' && $recordId) {
                    // Update existing record (scoped to company)
                    $record = $modelClass::where('id', $recordId);

                    // Scope to company if applicable
                    if (in_array('company_id', $fillable)) {
                        $record->where('company_id', $user->company_id);
                    }

                    $record = $record->first();

                    if (! $record) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Record not found or access denied',
                        ], 404);
                    }

                    if ($refused = $this->refuse($user, $module, 'update', $record->cde_project_id)) {
                        return $refused;
                    }
                    if ($refused = $this->wrongAssignee($resource, $cleanData, (int) $user->company_id, $record)) {
                        return $refused;
                    }

                    $record->update($cleanData);

                    Log::info("Offline sync: {$resource} updated", [
                        'id' => $record->id,
                        'user' => $user->id,
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => ucfirst(str_replace('-', ' ', $resource)).' updated',
                        'id' => $record->id,
                    ]);
                } else {
                    if ($refused = $this->wrongAssignee($resource, $cleanData, (int) $user->company_id)) {
                        return $refused;
                    }

                    // Create new record
                    $record = DB::transaction(function () use ($modelClass, $resource, $cleanData, $user) {
                        // [column, prefix]: these records cannot be saved without a number.
                        [$column, $prefix] = self::NUMBERED[$resource] ?? [null, null];
                        if ($column) {
                            $cleanData[$column] = RecordNumber::next($modelClass, $column, $prefix, (int) $user->company_id, pad: 4);
                        }

                        if ($resource === 'safety-incidents') {
                            $cleanData['incident_date'] ??= now();
                        }

                        return $modelClass::create($cleanData);
                    });

                    Log::info("Offline sync: {$resource} created", [
                        'id' => $record->id,
                        'user' => $user->id,
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => ucfirst(str_replace('-', ' ', $resource)).' created',
                        'id' => $record->id,
                    ], 201);
                }
            } catch (\DomainException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422); // sending it again would not help
            } catch (\Throwable $e) {
                Log::error("Offline sync failed: {$resource}", [
                    'error' => $e->getMessage(),
                    'user' => $user->id,
                    'data' => $cleanData ?? [],
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Sync failed. Please try again.',
                ], 500);
            }
        });
    }

    /**
     * Sync a single site diary record from offline storage.
     */
    public function syncSiteDiary(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        return $this->withIdempotency($request, $user, 'site-diaries', function () use ($request, $user): JsonResponse {
            $validator = Validator::make($request->all(), [
                'cde_project_id' => ['required', 'integer', Rule::exists('cde_projects', 'id')->where('company_id', $user->company_id)],
                'diary_date' => 'required|date',
                'weather' => 'nullable|string|max:50',
                'temperature' => 'nullable|numeric',
                'workers_on_site' => 'nullable|integer|min:0',
                'subcontractor_workers' => 'nullable|integer|min:0',
                'equipment_on_site' => 'nullable|integer|min:0',
                'work_performed' => 'nullable|string',
                'work_planned_tomorrow' => 'nullable|string',
                'delays' => 'nullable|string',
                'safety_observations' => 'nullable|string',
                'quality_observations' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            try {
                $data = $validator->validated();
                if ($refused = $this->refuse($user, 'field_logs', 'create', $data['cde_project_id'] ?? null)) {
                    return $refused;
                }
                $data['company_id'] = $user->company_id;
                $data['prepared_by'] = $user->id;

                // Prevent duplicate: check if same project + date + preparer exists
                $existing = DailySiteDiary::where('company_id', $user->company_id)
                    ->where('cde_project_id', $data['cde_project_id'])
                    ->where('diary_date', $data['diary_date'])
                    ->where('prepared_by', $user->id)
                    ->first();

                if ($existing) {
                    // Update instead of duplicate
                    $existing->update($data);

                    return response()->json([
                        'success' => true,
                        'message' => 'Site diary updated (merged with existing)',
                        'id' => $existing->id,
                    ]);
                }

                $record = DailySiteDiary::create($data);

                Log::info('Offline sync: Site diary created', [
                    'id' => $record->id,
                    'user' => $user->id,
                    'project' => $data['cde_project_id'],
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Site diary synced successfully',
                    'id' => $record->id,
                ], 201);
            } catch (\Throwable $e) {
                Log::error('Offline sync failed: site diary', [
                    'error' => $e->getMessage(),
                    'user' => $user->id,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Sync failed. Please try again.',
                ], 500);
            }
        });
    }

    /**
     * Sync a single attendance record from offline storage.
     */
    public function syncAttendance(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        return $this->withIdempotency($request, $user, 'attendance', function () use ($request, $user): JsonResponse {
            $validator = Validator::make($request->all(), [
                'user_id' => ['required', 'integer', $this->companyMember((int) $user->company_id)],
                'cde_project_id' => ['nullable', 'integer', Rule::exists('cde_projects', 'id')->where('company_id', $user->company_id)],
                'attendance_date' => 'required|date',
                'clock_in' => 'nullable|date_format:H:i',
                'clock_out' => 'nullable|date_format:H:i',
                'hours_worked' => 'nullable|numeric|min:0',
                'overtime_hours' => 'nullable|numeric|min:0',
                'status' => 'required|string|max:20',
                'site_location' => 'nullable|string|max:255',
                'notes' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            try {
                $data = $validator->validated();
                if ($refused = $this->refuse($user, 'crew', 'create', $data['cde_project_id'] ?? null)) {
                    return $refused;
                }
                $data['company_id'] = $user->company_id;

                // Prevent duplicate: same worker + date
                $existing = CrewAttendance::where('company_id', $user->company_id)
                    ->where('user_id', $data['user_id'])
                    ->where('attendance_date', $data['attendance_date'])
                    ->first();

                if ($existing) {
                    if ($refused = $this->refuse($user, 'crew', 'update', $existing->cde_project_id)) {
                        return $refused;
                    }
                    $existing->update($data);

                    return response()->json([
                        'success' => true,
                        'message' => 'Attendance updated (merged with existing)',
                        'id' => $existing->id,
                    ]);
                }

                $record = CrewAttendance::create($data);

                Log::info('Offline sync: Attendance created', [
                    'id' => $record->id,
                    'user' => $user->id,
                    'worker' => $data['user_id'],
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Attendance synced successfully',
                    'id' => $record->id,
                ], 201);
            } catch (\Throwable $e) {
                Log::error('Offline sync failed: attendance', [
                    'error' => $e->getMessage(),
                    'user' => $user->id,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Sync failed. Please try again.',
                ], 500);
            }
        });
    }

    /**
     * Sync a single safety incident record from offline storage.
     */
    public function syncSafetyIncident(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        return $this->withIdempotency($request, $user, 'safety-incidents', function () use ($request, $user): JsonResponse {
            $validator = Validator::make($request->all(), [
                'cde_project_id' => ['nullable', 'integer', Rule::exists('cde_projects', 'id')->where('company_id', $user->company_id)],
                'title' => 'required|string|max:255',
                'description' => 'nullable|string',
                'type' => 'nullable|string|max:50',
                'severity' => 'nullable|string|max:20',
                'status' => 'nullable|in:reported,investigating',
                'location' => 'nullable|string|max:255',
                'incident_date' => 'nullable|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            try {
                $data = $validator->validated();
                if ($refused = $this->refuse($user, 'safety', 'create', $data['cde_project_id'] ?? null)) {
                    return $refused;
                }
                $data['company_id'] = $user->company_id;
                $data['reported_by'] = $user->id;
                $data['status'] = $data['status'] ?? 'reported';

                $record = DB::transaction(function () use (&$data, $user) {
                    $data['incident_number'] = RecordNumber::next(SafetyIncident::class, 'incident_number', 'INC-', (int) $user->company_id, pad: 4);

                    $data['incident_date'] ??= now();

                    return SafetyIncident::create($data);
                });

                Log::info('Offline sync: Safety incident created', [
                    'id' => $record->id,
                    'user' => $user->id,
                    'incident' => $data['incident_number'],
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Safety incident synced successfully',
                    'id' => $record->id,
                ], 201);
            } catch (\Throwable $e) {
                Log::error('Offline sync failed: safety incident', [
                    'error' => $e->getMessage(),
                    'user' => $user->id,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Sync failed. Please try again.',
                ], 500);
            }
        });
    }

    /**
     * Sync a batch of queued offline records from field workers.
     * Accepts: { batch: [ { client_uuid: "...", resource: "site-diaries", action: "create", record_id: null, data: {...} } ] }
     */
    public function syncBatch(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'batch' => 'required|array|min:1|max:100',
            'batch.*.client_uuid' => 'required|string',
            'batch.*.resource' => 'required|string|max:50',
            'batch.*.action' => 'nullable|string|in:create,update',
            'batch.*.record_id' => 'nullable|integer',
            'batch.*.data' => 'required|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Batch validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $items = $request->input('batch');
        $results = [];

        foreach ($items as $item) {
            $clientUuid = $item['client_uuid'];
            $resource = $item['resource'];
            $action = $item['action'] ?? 'create';
            $recordId = $item['record_id'] ?? null;
            $data = $item['data'] ?? [];

            // Dispatch per resource type or generic
            try {
                if ($resource === 'site-diaries' && $action === 'create') {
                    $subReq = Request::create('/api/v1/offline-sync/site-diaries', 'POST', $data);
                    $subReq->headers->set('X-Idempotency-Key', $clientUuid);
                    $subReq->setUserResolver(fn () => $user);
                    $res = $this->syncSiteDiary($subReq);
                } elseif ($resource === 'attendance' && $action === 'create') {
                    $subReq = Request::create('/api/v1/offline-sync/attendance', 'POST', $data);
                    $subReq->headers->set('X-Idempotency-Key', $clientUuid);
                    $subReq->setUserResolver(fn () => $user);
                    $res = $this->syncAttendance($subReq);
                } elseif ($resource === 'safety-incidents' && $action === 'create') {
                    $subReq = Request::create('/api/v1/offline-sync/safety-incidents', 'POST', $data);
                    $subReq->headers->set('X-Idempotency-Key', $clientUuid);
                    $subReq->setUserResolver(fn () => $user);
                    $res = $this->syncSafetyIncident($subReq);
                } else {
                    $subReq = Request::create('/api/v1/offline-sync/generic', 'POST', [
                        'resource' => $resource,
                        'action' => $action,
                        'record_id' => $recordId,
                        'data' => $data,
                    ]);
                    $subReq->headers->set('X-Idempotency-Key', $clientUuid);
                    $subReq->setUserResolver(fn () => $user);
                    $res = $this->syncGeneric($subReq);
                }

                $resData = json_decode($res->getContent(), true);
                $results[] = [
                    'client_uuid' => $clientUuid,
                    'status' => $res->getStatusCode() >= 200 && $res->getStatusCode() < 300 ? 'synced' : 'error',
                    'http_status' => $res->getStatusCode(),
                    'server_id' => $resData['id'] ?? null,
                    'message' => $resData['message'] ?? 'Processed',
                ];
            } catch (\Throwable $e) {
                Log::error("Batch sync item failed: {$resource}", [
                    'client_uuid' => $clientUuid,
                    'error' => $e->getMessage(),
                ]);
                $results[] = [
                    'client_uuid' => $clientUuid,
                    'status' => 'error',
                    'http_status' => 500,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'processed' => count($results),
            'results' => $results,
        ]);
    }
}
