<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\SetAdminStatus;
use App\Actions\Customers\SuspendCustomer;
use App\Actions\Jobs\AssignRider;
use App\Actions\Jobs\CancelJob;
use App\Actions\Jobs\CreateJobNote;
use App\Actions\Jobs\OpenDispute;
use App\Actions\Jobs\ReassignRider;
use App\Actions\Jobs\ResolveDispute;
use App\Actions\Jobs\TransitionJobStatus;
use App\Actions\Payments\ProcessRefund;
use App\Actions\Payouts\MarkRiderPayoutPaid;
use App\Actions\Riders\ApproveRider;
use App\Actions\Riders\SetRiderAvailability;
use App\Actions\Riders\SuspendRider;
use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Depot;
use App\Models\Dispute;
use App\Models\DistanceBand;
use App\Models\Job;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundDetailsRequest;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\IntegrationCredentialService;
use App\Services\NotificationService;
use App\Services\Pricing\DeliveryAreaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AdminActionController
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    private const array SETTING_KEYS = [
        'base_fee_kobo',
        'commission_percent',
        'free_waiting_minutes',
        'waiting_fee_per_10min_kobo',
        'unpaid_job_expiry_minutes',
    ];

    public function __invoke(Request $request, string $action, ?string $record = null): JsonResponse
    {
        $admin = $request->user();
        $totpProtectedActions = [
            'payout.pay',
            'payment.refund',
            'dispute.refund',
            'job.refund',
            'admin.create',
            'admin.update',
            'admin.status',
            'google-maps.browser-key',
            'google-maps.routes-key',
            'google-signin.client-ids',
            'paystack.keys',
            'brevo.email',
        ];
        if (in_array($action, $totpProtectedActions, true)) {
            abort_unless(
                AdminTotpController::hasStepUp($request, 'admin-action:'.$action),
                403,
                'Verify Google Authenticator before this serious administrative action.',
            );
        }
        $result = match ($action) {
            'job.assign' => $this->assignJob($request, $admin, $this->job($record)),
            'job.reassign' => $this->reassignJob($request, $admin, $this->job($record)),
            'job.cancel' => $this->cancelJob($request, $admin, $this->job($record)),
            'job.fail' => $this->failJob($request, $admin, $this->job($record)),
            'job.complete' => $this->completeJob($admin, $this->job($record)),
            'job.refund' => $this->refundJob($request, $admin, $this->job($record)),
            'job.open-dispute' => $this->openDispute($request, $admin, $this->job($record)),
            'job.add-note' => $this->addJobNote($request, $admin, $this->job($record)),
            'rider.approve' => $this->approveRider($admin, $this->rider($record)),
            'rider.suspend' => $this->suspendRider($request, $admin, $this->rider($record)),
            'rider.availability' => $this->setAvailability($request, $admin, $this->rider($record)),
            'payout.pay' => $this->payOut($request, $admin, $this->job($record)),
            'payment.refund' => $this->refundPayment($request, $admin, $this->payment($record)),
            'refund.request-details' => $this->requestRefundDetails($request, $admin, $this->refund($record), $this->notificationService),
            'dispute.resolve' => $this->resolveDispute($request, $admin, $this->dispute($record)),
            'dispute.refund' => $this->refundDispute($request, $admin, $this->dispute($record)),
            'customer.suspend' => $this->suspendCustomer($request, $admin, $this->user($record)),
            'depot.create' => $this->createDepot($request, $admin),
            'depot.update' => $this->updateDepot($request, $admin, $this->depot($record)),
            'depot.toggle' => $this->toggleDepot($admin, $this->depot($record)),
            'service-areas.update' => $this->updateServiceAreas($request, $admin),
            'google-maps.browser-key' => $this->saveGoogleMapsBrowserKey($request, $admin),
            'google-maps.routes-key' => $this->saveGoogleMapsRoutesKey($request, $admin),
            'google-signin.client-ids' => $this->saveGoogleSignInClientIds($request, $admin),
            'paystack.keys' => $this->savePaystackKeys($request, $admin),
            'brevo.email' => $this->saveBrevoEmailSettings($request, $admin),
            'pricing.distance.create' => $this->createDistanceBand($request, $admin),
            'pricing.distance.update' => $this->updateDistanceBand($request, $admin, $this->distanceBand($record)),
            'pricing.speed.create' => $this->createSpeedTier($request, $admin),
            'pricing.speed.update' => $this->updateSpeedTier($request, $admin, $this->speedTier($record)),
            'pricing.size.create' => $this->createSizeTier($request, $admin),
            'pricing.size.update' => $this->updateSizeTier($request, $admin, $this->sizeTier($record)),
            'pricing.setting.create' => $this->createSetting($request, $admin),
            'pricing.setting.update' => $this->updateSetting($request, $admin, $this->setting($record)),
            'branding.project-icon' => $this->updateBrandingAsset($request, $admin, 'project-icon'),
            'branding.favicon' => $this->updateBrandingAsset($request, $admin, 'favicon'),
            'admin.create' => $this->createAdmin($request, $admin),
            'admin.update' => $this->updateAdmin($request, $admin, $this->user($record)),
            'admin.status' => $this->setAdminStatus($request, $admin, $this->user($record)),
            default => throw new NotFoundHttpException,
        };

        if (in_array($action, $totpProtectedActions, true)) {
            AdminTotpController::clearStepUp($request);
        }

        return response()->json(['message' => 'Action completed.', 'data' => $result]);
    }

    private function assignJob(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate([
            'rider_id' => ['required', 'integer', 'exists:riders,id'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $rider = Rider::query()->findOrFail($data['rider_id']);
        app(AssignRider::class)->execute($job, $rider, $admin, $data['reason']);

        return ['job_id' => $job->id, 'status' => JobStatus::RIDER_ASSIGNED->value];
    }

    private function reassignJob(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate([
            'rider_id' => ['required', 'integer', 'exists:riders,id'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        app(ReassignRider::class)->execute($job, Rider::query()->findOrFail($data['rider_id']), $admin, $data['reason']);

        return ['job_id' => $job->id, 'rider_id' => $data['rider_id']];
    }

    private function cancelJob(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $before = ['status' => $job->status->value];
        app(CancelJob::class)->execute($job, $admin, $data['reason']);
        app(AuditLogger::class)->record($admin, 'job.cancelled', $job, $before, [
            'status' => JobStatus::CANCELLED->value,
            'reason' => $data['reason'],
        ]);

        return ['job_id' => $job->id, 'status' => JobStatus::CANCELLED->value];
    }

    private function failJob(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $target = match ($job->status) {
            JobStatus::AT_DEPOT => JobStatus::FAILED_PICKUP,
            JobStatus::ARRIVED => JobStatus::FAILED_DELIVERY,
            default => throw ValidationException::withMessages([
                'status' => ['Only jobs at the depot or arrived at destination can be marked failed.'],
            ]),
        };
        $before = ['status' => $job->status->value];
        app(TransitionJobStatus::class)->execute($job, $target, $admin, $data['reason']);
        app(AuditLogger::class)->record($admin, 'job.failed', $job, $before, [
            'status' => $target->value,
            'reason' => $data['reason'],
        ]);

        return ['job_id' => $job->id, 'status' => $target->value];
    }

    private function completeJob(User $admin, Job $job): array
    {
        if ($job->status !== JobStatus::DELIVERED) {
            throw ValidationException::withMessages([
                'status' => ['Only delivered jobs can be marked completed.'],
            ]);
        }

        $before = ['status' => $job->status->value];
        app(TransitionJobStatus::class)->execute($job, JobStatus::COMPLETED, $admin, 'Job marked completed by operations');
        app(AuditLogger::class)->record($admin, 'job.completed', $job, $before, [
            'status' => JobStatus::COMPLETED->value,
        ]);

        return ['job_id' => $job->id, 'status' => JobStatus::COMPLETED->value];
    }

    private function refundJob(Request $request, User $admin, Job $job): array
    {
        return $this->processRefund($request, $admin, $job);
    }

    private function openDispute(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $dispute = app(OpenDispute::class)->execute($job, $admin, $data['reason']);

        return ['dispute_id' => $dispute->id, 'job_id' => $job->id];
    }

    private function addJobNote(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $note = app(CreateJobNote::class)->execute($job, $admin, $data['body']);

        return ['note_id' => $note->id];
    }

    private function approveRider(User $admin, Rider $rider): array
    {
        app(ApproveRider::class)->execute($rider, $admin);

        return ['rider_id' => $rider->id, 'status' => RiderStatus::APPROVED->value];
    }

    private function suspendRider(Request $request, User $admin, Rider $rider): array
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        app(SuspendRider::class)->execute($rider, $admin, $data['reason']);

        return ['rider_id' => $rider->id, 'status' => RiderStatus::SUSPENDED->value];
    }

    private function setAvailability(Request $request, User $admin, Rider $rider): array
    {
        $data = $request->validate(['available' => ['required', 'boolean']]);
        app(SetRiderAvailability::class)->execute($rider, $admin, $data['available']);

        return ['rider_id' => $rider->id, 'available' => $data['available']];
    }

    private function payOut(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:255']]);
        $payout = app(MarkRiderPayoutPaid::class)->execute($job, $admin, $data['reference']);

        return ['payout_id' => $payout->id, 'job_id' => $job->id, 'status' => $payout->status];
    }

    private function refundPayment(Request $request, User $admin, Payment $payment): array
    {
        if ($payment->status !== PaymentStatus::SUCCESS) {
            throw ValidationException::withMessages(['payment' => ['Only successful payments can be refunded.']]);
        }

        return $this->processRefund($request, $admin, $payment->job);
    }

    private function requestRefundDetails(
        Request $request,
        User $admin,
        Refund $refund,
        NotificationService $notificationService,
    ): array {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $refund->loadMissing('job');
        abort_unless($refund->job?->customer_id, 409, 'This refund does not have a customer account.');

        $detailsRequest = RefundDetailsRequest::query()->firstOrNew(['refund_id' => $refund->id]);
        if (in_array($detailsRequest->status, ['requested', 'submitted'], true)) {
            throw ValidationException::withMessages([
                'refund' => ['Bank details have already been requested or submitted for this refund.'],
            ]);
        }

        $previousStatus = $detailsRequest->exists ? $detailsRequest->status : null;
        $detailsRequest->fill([
            'user_id' => $refund->job->customer_id,
            'requested_by' => $admin->id,
            'status' => 'requested',
            'request_note' => $data['reason'],
            'bank_name' => null,
            'account_name' => null,
            'account_number' => null,
            'requested_at' => now(),
            'submitted_at' => null,
        ])->save();

        app(AuditLogger::class)->record($admin, 'refund_details.requested', $detailsRequest, [
            'status' => $previousStatus,
        ], [
            'status' => $detailsRequest->status,
            'refund_id' => $refund->id,
        ]);
        $notificationService->sendCustomerNotification(
            user: User::query()->findOrFail($detailsRequest->user_id),
            title: 'Refund details needed',
            body: 'Please submit your bank details to continue processing your refund.',
            data: ['section' => 'refunds'],
        );

        return [
            'request_id' => $detailsRequest->id,
            'refund_id' => $refund->id,
            'status' => $detailsRequest->status,
        ];
    }

    private function processRefund(Request $request, User $admin, Job $job): array
    {
        $data = $request->validate([
            'amount_kobo' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
            'via_paystack' => ['nullable', 'boolean'],
        ]);
        $refund = app(ProcessRefund::class)->execute(
            $job,
            $admin,
            $data['reason'],
            $data['amount_kobo'] ?? null,
            filter_var($data['via_paystack'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );

        return ['refund_id' => $refund->id, 'job_id' => $job->id, 'amount_kobo' => $refund->amount_kobo];
    }

    private function resolveDispute(Request $request, User $admin, Dispute $dispute): array
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
            'job_outcome' => ['nullable', 'in:completed,cancelled'],
        ]);
        $jobOutcome = isset($data['job_outcome']) && $data['job_outcome'] !== ''
            ? JobStatus::from($data['job_outcome'])
            : null;
        $resolved = app(ResolveDispute::class)->execute($dispute, $admin, $data['note'], $jobOutcome);

        return ['dispute_id' => $resolved->id, 'status' => $resolved->status];
    }

    private function refundDispute(Request $request, User $admin, Dispute $dispute): array
    {
        return $this->processRefund($request, $admin, $dispute->job);
    }

    private function suspendCustomer(Request $request, User $admin, User $customer): array
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $suspended = app(SuspendCustomer::class)->execute($customer, $admin, $data['reason']);

        return ['customer_id' => $suspended->id, 'status' => $suspended->status->value];
    }

    private function createDepot(Request $request, User $admin): array
    {
        $data = $request->validate($this->depotRules());
        $depot = Depot::query()->create($data);
        app(AuditLogger::class)->record($admin, 'depot.created', $depot, null, $depot->only(array_keys($data)));

        return ['id' => $depot->id];
    }

    private function updateDepot(Request $request, User $admin, Depot $depot): array
    {
        $data = $request->validate($this->depotRules());
        $before = $depot->only(array_keys($data));
        $depot->fill($data)->save();
        app(AuditLogger::class)->record($admin, 'depot.updated', $depot, $before, $depot->only(array_keys($data)));

        return ['id' => $depot->id];
    }

    private function toggleDepot(User $admin, Depot $depot): array
    {
        $before = ['is_active' => $depot->is_active];
        $depot->is_active = ! $depot->is_active;
        $depot->save();
        app(AuditLogger::class)->record($admin, 'depot.active_toggled', $depot, $before, ['is_active' => $depot->is_active]);

        return ['id' => $depot->id, 'is_active' => $depot->is_active];
    }

    private function createDistanceBand(Request $request, User $admin): array
    {
        $data = $request->validate($this->distanceBandRules());
        $this->validateDistanceBand($data);
        $band = DistanceBand::query()->create($data);
        app(AuditLogger::class)->record($admin, 'pricing.distance_band_created', $band, null, $band->only(array_keys($data)));

        return ['id' => $band->id];
    }

    private function updateDistanceBand(Request $request, User $admin, DistanceBand $band): array
    {
        $data = $request->validate($this->distanceBandRules());
        $this->validateDistanceBand($data);
        $before = $band->only(array_keys($data));
        $band->fill($data)->save();
        app(AuditLogger::class)->record($admin, 'pricing.distance_band_updated', $band, $before, $band->only(array_keys($data)));

        return ['id' => $band->id];
    }

    private function createSpeedTier(Request $request, User $admin): array
    {
        $data = $request->validate($this->speedTierRules());
        $tier = SpeedTier::query()->create($data);
        app(AuditLogger::class)->record($admin, 'pricing.speed_tier_created', $tier, null, $tier->only(array_keys($data)));

        return ['id' => $tier->id];
    }

    private function updateSpeedTier(Request $request, User $admin, SpeedTier $tier): array
    {
        $data = $request->validate($this->speedTierRules());
        $before = $tier->only(array_keys($data));
        $tier->fill($data)->save();
        app(AuditLogger::class)->record($admin, 'pricing.speed_tier_updated', $tier, $before, $tier->only(array_keys($data)));

        return ['id' => $tier->id];
    }

    private function createSizeTier(Request $request, User $admin): array
    {
        $data = $request->validate($this->sizeTierRules());
        $tier = SizeTier::query()->create($data);
        app(AuditLogger::class)->record($admin, 'pricing.size_tier_created', $tier, null, $tier->only(array_keys($data)));

        return ['id' => $tier->id];
    }

    private function updateSizeTier(Request $request, User $admin, SizeTier $tier): array
    {
        $data = $request->validate($this->sizeTierRules());
        $before = $tier->only(array_keys($data));
        $tier->fill($data)->save();
        app(AuditLogger::class)->record($admin, 'pricing.size_tier_updated', $tier, $before, $tier->only(array_keys($data)));

        return ['id' => $tier->id];
    }

    private function createSetting(Request $request, User $admin): array
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'in:'.implode(',', self::SETTING_KEYS), 'unique:settings,key'],
            'value' => ['required', 'integer', 'min:0'],
        ]);
        $this->validateSettingValue($data['key'], (int) $data['value']);
        $setting = Setting::query()->create($data);
        app(AuditLogger::class)->record($admin, 'pricing.setting_created', $setting, null, $setting->only(['key', 'value']));

        return ['id' => $setting->id];
    }

    private function updateServiceAreas(Request $request, User $admin): array
    {
        $data = $request->validate([
            'areas' => ['present', 'array', 'max:50'],
            'areas.*.name' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'areas.*.coordinates' => ['required', 'array', 'min:3', 'max:100'],
            'areas.*.coordinates.*' => ['required', 'array', 'size:2'],
            'areas.*.coordinates.*.0' => ['required', 'numeric', 'between:-90,90'],
            'areas.*.coordinates.*.1' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $deliveryAreas = app(DeliveryAreaService::class);
        $areas = $deliveryAreas->normalizeAreas($data['areas']);
        $setting = Setting::query()->firstOrNew(['key' => DeliveryAreaService::SETTING_KEY]);
        $before = $setting->exists ? $setting->value : null;
        $setting->value = json_encode($areas, JSON_THROW_ON_ERROR);
        $setting->save();
        app(AuditLogger::class)->record(
            $admin,
            'service_areas.updated',
            $setting,
            $before === null ? null : ['value' => $before],
            ['value' => $setting->value],
        );

        return ['area_count' => count($areas)];
    }

    private function saveGoogleMapsBrowserKey(Request $request, User $admin): array
    {
        $data = $request->validate([
            'api_key' => ['required', 'string', 'min:20', 'max:255'],
        ]);
        $apiKey = $this->validatedIntegrationKey($data['api_key'], 'api_key');
        $credentials = app(IntegrationCredentialService::class);
        $wasConfigured = $credentials->googleMapsBrowserKey() !== null;
        DB::transaction(function () use ($admin, $apiKey, $credentials, $wasConfigured): void {
            $credentials->saveGoogleMapsBrowserKey($apiKey);
            $this->recordCredentialUpdate(
                $admin,
                'google_maps.browser_key_updated',
                IntegrationCredentialService::GOOGLE_MAPS_BROWSER_KEY,
                ['configured' => $wasConfigured],
                ['configured' => true],
            );
        });

        return ['configured' => true];
    }

    private function saveGoogleMapsRoutesKey(Request $request, User $admin): array
    {
        $data = $request->validate([
            'api_key' => ['required', 'string', 'min:20', 'max:255'],
        ]);
        $apiKey = $this->validatedIntegrationKey($data['api_key'], 'api_key');
        $credentials = app(IntegrationCredentialService::class);
        $wasConfigured = $credentials->googleMapsRoutesKey() !== null;
        DB::transaction(function () use ($admin, $apiKey, $credentials, $wasConfigured): void {
            $credentials->saveGoogleMapsRoutesKey($apiKey);
            $this->recordCredentialUpdate(
                $admin,
                'google_maps.routes_key_updated',
                IntegrationCredentialService::GOOGLE_MAPS_ROUTES_KEY,
                ['configured' => $wasConfigured],
                ['configured' => true],
            );
        });

        return ['configured' => true];
    }

    private function saveGoogleSignInClientIds(Request $request, User $admin): array
    {
        $data = $request->validate([
            'client_id_web' => ['required', 'string', 'min:20', 'max:255'],
            'client_id_android' => ['nullable', 'string', 'min:20', 'max:255'],
            'client_id_ios' => ['nullable', 'string', 'min:20', 'max:255'],
        ]);
        $clientIds = [
            'web' => $this->validatedGoogleClientId($data['client_id_web'], 'client_id_web'),
            'android' => $this->validatedGoogleClientId($data['client_id_android'] ?? '', 'client_id_android'),
            'ios' => $this->validatedGoogleClientId($data['client_id_ios'] ?? '', 'client_id_ios'),
        ];
        $credentials = app(IntegrationCredentialService::class);
        $before = array_map(fn ($clientId): bool => $this->configuredIntegrationValue($clientId), $credentials->googleClientIds());

        DB::transaction(function () use ($admin, $clientIds, $credentials, $before): void {
            $credentials->saveGoogleClientIds($clientIds['web'], $clientIds['android'], $clientIds['ios']);
            $this->recordCredentialUpdate(
                $admin,
                'google_signin.client_ids_updated',
                IntegrationCredentialService::GOOGLE_SIGNIN_WEB_CLIENT_ID,
                $before,
                array_map(fn ($clientId): bool => $this->configuredIntegrationValue($clientId), $clientIds),
            );
        });

        return ['configured' => true];
    }

    private function savePaystackKeys(Request $request, User $admin): array
    {
        $credentials = app(IntegrationCredentialService::class);
        $hasStoredSecret = $credentials->hasStoredPaystackSecretKey();

        $data = $request->validate([
            'public_key' => ['required', 'string', 'min:20', 'max:255'],
            'secret_key' => [$hasStoredSecret ? 'nullable' : 'required', 'string', 'min:20', 'max:255'],
        ]);
        $publicKey = $this->validatedIntegrationKey($data['public_key'], 'public_key');
        $secretKeyInput = isset($data['secret_key']) ? trim((string) $data['secret_key']) : '';
        $secretKey = $secretKeyInput !== ''
            ? $this->validatedIntegrationKey($secretKeyInput, 'secret_key')
            : null;
        $before = [
            'public_key_configured' => $credentials->paystackPublicKey() !== null,
            'secret_key_configured' => $credentials->paystackSecretKey() !== null,
        ];
        DB::transaction(function () use ($admin, $credentials, $publicKey, $secretKey, $before): void {
            $credentials->savePaystackKeys($publicKey, $secretKey);
            $this->recordCredentialUpdate(
                $admin,
                'paystack.credentials_updated',
                IntegrationCredentialService::PAYSTACK_PUBLIC_KEY,
                $before,
                ['public_key_configured' => true, 'secret_key_configured' => true],
            );
        });

        return ['configured' => true];
    }

    private function saveBrevoEmailSettings(Request $request, User $admin): array
    {
        $credentials = app(IntegrationCredentialService::class);
        $hasStoredApiKey = $credentials->brevoApiKey() !== null;

        $data = $request->validate([
            'api_key' => [$hasStoredApiKey ? 'nullable' : 'required', 'string', 'min:20', 'max:255'],
            'sender_email' => ['required', 'email:rfc', 'max:254'],
            'sender_name' => ['required', 'string', 'max:100'],
        ]);
        $apiKeyInput = isset($data['api_key']) ? trim((string) $data['api_key']) : '';
        $apiKey = $apiKeyInput !== ''
            ? $this->validatedIntegrationKey($apiKeyInput, 'api_key')
            : null;
        $senderEmail = strtolower(trim($data['sender_email']));
        $senderName = trim($data['sender_name']);
        $before = [
            'api_key_configured' => $credentials->brevoApiKey() !== null,
            'sender_email_configured' => $credentials->brevoSenderEmail() !== null,
            'sender_name_configured' => $credentials->brevoSenderName() !== null,
        ];

        DB::transaction(function () use ($admin, $apiKey, $senderEmail, $senderName, $credentials, $before): void {
            $credentials->saveBrevoEmailSettings($apiKey, $senderEmail, $senderName);
            $this->recordCredentialUpdate(
                $admin,
                'brevo.email_settings_updated',
                IntegrationCredentialService::BREVO_API_KEY,
                $before,
                [
                    'api_key_configured' => true,
                    'sender_email_configured' => true,
                    'sender_name_configured' => true,
                ],
            );
        });

        return ['configured' => true];
    }

    private function validatedIntegrationKey(string $value, string $field): string
    {
        $key = trim($value);

        if (strlen($key) < 20 || strlen($key) > 255) {
            throw ValidationException::withMessages([
                $field => ['Enter a valid API key.'],
            ]);
        }

        return $key;
    }

    private function validatedGoogleClientId(string $value, string $field): string
    {
        $clientId = trim($value);

        if ($clientId !== '' && (strlen($clientId) < 20 || strlen($clientId) > 255)) {
            throw ValidationException::withMessages([
                $field => ['Enter a valid Google OAuth client ID.'],
            ]);
        }

        return $clientId;
    }

    private function configuredIntegrationValue(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private function recordCredentialUpdate(
        User $admin,
        string $action,
        string $settingKey,
        array $before,
        array $after,
    ): void {
        $setting = Setting::query()->where('key', $settingKey)->firstOrFail();
        app(AuditLogger::class)->record($admin, $action, $setting, $before, $after);
    }

    private function updateSetting(Request $request, User $admin, Setting $setting): array
    {
        abort_unless(in_array($setting->key, self::SETTING_KEYS, true), 404);
        $data = $request->validate(['value' => ['required', 'integer', 'min:0']]);
        $this->validateSettingValue($setting->key, (int) $data['value']);
        $before = $setting->only(['key', 'value']);
        $setting->value = (string) $data['value'];
        $setting->save();
        app(AuditLogger::class)->record($admin, 'pricing.setting_updated', $setting, $before, $setting->only(['key', 'value']));

        return ['id' => $setting->id];
    }

    private function updateBrandingAsset(Request $request, User $admin, string $kind): array
    {
        $assets = [
            'project-icon' => [
                'field' => 'project_icon',
                'setting' => 'admin_project_icon_path',
                'audit_action' => 'branding.project_icon_updated',
            ],
            'favicon' => [
                'field' => 'favicon',
                'setting' => 'admin_favicon_path',
                'audit_action' => 'branding.favicon_updated',
            ],
        ];
        $asset = $assets[$kind] ?? throw new NotFoundHttpException;
        $data = $request->validate([
            $asset['field'] => [
                'required',
                'image',
                'mimes:png',
                'max:2048',
                'dimensions:min_width=64,min_height=64,max_width=1024,max_height=1024,ratio=1/1',
            ],
        ]);

        $disk = Storage::disk('private');
        $setting = Setting::query()->firstOrNew(['key' => $asset['setting']]);
        $oldPath = $setting->value;
        $newPath = $disk->putFileAs('admin/branding', $data[$asset['field']], Str::uuid().'.png');

        if (! is_string($newPath) || $newPath === '') {
            throw new \RuntimeException('The branding image could not be stored.');
        }

        $setting->value = $newPath;
        $setting->save();
        app(AuditLogger::class)->record(
            $admin,
            $asset['audit_action'],
            $setting,
            $oldPath ? ['path' => $oldPath] : null,
            ['path' => $newPath],
        );

        if (is_string($oldPath) && $oldPath !== $newPath && $disk->exists($oldPath) && ! $disk->delete($oldPath)) {
            throw new \RuntimeException('The previous branding image could not be removed.');
        }

        return [
            'kind' => $kind,
            'url' => '/admin/branding-assets/'.($kind === 'project-icon' ? 'icon' : 'favicon'),
        ];
    }

    private function createAdmin(Request $request, User $actor): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ]);

        $admin = new User;
        $admin->name = $data['name'];
        $admin->email = $data['email'];
        $admin->google_id = 'admin:'.Str::uuid();
        $admin->password = $data['password'];
        $admin->forceFill(['role' => UserRole::ADMIN, 'status' => UserStatus::ACTIVE]);
        $admin->save();
        app(AuditLogger::class)->record($actor, 'admin.created', $admin, null, [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => $admin->role->value,
            'status' => $admin->status->value,
        ]);

        return ['id' => $admin->id];
    }

    private function updateAdmin(Request $request, User $actor, User $target): array
    {
        abort_unless($target->role === UserRole::ADMIN, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$target->id],
        ]);
        $before = $target->only(['name', 'email']);
        $target->fill($data)->save();
        app(AuditLogger::class)->record($actor, 'admin.updated', $target, $before, $target->only(['name', 'email']));

        return ['id' => $target->id];
    }

    private function setAdminStatus(Request $request, User $actor, User $target): array
    {
        abort_unless($target->role === UserRole::ADMIN, 404);
        $data = $request->validate(['status' => ['required', 'in:active,suspended']]);
        $updated = app(SetAdminStatus::class)->execute($target, $actor, UserStatus::from($data['status']));

        return ['id' => $updated->id, 'status' => $updated->status->value];
    }

    private function depotRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:255'],
            'address_text' => ['required', 'string', 'max:2000'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function distanceBandRules(): array
    {
        return [
            'min_km' => ['required', 'numeric', 'min:0', 'max:9999.99'],
            'max_km' => ['required', 'numeric', 'min:0', 'max:9999.99'],
            'fee_kobo' => ['required', 'integer', 'min:0'],
        ];
    }

    private function speedTierRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'fee_kobo' => ['required', 'integer', 'min:0'],
            'sla_minutes' => ['required', 'integer', 'min:1'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function sizeTierRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'fee_kobo' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:2000'],
            'max_weight_kg' => ['nullable', 'numeric', 'gt:0', 'max:9999.99'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function validateDistanceBand(array $data): void
    {
        if ((float) $data['min_km'] >= (float) $data['max_km']) {
            throw ValidationException::withMessages(['max_km' => ['Maximum distance must be greater than minimum distance.']]);
        }
    }

    private function validateSettingValue(string $key, int $value): void
    {
        if ($key === 'commission_percent' && $value > 100) {
            throw ValidationException::withMessages(['value' => ['Commission must be between 0 and 100 percent.']]);
        }
    }

    private function job(?string $id): Job
    {
        return Job::query()->findOrFail($this->requiredId($id));
    }

    private function rider(?string $id): Rider
    {
        return Rider::query()->findOrFail($this->requiredId($id));
    }

    private function payment(?string $id): Payment
    {
        return Payment::query()->findOrFail($this->requiredId($id));
    }

    private function refund(?string $id): Refund
    {
        return Refund::query()->findOrFail($this->requiredId($id));
    }

    private function dispute(?string $id): Dispute
    {
        return Dispute::query()->findOrFail($this->requiredId($id));
    }

    private function depot(?string $id): Depot
    {
        return Depot::query()->findOrFail($this->requiredId($id));
    }

    private function distanceBand(?string $id): DistanceBand
    {
        return DistanceBand::query()->findOrFail($this->requiredId($id));
    }

    private function speedTier(?string $id): SpeedTier
    {
        return SpeedTier::query()->findOrFail($this->requiredId($id));
    }

    private function sizeTier(?string $id): SizeTier
    {
        return SizeTier::query()->findOrFail($this->requiredId($id));
    }

    private function setting(?string $id): Setting
    {
        return Setting::query()->findOrFail($this->requiredId($id));
    }

    private function user(?string $id): User
    {
        return User::query()->findOrFail($this->requiredId($id));
    }

    private function requiredId(?string $id): int
    {
        abort_unless($id !== null && ctype_digit($id), 404);

        return (int) $id;
    }
}
