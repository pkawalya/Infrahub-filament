<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeProject;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends BaseApiController
{
    public function index(Request $request, CdeProject $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $query = $project->tasks()->with(['assignee:id,name']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }
        if ($request->filled('assigned_to')) {
            $query->where('assigned_to', $request->assigned_to);
        }
        if ($request->filled('search')) {
            $query->where('title', 'like', "%{$request->search}%");
        }

        return $this->paginated(
            $query->orderBy($request->sort ?? 'created_at', $request->direction ?? 'desc')
                ->paginate($request->per_page ?? 20)
        );
    }

    public function allTasks(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = $this->onOpenProjects($request, Task::where('company_id', $user->company_id))
            ->with(['project:id,name,code', 'assignee:id,name']);

        if ($request->filled('project_id')) {
            $query->where('cde_project_id', $request->project_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }
        if ($request->filled('assigned_to')) {
            $query->where('assigned_to', $request->assigned_to);
        }
        if ($request->filled('search')) {
            $query->where('title', 'like', "%{$request->search}%");
        }

        return $this->paginated(
            $query->orderBy($request->sort ?? 'created_at', $request->direction ?? 'desc')
                ->paginate($request->per_page ?? 30)
        );
    }

    public function store(Request $request, CdeProject $project): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'create_record');

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'nullable|string|in:low,medium,high,urgent',
            'status' => 'nullable|string|in:todo,'.implode(',', array_keys(Task::$statuses)),
            'assigned_to' => ['nullable', 'integer', $this->onProject($project)],
            'due_date' => 'nullable|date',
            'start_date' => 'nullable|date',
            'estimated_hours' => 'nullable|numeric|min:0',
            'progress' => 'nullable|integer|between:0,100',
        ]);

        $task = Task::create([
            ...$this->columns($data),
            'company_id' => $request->user()->company_id,
            'cde_project_id' => $project->id,
            'created_by' => $request->user()->id,
            'status' => $this->columns($data)['status'] ?? 'to_do',
            'priority' => $data['priority'] ?? 'medium',
        ]);

        return $this->success($task, 'Task created', 201);
    }

    public function show(Request $request, CdeProject $project, Task $task): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->authorizeTask($project, $task);

        return $this->success($task->load(['assignee:id,name']));
    }

    public function update(Request $request, CdeProject $project, Task $task): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'create_record');
        $this->authorizeTask($project, $task);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'nullable|string|in:low,medium,high,urgent',
            'status' => 'nullable|string|in:todo,'.implode(',', array_keys(Task::$statuses)),
            'assigned_to' => ['nullable', 'integer', $this->onProject($project, $task->assigned_to)],
            'due_date' => 'nullable|date',
            'start_date' => 'nullable|date',
            'estimated_hours' => 'nullable|numeric|min:0',
            'actual_hours' => 'nullable|numeric|min:0',
            'progress' => 'nullable|integer|between:0,100',
        ]);

        $task->update($this->columns($data));

        return $this->success($task->fresh(), 'Task updated');
    }

    public function destroy(Request $request, CdeProject $project, Task $task): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'create_record');
        $this->authorizeTask($project, $task);

        $task->delete();

        return $this->success(message: 'Task deleted');
    }

    /**
     * PATCH /api/v1/projects/{project}/tasks/{task}/progress
     * Quick-update progress percentage.
     */
    public function updateProgress(Request $request, CdeProject $project, Task $task): JsonResponse
    {
        $this->authorizeProject($request, $project);
        $this->requireOnProject($request, $project, 'create_record');
        $this->authorizeTask($project, $task);

        $data = $request->validate([
            'progress' => 'required|integer|between:0,100',
        ]);

        $updates = ['progress_percent' => $data['progress']];

        // Auto-transition status based on progress
        if ((int) $data['progress'] === 100 && $task->status !== 'done') {
            $updates['status'] = 'done';
        } elseif ($data['progress'] > 0 && (in_array($task->status, ['todo', 'to_do'], true) || ($task->status === 'done' && $data['progress'] < 100))) {
            $updates['status'] = 'in_progress';
        }

        $task->update($updates);

        return $this->success($task->fresh(), 'Progress updated');
    }

    /** The API's own names for two columns: "progress" and the status "todo". */
    private function columns(array $data): array
    {
        if (array_key_exists('progress', $data)) {
            $data['progress_percent'] = $data['progress'] ?? 0;
            unset($data['progress']);
        }
        if (($data['status'] ?? null) === 'todo') {
            $data['status'] = 'to_do';
        }

        return $data;
    }

    private function authorizeProject(Request $request, CdeProject $project): void
    {
        if ($project->company_id !== $request->user()->company_id) {
            abort(403, 'Access denied');
        }
        $this->requireOpenProject($request, $project);
    }

    private function authorizeTask(CdeProject $project, Task $task): void
    {
        if ($task->cde_project_id !== $project->id) {
            abort(404, 'Task not found in this project');
        }
    }
}
