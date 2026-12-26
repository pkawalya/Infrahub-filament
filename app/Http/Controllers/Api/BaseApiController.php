<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeDocument;
use App\Models\CdeProject;
use App\Models\User;
use App\Rules\AssignableOnProject;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

abstract class BaseApiController extends Controller
{
    /**
     * Standard success response.
     */
    protected function success($data = null, string $message = 'Success', int $code = 200): JsonResponse
    {
        $response = [
            'success' => true,
            'message' => $message,
        ];

        if ($data !== null) {
            $response['data'] = $data;
        }

        return response()->json($response, $code);
    }

    /**
     * Standard error response.
     */
    protected function error(string $message = 'Error', int $code = 400, $errors = null): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $code);
    }

    /**
     * Standard paginated response.
     */
    protected function paginated($paginator, string $message = 'Success'): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** Same rule as the web: company admins, and people on the project. */
    protected function requireOpenProject(Request $request, CdeProject $project): void
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || ($project->company_id === $user->company_id
            && ($user->canManageCompany() || app(ProjectVisibility::class)->isOpen($user, $project))), 403, 'Access denied');
    }

    /** One record of a company-wide list: in the company, and on a project the person may open (or on none). */
    protected function requireOpenRecord(Request $request, Model $record): void
    {
        $user = $request->user();
        abort_unless($record->company_id === $user->company_id && (! $record->cde_project_id || $user->canManageCompany()
            || in_array((int) $record->cde_project_id, app(ProjectVisibility::class)->openProjectIds($user), true)), 403, 'Access denied');
    }

    /** The same rule for a company-wide list; records without a project stay in it. */
    protected function onOpenProjects(Request $request, Builder $query): Builder
    {
        return app(ProjectVisibility::class)->onOpenProjects($query, $request->user());
    }

    /** The same right the web page asks for (see ProjectResponsibilityMatrix). */
    protected function requireOnProject(Request $request, ?CdeProject $project, string $capability): void
    {
        abort_unless($project && app(ProjectResponsibilityMatrix::class)->can($request->user(), $project, $capability), 403,
            'Your role on this project does not allow this: '.lcfirst(ProjectResponsibilityMatrix::ALL[$capability] ?? $capability).'.');
    }

    /** Validation rule: a document of this project that the person may see. $current is the value already saved. */
    protected function documentOf(CdeProject $project, ?int $current = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($project, $current): void {
            if ((int) $value !== $current && ! CdeDocument::where('cde_project_id', $project->id)->whereKey($value)->exists()) {
                $fail('The selected document is not in this project.');
            }
        };
    }

    /** Validation rule: an active person in this company. $current is the value already saved. */
    protected function teamMemberOf(int $companyId, ?int $current = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($companyId, $current): void {
            if ((int) $value !== $current && ! User::memberOf($companyId)->where('is_active', true)->whereKey($value)->exists()) {
                $fail('The selected person is not in this company.');
            }
        };
    }

    /** Validation rule: someone who can open this project. $current is the value already saved. */
    protected function onProject(CdeProject $project, ?int $current = null): AssignableOnProject
    {
        return new AssignableOnProject($project->company_id, $project->id, $current);
    }

    /** Validation rule: a record of the person's company. */
    protected function ownedIn(string $table, Request $request): Exists
    {
        return Rule::exists($table, 'id')->where('company_id', $request->user()->company_id);
    }

    protected function perPage(Request $request): int
    {
        return min(max((int) $request->input('per_page', 20), 1), 100);
    }
}
