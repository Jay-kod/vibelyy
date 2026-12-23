<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\SubmitKycRequest;
use App\Models\AuditLog;
use App\Models\KycSubmission;
use App\Services\Admin\AuditLogger;
use App\Services\Security\KycDocumentIntegrityService;
use App\Services\Security\KycSecurityCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class KycSubmissionController extends Controller
{
    public function show(Request $request, KycSecurityCheckService $securityChecks): JsonResponse
    {
        abort_unless($request->user()->role === UserRole::CUSTOMER, Response::HTTP_FORBIDDEN);

        $submission = $request->user()->kycSubmissions()->latest('id')->first();
        $latestSubmissionEvent = $submission ? AuditLog::query()
            ->where('subject_type', $submission->getMorphClass())
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.submitted')
            ->latest('id')
            ->first() : null;

        $viewedEventQuery = $submission ? AuditLog::query()
            ->where('subject_type', $submission->getMorphClass())
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.record_viewed') : null;

        if ($viewedEventQuery && $latestSubmissionEvent) {
            $viewedEventQuery->where('id', '>', $latestSubmissionEvent->id);
        } elseif ($viewedEventQuery) {
            $viewedEventQuery->where('created_at', '>=', $submission->created_at);
        }
        $viewedEvent = $viewedEventQuery?->oldest('id')->first();

        return response()->json([
            'submission' => $submission ? [
                'id' => $submission->id,
                'id_type' => $submission->id_type,
                'id_last_four' => substr($submission->id_number, -4),
                'status' => $submission->status,
                'review_note' => $submission->review_note,
                'submitted_at' => ($latestSubmissionEvent?->created_at ?? $submission->created_at)?->toISOString(),
                'reviewer_viewed_at' => $viewedEvent?->created_at?->toISOString(),
                'reviewed_at' => $submission->reviewed_at?->toISOString(),
                'security_check_progress' => $securityChecks->customerProgress($submission),
            ] : null,
        ]);
    }

    public function store(
        SubmitKycRequest $request,
        AuditLogger $auditLogger,
        KycDocumentIntegrityService $documentIntegrity,
        KycSecurityCheckService $securityChecks,
    ): JsonResponse {
        if ($request->user()->hasApprovedKyc()) {
            return response()->json([
                'message' => 'Your government ID verification is already approved.',
            ], Response::HTTP_CONFLICT);
        }

        $data = $request->validated();

        $normalizedNumber = preg_replace('/\D+/', '', $data['id_number']);
        $digest = hash_hmac('sha256', $normalizedNumber, (string) config('app.key'));
        $existing = KycSubmission::query()->where('id_number_digest', $digest)->first();
        if ($existing && $existing->user_id !== $request->user()->id) {
            throw ValidationException::withMessages([
                'id_number' => ['This identity number is already associated with another account. Contact support if you believe this is an error.'],
            ]);
        }

        $user = $request->user();
        $previousDocumentPath = $existing?->user_id === $user->id
            ? $existing->document_path
            : null;
        $pending = $user->kycSubmissions()->where('status', 'pending')->exists();
        if ($pending) {
            throw ValidationException::withMessages([
                'national_id' => ['A KYC submission is already waiting for review.'],
            ]);
        }

        $documentSha256 = $documentIntegrity->checksumUploadedFile($data['national_id']);
        $path = $data['national_id']->store('kyc/'.$user->id, 'private');
        if ($path === false) {
            throw ValidationException::withMessages(['national_id' => ['The document could not be stored.']]);
        }

        $storedDocumentSha256 = null;
        $documentVerified = false;
        try {
            $storedDocumentSha256 = $documentIntegrity->checksumStoredFile($path);
            $documentVerified = $storedDocumentSha256 !== null
                && hash_equals($documentSha256, $storedDocumentSha256);
        } finally {
            if (! $documentVerified && ! Storage::disk('private')->delete($path)) {
                Log::warning('Failed to remove a KYC document after storage integrity verification failed.', [
                    'user_id' => $user->id,
                ]);
            }
        }

        if (! $documentVerified) {
            throw new RuntimeException('The stored KYC document failed its integrity check.');
        }

        $consentedAt = now();
        $consentVersion = KycSubmission::CONSENT_VERSION;

        try {
            [$submission, $submissionEvent] = DB::transaction(function () use ($data, $digest, $path, $documentSha256, $user, $existing, $consentedAt, $consentVersion, $auditLogger): array {
                if ($existing && $existing->user_id === $user->id) {
                    $existing->update([
                        'id_type' => $data['id_type'],
                        'id_number' => $data['id_number'],
                        'document_path' => $path,
                        'document_sha256' => $documentSha256,
                        'status' => 'pending',
                        'consented_at' => $consentedAt,
                        'consent_version' => $consentVersion,
                        'review_note' => null,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                    ]);

                    $submission = $existing->fresh();
                } else {
                    $submission = $user->kycSubmissions()->create([
                        'id_type' => $data['id_type'],
                        'id_number' => $data['id_number'],
                        'id_number_digest' => $digest,
                        'document_path' => $path,
                        'document_sha256' => $documentSha256,
                        'status' => 'pending',
                        'consented_at' => $consentedAt,
                        'consent_version' => $consentVersion,
                    ]);
                }

                $submissionEvent = $auditLogger->record($user, 'kyc.submitted', $submission, null, [
                    'status' => $submission->status,
                ]);

                return [$submission, $submissionEvent];
            });
        } catch (\Throwable $exception) {
            if (! Storage::disk('private')->delete($path)) {
                Log::warning('Failed to remove KYC document after a database write failure.', [
                    'user_id' => $user->id,
                ]);
            }

            throw $exception;
        }

        if ($previousDocumentPath && $previousDocumentPath !== $path) {
            if (! Storage::disk('private')->delete($previousDocumentPath)) {
                Log::warning('Failed to remove replaced KYC document.', [
                    'kyc_submission_id' => $submission->id,
                ]);
            }
        }

        return response()->json([
            'submission' => [
                'id' => $submission->id,
                'id_type' => $submission->id_type,
                'id_last_four' => substr($submission->id_number, -4),
                'status' => $submission->status,
                'submitted_at' => $submissionEvent->created_at?->toISOString(),
                'reviewer_viewed_at' => null,
                'reviewed_at' => null,
                'security_check_progress' => $securityChecks->customerProgress($submission),
            ],
            'message' => 'KYC documents submitted for manual review.',
        ], Response::HTTP_CREATED);
    }
}
