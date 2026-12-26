<?php

namespace App\Http\Controllers\Api;

use App\Models\CdeProject;
use App\Models\PaymentCertificate;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentCertificateController extends BaseApiController
{
    public function index(Request $request, CdeProject $project): JsonResponse
    {
        $this->requireOpenProject($request, $project);
        $this->requireOnProject($request, $project, 'see_contracts');

        $query = PaymentCertificate::where('cde_project_id', $project->id)
            ->with([
                'contract:id,contract_number,title',
                'preparedByUser:id,name',
                'checkedByUser:id,name',
                'certifiedByUser:id,name',
            ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('contract_id')) {
            $query->where('contract_id', $request->contract_id);
        }
        if ($request->filled('search')) {
            $query->where('certificate_number', 'like', "%{$request->search}%");
        }

        return $this->paginated(
            $query->orderBy('created_at', 'desc')->paginate($this->perPage($request))
        );
    }

    public function show(Request $request, CdeProject $project, PaymentCertificate $paymentCertificate): JsonResponse
    {
        $this->requireOpenProject($request, $project);
        $this->requireOnProject($request, $project, 'see_contracts');
        $this->authorizePaymentCertificate($project, $paymentCertificate);

        return $this->success(
            $paymentCertificate->load([
                'contract:id,contract_number,title',
                'preparedByUser:id,name',
                'checkedByUser:id,name',
                'certifiedByUser:id,name',
            ])
        );
    }

    protected function requireOnProject(Request $request, ?CdeProject $project, string $capability): void
    {
        $label = ProjectResponsibilityMatrix::ALL[$capability] ?? $capability;

        abort_unless(
            $project && app(ProjectResponsibilityMatrix::class)->can($request->user(), $project, $capability),
            403,
            'Your role on this project does not allow this: '.lcfirst($label).'.'
        );
    }

    private function authorizePaymentCertificate(CdeProject $project, PaymentCertificate $paymentCertificate): void
    {
        if ((int) $paymentCertificate->cde_project_id !== (int) $project->id) {
            abort(404, 'Payment certificate not found in this project');
        }
    }
}
