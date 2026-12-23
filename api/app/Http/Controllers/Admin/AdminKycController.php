<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RequestKycDocumentReplacementRequest;
use App\Http\Requests\Admin\ReviewKycRequest;
use App\Http\Requests\Admin\UpdateKycSecurityCheckRequest;
use App\Models\KycSubmission;
use App\Services\Admin\AuditLogger;
use App\Services\NotificationService;
use App\Services\Security\KycDocumentIntegrityService;
use App\Services\Security\KycSecurityCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminKycController extends Controller
{
    public function show(
        Request $request,
        KycSubmission $submission,
        AuditLogger $auditLogger,
        KycSecurityCheckService $securityChecks,
    ): JsonResponse {
        $this->authorizeReview($request, $submission);
        $submission->load('user:id,name,email,phone');
        $auditLogger->record($request->user(), 'kyc.record_viewed', $submission, null, [
            'status' => $submission->status,
        ]);
        $auditLogger->record($request->user(), 'kyc.full_identifier_viewed', $submission, null, [
            'status' => $submission->status,
        ]);

        return response()->json([
            'submission' => [
                'id' => $submission->id,
                'customer' => [
                    'name' => $submission->user->name,
                    'email' => $submission->user->email,
                    'phone' => $submission->user->phone,
                ],
                'id_type' => $submission->id_type,
                'id_last_four' => substr((string) $submission->id_number, -4),
                'id_number' => (string) $submission->id_number,
                'status' => $submission->status,
                'review_note' => $submission->review_note,
                'submitted_at' => $submission->created_at?->toISOString(),
                'security_checks' => $securityChecks->adminChecks($submission),
                'security_check_progress' => $securityChecks->customerProgress($submission),
            ],
        ]);
    }

    public function document(
        Request $request,
        KycSubmission $submission,
        KycDocumentIntegrityService $documentIntegrity,
    ): StreamedResponse {
        $this->authorizeReview($request, $submission);
        abort_if(! Storage::disk('private')->exists($submission->document_path), 404, 'KYC document not found.');

        $integrityStatus = 'unverified';
        if ($submission->document_sha256 !== null) {
            $storedChecksum = $documentIntegrity->checksumStoredFile($submission->document_path);
            if ($storedChecksum === null || ! hash_equals($submission->document_sha256, $storedChecksum)) {
                Log::error('KYC document integrity verification failed before admin download.', [
                    'kyc_submission_id' => $submission->id,
                ]);
                abort(409, 'The stored KYC document failed its integrity check. Do not use this copy for verification.');
            }

            $integrityStatus = 'verified';
        }

        app(AuditLogger::class)->record($request->user(), 'kyc.document_downloaded', $submission, null, [
            'status' => $submission->status,
        ]);

        $response = Storage::disk('private')->download($submission->document_path, 'customer-identity-document');
        $response->headers->set('X-KYC-Document-Integrity', $integrityStatus);

        return $response;
    }

    public function requestDocumentReplacement(
        RequestKycDocumentReplacementRequest $request,
        KycSubmission $submission,
        AuditLogger $auditLogger,
        NotificationService $notificationService,
    ): JsonResponse {
        $this->authorizeReview($request, $submission);
        abort_unless($submission->status === 'pending', 409, 'This KYC submission has already been reviewed.');
        abort_if(
            Storage::disk('private')->exists($submission->document_path),
            409,
            'The document is available. Use the standard review flow.',
        );

        $before = ['status' => $submission->status];
        $submission->update([
            'status' => 'rejected',
            'review_note' => $request->validated('reason'),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        $auditLogger->record($request->user(), 'kyc.document_replacement_requested', $submission, $before, [
            'status' => $submission->status,
            'reviewed_by' => $request->user()->id,
        ]);
        $notificationService->sendCustomerNotification(
            user: $submission->user,
            title: 'Identity document needs replacement',
            body: 'Your identity submission needs an update. Open your account and resubmit your government ID.',
            data: ['section' => 'identity'],
        );
        AdminTotpController::clearStepUp($request);

        return response()->json([
            'message' => 'The customer has been asked to resubmit their identity document.',
            'status' => $submission->status,
        ]);
    }

    public function updateSecurityCheck(
        UpdateKycSecurityCheckRequest $request,
        KycSubmission $submission,
        AuditLogger $auditLogger,
        KycSecurityCheckService $securityChecks,
    ): JsonResponse {
        $this->authorizeReview($request, $submission);
        abort_unless($submission->status === 'pending', 409, 'This KYC submission has already been reviewed.');
        abort_unless($securityChecks->hasBeenViewed($submission), 409, 'Open the KYC record before recording security checks.');

        $data = $request->validated();
        $wasOnHold = $securityChecks->isOnHold($submission);
        $results = $securityChecks->results($submission);
        $auditLogger->record($request->user(), 'kyc.security_check_updated', $submission, [
            'check_key' => $data['check_key'],
            'result' => $results[$data['check_key']],
        ], [
            'check_key' => $data['check_key'],
            'result' => $data['result'],
        ]);

        if ($wasOnHold) {
            $auditLogger->record($request->user(), 'kyc.security_review_resumed', $submission, [
                'state' => 'on_hold',
            ], [
                'state' => 'in_progress',
            ]);
        }

        return response()->json([
            'security_checks' => $securityChecks->adminChecks($submission),
            'progress' => $securityChecks->customerProgress($submission),
        ]);
    }

    public function hold(
        Request $request,
        KycSubmission $submission,
        AuditLogger $auditLogger,
        KycSecurityCheckService $securityChecks,
        NotificationService $notificationService,
    ): JsonResponse {
        $this->authorizeReview($request, $submission);
        abort_unless($submission->status === 'pending', 409, 'This KYC submission has already been reviewed.');
        abort_unless($securityChecks->hasBeenViewed($submission), 409, 'Open the KYC record before placing it on hold.');
        abort_unless($securityChecks->hasFailedCheck($submission), 409, 'A failed security check is required before placing this review on hold.');
        abort_if($securityChecks->isOnHold($submission), 409, 'This KYC review is already on hold.');

        $auditLogger->record($request->user(), 'kyc.security_review_held', $submission, null, [
            'state' => 'on_hold',
        ]);
        $notificationService->sendCustomerNotification(
            user: $submission->user,
            title: 'Identity review needs follow-up',
            body: 'Your identity review needs follow-up. We will update you when the review resumes.',
            data: ['section' => 'identity'],
        );

        return response()->json([
            'message' => 'Identity review placed on hold and the customer was notified.',
            'progress' => $securityChecks->customerProgress($submission),
        ]);
    }

    public function review(
        ReviewKycRequest $request,
        KycSubmission $submission,
        AuditLogger $auditLogger,
        NotificationService $notificationService,
        KycSecurityCheckService $securityChecks,
    ): JsonResponse {
        $this->authorizeReview($request, $submission);
        abort_unless($submission->status === 'pending', 409, 'This KYC submission has already been reviewed.');
        abort_unless($securityChecks->hasBeenViewed($submission), 409, 'Open the KYC record before recording a decision.');
        abort_unless($securityChecks->allChecksRecorded($submission), 409, 'Complete all security checks before recording a decision.');

        $data = $request->validated();
        if ($data['decision'] === 'approved') {
            abort_unless(
                ! $securityChecks->hasFailedCheck($submission),
                409,
                'A submission with a failed security check cannot be approved.',
            );
        }

        $before = ['status' => $submission->status];
        $submission->update([
            'status' => $data['decision'],
            'review_note' => $data['reason'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        $auditLogger->record($request->user(), 'kyc.reviewed', $submission, $before, [
            'status' => $submission->status,
            'reviewed_by' => $request->user()->id,
        ]);
        if ($securityChecks->isOnHold($submission)) {
            $auditLogger->record($request->user(), 'kyc.security_review_resolved', $submission, [
                'state' => 'on_hold',
            ], [
                'state' => 'resolved',
            ]);
        }
        $notificationService->sendCustomerNotification(
            user: $submission->user,
            title: 'Identity verification update',
            body: $submission->status === 'approved'
                ? 'Your identity verification is complete.'
                : 'Your identity submission needs an update. Open your account to review the next step.',
            data: ['section' => 'identity'],
        );
        AdminTotpController::clearStepUp($request);

        return response()->json(['message' => 'KYC review saved.', 'status' => $submission->status]);
    }

    private function authorizeReview(Request $request, KycSubmission $submission): void
    {
        abort_unless(AdminTotpController::hasStepUp($request, 'kyc:'.$submission->id), 403, 'Verify Google Authenticator before reviewing this KYC submission.');
    }
}
