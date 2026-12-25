<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeDocument;
use App\Models\CdeProject;
use App\Models\User;
use App\Services\ProjectResponsibilityMatrix;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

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

    /** The same right the web page asks for (see ProjectResponsibilityMatrix). */
    protected function requireOnProject(Request $request, ?CdeProject $project, string $capability): void
    {
        abort_unless($project && app(ProjectResponsibilityMatrix::class)->can($request->user(), $project, $capability), 403,
            'Your role on this project does not allow this: '.lcfirst(ProjectResponsibilityMatrix::CAPABILITIES[$capability]).'.');
    }

    /** Validation rule: a document of this project that the person may see. */
    protected function documentOf(CdeProject $project): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($project): void {
            if (! CdeDocument::where('cde_project_id', $project->id)->whereKey($value)->exists()) {
                $fail('The selected document is not in this project.');
            }
        };
    }

    /** Validation rule: an active person in the project's company. */
    protected function teamMemberOf(CdeProject $project): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($project): void {
            if (! User::memberOf($project->company_id)->where('is_active', true)->whereKey($value)->exists()) {
                $fail('The selected person is not in this company.');
            }
        };
    }

    protected function perPage(Request $request): int
    {
        return min(max((int) $request->input('per_page', 20), 1), 100);
    }
}
