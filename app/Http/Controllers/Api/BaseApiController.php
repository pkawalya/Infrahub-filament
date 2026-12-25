<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeProject;
use App\Services\ProjectResponsibilityMatrix;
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
}
