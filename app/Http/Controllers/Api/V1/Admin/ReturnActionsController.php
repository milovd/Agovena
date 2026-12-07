<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Physical\Models\ReturnRequest;
use App\Agovena\Physical\ReturnRequestService;
use App\Http\Requests\Api\V1\Admin\ReasonRequest;
use App\Http\Requests\Api\V1\Admin\RestockReturnRequest;
use App\Http\Requests\Api\V1\Admin\ReturnNotesRequest;
use App\Http\Resources\Api\V1\Admin\AdminReturnResource;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Return request transitions, exactly as offered on the Admin return screen
 * (ReturnRequestService). Invalid transitions answer 422 on "status".
 */
final class ReturnActionsController
{
    public function __construct(
        private readonly ReturnRequestService $returns,
        private readonly AuditLogger $audit,
    ) {}

    public function update(ReturnNotesRequest $request, ReturnRequest $returnRequest): AdminReturnResource
    {
        $returnRequest = $this->returns->updateStaffNotes($returnRequest, $request->validated('staff_notes'));

        return $this->respond('return_request.notes_updated', $returnRequest);
    }

    public function approve(Request $request, ReturnRequest $returnRequest): AdminReturnResource
    {
        return $this->respond('return_request.approved', $this->returns->approve($returnRequest, $this->actorId($request)));
    }

    public function reject(ReasonRequest $request, ReturnRequest $returnRequest): AdminReturnResource
    {
        $returnRequest = $this->returns->reject($returnRequest, (string) $request->validated('reason'), $this->actorId($request));

        return $this->respond('return_request.rejected', $returnRequest);
    }

    public function receive(Request $request, ReturnRequest $returnRequest): AdminReturnResource
    {
        return $this->respond('return_request.received', $this->returns->markReceived($returnRequest, $this->actorId($request)));
    }

    public function complete(Request $request, ReturnRequest $returnRequest): AdminReturnResource
    {
        return $this->respond('return_request.completed', $this->returns->complete($returnRequest, $this->actorId($request)));
    }

    public function restock(RestockReturnRequest $request, ReturnRequest $returnRequest): AdminReturnResource
    {
        if (! $this->returns->inventoryAvailable()) {
            throw ValidationException::withMessages(['restock' => __('shipping::returns.restock_unavailable')]);
        }

        $restocked = $this->returns->restock($returnRequest, $request->quantities());
        $this->audit->log('return_request.restocked', $returnRequest, ['source' => 'api', 'units' => $restocked]);

        return (new AdminReturnResource($returnRequest->fresh(['items']) ?? $returnRequest))
            ->additional(['meta' => ['restocked_units' => $restocked]]);
    }

    private function respond(string $action, ReturnRequest $returnRequest): AdminReturnResource
    {
        $this->audit->log($action, $returnRequest, ['source' => 'api', 'status' => $returnRequest->status->value]);

        return new AdminReturnResource($returnRequest->load('items'));
    }

    private function actorId(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : null;
    }
}
