<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrewAttendance;
use App\Models\DailySiteDiary;
use App\Models\SafetyIncident;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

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

    /**
     * Required module permission prefix per offline-syncable resource.
     */
    private const RESOURCE_MODULES = [
        'tasks' => 'tasks',
        'work-orders' => 'field_management',
        'daily-site-diaries' => 'field_management',
        'crew-attendances' => 'field_management',
        'safety-incidents' => 'sheq',
        'snag-items' => 'field_management',
    ];

    /**
     * Protected fields that must never be overwritten via generic offline sync.
     */
    private const PROTECTED_FIELDS = [
        'id',
        'company_id',
        'approved_by',
        'approved_at',
        'created_by',
        'reported_by',
        'prepared_by',
    ];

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

        // Enforce module-level authorization for the requested action
        $module = self::RESOURCE_MODULES[$resource];
        $permissionAction = $action === 'update' ? 'update' : 'create';
        if (! $user->canModule($module, $permissionAction)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to sync this resource.',
            ], 403);
        }

        $modelClass = self::RESOURCE_MAP[$resource];

        try {
            // Get fillable fields from the model to filter out junk
            $model = new $modelClass;
            $fillable = $model->getFillable();

            // Filter data to only include fillable, non-protected fields
            $cleanData = [];
            foreach ($data as $key => $value) {
                if (in_array($key, $fillable, true) && ! in_array($key, self::PROTECTED_FIELDS, true) && $value !== null && $value !== '') {
                    $cleanData[$key] = $value;
                }
            }

            // Validate cde_project_id belongs to the user's company if provided
            if (isset($cleanData['cde_project_id'])) {
                $ownsProject = \App\Models\CdeProject::where('id', $cleanData['cde_project_id'])
                    ->where('company_id', $user->company_id)
                    ->exists();
                if (! $ownsProject) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid project reference.',
                    ], 422);
                }
            }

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
                if ($value && in_array($field, $fillable) && ! isset($cleanData[$field])) {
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
                // Create new record
                $record = $modelClass::create($cleanData);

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

        $validator = Validator::make($request->all(), [
            'cde_project_id' => 'required|integer|exists:cde_projects,id',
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

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer|exists:users,id',
            'cde_project_id' => 'nullable|integer|exists:cde_projects,id',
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
            $data['company_id'] = $user->company_id;

            // Prevent duplicate: same worker + date
            $existing = CrewAttendance::where('company_id', $user->company_id)
                ->where('user_id', $data['user_id'])
                ->where('attendance_date', $data['attendance_date'])
                ->first();

            if ($existing) {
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

        $validator = Validator::make($request->all(), [
            'cde_project_id' => 'nullable|integer|exists:cde_projects,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'nullable|string|max:50',
            'severity' => 'nullable|string|max:20',
            'status' => 'nullable|string|max:20',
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
            $data['company_id'] = $user->company_id;
            $data['reported_by'] = $user->id;
            $data['status'] = $data['status'] ?? 'reported';

            // Generate incident number
            $count = SafetyIncident::where('company_id', $user->company_id)->count() + 1;
            $data['incident_number'] = 'INC-'.str_pad($count, 4, '0', STR_PAD_LEFT);

            $record = SafetyIncident::create($data);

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
                    $subReq->setUserResolver(fn () => $user);
                    $res = $this->syncSiteDiary($subReq);
                } elseif ($resource === 'attendance' && $action === 'create') {
                    $subReq = Request::create('/api/v1/offline-sync/attendance', 'POST', $data);
                    $subReq->setUserResolver(fn () => $user);
                    $res = $this->syncAttendance($subReq);
                } elseif ($resource === 'safety-incidents' && $action === 'create') {
                    $subReq = Request::create('/api/v1/offline-sync/safety-incidents', 'POST', $data);
                    $subReq->setUserResolver(fn () => $user);
                    $res = $this->syncSafetyIncident($subReq);
                } else {
                    $subReq = Request::create('/api/v1/offline-sync/generic', 'POST', [
                        'resource' => $resource,
                        'action' => $action,
                        'record_id' => $recordId,
                        'data' => $data,
                    ]);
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
