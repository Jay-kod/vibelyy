<?php

namespace App\Http\Controllers\Admin;

use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Http\Requests\Admin\ListDashboardActivityRequest;
use App\Models\AuditLog;
use App\Models\Depot;
use App\Models\Dispute;
use App\Models\DistanceBand;
use App\Models\Job;
use App\Models\KycSubmission;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundDetailsRequest;
use App\Models\Rider;
use App\Models\RiderPayout;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Admin\DashboardMetrics;
use App\Services\Admin\IntegrationHealthService;
use App\Services\AppContentService;
use App\Services\Pricing\DeliveryAreaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

class AdminDataController
{
    public function index(Request $request, string $section): JsonResponse
    {
        abort_unless(in_array($section, [
            'dashboard',
            'jobs',
            'assign-queue',
            'riders',
            'payouts',
            'payments',
            'refunds',
            'webhooks',
            'disputes',
            'customers',
            'depots',
            'service-areas',
            'integrations',
            'email-api',
            'pricing',
            'branding',
            'app-content',
            'admins',
            'audit-logs',
            'notifications',
            'kyc',
            'admin-security',
        ], true), 404);

        return response()->json(match ($section) {
            'dashboard' => $this->dashboard(),
            'jobs' => $this->jobs($request),
            'assign-queue' => $this->assignQueue(),
            'riders' => $this->riders(),
            'payouts' => $this->payouts(),
            'payments' => $this->payments(),
            'refunds' => $this->refunds(),
            'webhooks' => $this->webhooks(),
            'disputes' => $this->disputes(),
            'customers' => $this->customers(),
            'depots' => $this->depots(),
            'service-areas' => $this->serviceAreas(),
            'integrations' => app(IntegrationHealthService::class)->adminOverview(),
            'email-api' => app(IntegrationHealthService::class)->emailApiOverview(),
            'pricing' => $this->pricing(),
            'branding' => $this->branding(),
            'app-content' => app(AppContentService::class)->adminData(),
            'admins' => $this->admins(),
            'audit-logs' => $this->auditLogs(),
            'notifications' => $this->notifications($request),
            'kyc' => $this->kyc(),
            'admin-security' => [
                'title' => 'Admin security',
                'credential_count' => $request->user()->webauthnCredentials()->count(),
            ],
        });
    }

    public function dashboardActivity(ListDashboardActivityRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $search = trim($filters['search'] ?? '');

        $auditEvents = DB::table('audit_logs as audit')
            ->leftJoin('users as actors', 'actors.id', '=', 'audit.actor_id')
            ->selectRaw("'admin_audit' as event_type, audit.id as event_id, audit.created_at as occurred_at, COALESCE(actors.name, 'System') as actor, audit.action as title, audit.subject_type as subject, audit.subject_id as subject_id, NULL as from_status, NULL as to_status");

        $jobStatusEvents = DB::table('job_status_history as history')
            ->join('jobs', 'jobs.id', '=', 'history.job_id')
            ->leftJoin('users as actors', 'actors.id', '=', 'history.actor_id')
            ->selectRaw("'job_status' as event_type, history.id as event_id, history.created_at as occurred_at, COALESCE(actors.name, 'System') as actor, 'Job status updated' as title, jobs.reference as subject, NULL as subject_id, history.from_status as from_status, history.to_status as to_status");

        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $auditEvents->where(function ($query) use ($pattern): void {
                $query->where('audit.action', 'like', $pattern)
                    ->orWhere('audit.subject_type', 'like', $pattern)
                    ->orWhere('audit.subject_id', 'like', $pattern)
                    ->orWhere('actors.name', 'like', $pattern);
            });
            $jobStatusEvents->where(function ($query) use ($pattern): void {
                $query->where('jobs.reference', 'like', $pattern)
                    ->orWhere('history.from_status', 'like', $pattern)
                    ->orWhere('history.to_status', 'like', $pattern)
                    ->orWhere('actors.name', 'like', $pattern);
            });
        }

        $activity = $auditEvents->unionAll($jobStatusEvents);
        $events = DB::query()
            ->fromSub($activity, 'activity')
            ->orderByDesc('occurred_at')
            ->orderBy('event_type')
            ->orderByDesc('event_id')
            ->paginate($filters['per_page'] ?? 20, ['*'], 'page', $filters['page'] ?? 1);

        return response()->json([
            'data' => collect($events->items())->map(fn (object $event): array => [
                'id' => $event->event_type.':'.$event->event_id,
                'type' => $event->event_type,
                'occurred_at' => $event->occurred_at,
                'actor' => $event->actor,
                'title' => $event->title,
                'description' => $event->event_type === 'job_status'
                    ? $event->subject.': '.ucfirst(str_replace('_', ' ', $event->from_status ?? 'new')).' -> '.ucfirst(str_replace('_', ' ', $event->to_status))
                    : class_basename($event->subject).' #'.$event->subject_id,
            ])->values(),
            'current_page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'per_page' => $events->perPage(),
            'total' => $events->total(),
        ]);
    }

    public function notificationCount(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markNotificationRead(Request $request, string $notificationId): JsonResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        $notification->markAsRead();

        return response()->json([
            'id' => $notification->id,
            'read_at' => $notification->read_at?->toISOString(),
        ]);
    }

    public function jobDetail(Job $job): JsonResponse
    {
        $job->load([
            'customer:id,name,email,phone',
            'rider:id,name,email,phone',
            'depot',
            'sizeTier',
            'verifiedSizeTier',
            'priceLines',
            'statusHistory.actor:id,name',
            'photos',
            'payments.refunds',
            'notes.author:id,name',
            'disputes',
        ]);

        return response()->json([
            'job' => $this->serializeJob($job),
            'load_verification' => $job->load_approval_status !== null ? [
                'quoted_size' => $job->sizeTier?->name,
                'verified_size' => $job->verifiedSizeTier?->name,
                'verified_weight_kg' => $job->verified_weight_kg !== null ? (float) $job->verified_weight_kg : null,
                'adjustment_kobo' => (int) $job->load_adjustment_kobo,
                'approval_status' => $job->load_approval_status,
                'note' => $job->load_verification_note,
                'verified_at' => $job->load_verified_at?->toIso8601String(),
                'decided_at' => $job->load_approval_decided_at?->toIso8601String(),
            ] : null,
            'timeline' => $job->statusHistory->map(fn ($item): array => [
                'status' => $item->to_status->value,
                'at' => $item->created_at?->toIso8601String(),
                'actor' => $item->actor?->name ?? 'System',
                'note' => $item->note,
            ])->values(),
            'price_lines' => $job->priceLines->map(fn ($line): array => [
                'label' => $line->label,
                'amount_kobo' => $line->amount_kobo,
            ])->values(),
            'photos' => $job->photos->map(fn ($photo): array => [
                'type' => $photo->type->value,
                'url' => $photo->getTemporaryUrl(15),
                'created_at' => $photo->created_at?->toIso8601String(),
            ])->values(),
            'payments' => $job->payments->map(fn (Payment $payment): array => [
                'reference' => $payment->reference,
                'status' => $payment->status->value,
                'amount_kobo' => $payment->amount_kobo,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'refunds' => $payment->refunds->map(fn (Refund $refund): array => [
                    'amount_kobo' => $refund->amount_kobo,
                    'status' => $refund->status,
                    'reason' => $refund->reason,
                ])->values(),
            ])->values(),
            'pin_attempts' => $job->pin_attempts,
            'notes' => $job->notes->map(fn ($note): array => [
                'author' => $note->author?->name,
                'body' => $note->body,
                'created_at' => $note->created_at?->toIso8601String(),
            ])->values(),
            'disputes' => $job->disputes->map(fn (Dispute $dispute): array => [
                'id' => $dispute->id,
                'status' => $dispute->status,
                'reason' => $dispute->reason,
                'resolution_note' => $dispute->resolution_note,
            ])->values(),
        ]);
    }

    public function customerDetail(Request $request, User $customer): JsonResponse
    {
        abort_unless($customer->role === UserRole::CUSTOMER, 404);
        $customer->loadCount('customerJobs');
        $jobIds = $customer->customerJobs()->select('id');
        $jobsPage = $customer->customerJobs()
            ->with([
                'rider:id,name',
                'depot:id,name',
                'statusHistory.actor:id,name',
                'payments.refunds.detailsRequest',
                'disputes.opener:id,name',
                'disputes.resolver:id,name',
                'notes.author:id,name',
            ])
            ->latest()
            ->paginate(20, ['*'], 'jobs_page', max(1, $request->integer('jobs_page', 1)));
        $jobs = $jobsPage->getCollection();
        $kycSubmissions = $customer->kycSubmissions()
            ->with('reviewer:id,name')
            ->latest('id')
            ->get();
        $refundDetailsRequests = $customer->refundDetailsRequests()
            ->with('refund.job:id,reference')
            ->latest()
            ->get();
        $kycStatus = $kycSubmissions->first()?->status;
        $openRefundDetailsRequests = $refundDetailsRequests->where('status', 'requested')->count();
        $refundIds = Refund::query()->whereIn('job_id', clone $jobIds)->select('id');
        $disputeIds = Dispute::query()->whereIn('job_id', clone $jobIds)->select('id');
        $kycIds = $kycSubmissions->pluck('id');
        $refundDetailsRequestIds = $refundDetailsRequests->pluck('id');
        $auditSubjects = [
            [User::class, collect([$customer->id])],
            [Job::class, $jobIds],
            [KycSubmission::class, $kycIds],
            [Refund::class, $refundIds],
            [Dispute::class, $disputeIds],
            [RefundDetailsRequest::class, $refundDetailsRequestIds],
        ];
        $auditLogsPage = AuditLog::query()
            ->with('actor:id,name')
            ->where(function (Builder $query) use ($auditSubjects): void {
                foreach ($auditSubjects as [$modelClass, $ids]) {
                    $query->orWhere(function (Builder $subjectQuery) use ($modelClass, $ids): void {
                        $subjectQuery
                            ->where('subject_type', (new $modelClass)->getMorphClass())
                            ->whereIn('subject_id', $ids);
                    });
                }

            })
            ->latest('created_at')
            ->paginate(50, ['*'], 'audit_page', max(1, $request->integer('audit_page', 1)));
        $auditLogs = $auditLogsPage->getCollection();
        $notificationsPage = $customer->notifications()
            ->latest()
            ->paginate(50, ['*'], 'notifications_page', max(1, $request->integer('notifications_page', 1)));
        $notifications = $notificationsPage->getCollection();

        return response()->json([
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'avatar_url' => $customer->profilePhotoUrl(),
                'phone' => $customer->phone,
                'status' => $customer->status->value,
                'created_at' => $customer->created_at?->toIso8601String(),
                'profile_completed_at' => $customer->profile_completed_at?->toIso8601String(),
                'email_verified' => $customer->email_verified_at !== null,
                'email_verified_at' => $customer->email_verified_at?->toIso8601String(),
                'phone_verified' => $customer->phone_verified_at !== null,
                'phone_verified_at' => $customer->phone_verified_at?->toIso8601String(),
                'kyc_status' => $kycStatus,
                'open_refund_details_requests' => $openRefundDetailsRequests,
                'notification_preferences' => [
                    'delivery_updates' => ($customer->notification_preferences['delivery_updates'] ?? true) === true,
                ],
                'needs_action' => $customer->profile_completed_at === null
                    || $customer->email_verified_at === null
                    || $customer->phone_verified_at === null
                    || in_array($kycStatus, ['pending', 'rejected'], true)
                    || $openRefundDetailsRequests > 0,
            ],
            'kyc_submissions' => $kycSubmissions->map(fn (KycSubmission $submission): array => [
                'id' => $submission->id,
                'id_type' => $submission->id_type,
                'id_last_four' => substr((string) $submission->id_number, -4),
                'status' => $submission->status,
                'consented_at' => $submission->consented_at?->toIso8601String(),
                'consent_version' => $submission->consent_version,
                'submitted_at' => $submission->created_at?->toIso8601String(),
                'reviewed_at' => $submission->reviewed_at?->toIso8601String(),
                'reviewer' => $submission->reviewer?->name,
                'review_note' => $submission->review_note,
            ])->values(),
            'saved_places' => $customer->savedPlaces()
                ->latest()
                ->get(['id', 'label', 'address', 'landmark', 'latitude', 'longitude', 'is_default', 'created_at'])
                ->map(fn ($place): array => [
                    'id' => $place->id,
                    'label' => $place->label,
                    'address' => $place->address,
                    'landmark' => $place->landmark,
                    'latitude' => $place->latitude,
                    'longitude' => $place->longitude,
                    'is_default' => $place->is_default,
                    'created_at' => $place->created_at?->toIso8601String(),
                ])
                ->values(),
            'device_sessions' => $customer->tokens()
                ->latest()
                ->get(['id', 'name', 'last_used_at', 'created_at'])
                ->map(fn ($token): array => [
                    'name' => $token->name,
                    'last_used_at' => $token->last_used_at?->toIso8601String(),
                    'created_at' => $token->created_at?->toIso8601String(),
                ])
                ->values(),
            'push_devices' => $customer->deviceTokens()
                ->latest('last_used_at')
                ->get(['id', 'platform', 'last_used_at', 'created_at'])
                ->map(fn ($device): array => [
                    'id' => $device->id,
                    'platform' => $device->platform,
                    'last_used_at' => $device->last_used_at?->toIso8601String(),
                    'created_at' => $device->created_at?->toIso8601String(),
                ])
                ->values(),
            'refund_details_requests' => $refundDetailsRequests->map(fn (RefundDetailsRequest $detailsRequest): array => [
                'id' => $detailsRequest->id,
                'refund_id' => $detailsRequest->refund_id,
                'job_reference' => $detailsRequest->refund?->job?->reference,
                'status' => $detailsRequest->status,
                'request_note' => $detailsRequest->request_note,
                'requested_at' => $detailsRequest->requested_at?->toIso8601String(),
                'submitted_at' => $detailsRequest->submitted_at?->toIso8601String(),
            ])->values(),
            'notifications' => $notifications
                ->map(fn ($notification): array => [
                    'id' => $notification->id,
                    'title' => $notification->data['title'] ?? 'Pikit update',
                    'body' => $notification->data['body'] ?? '',
                    'data' => $notification->data['data'] ?? [],
                    'read_at' => $notification->read_at?->toIso8601String(),
                    'created_at' => $notification->created_at?->toIso8601String(),
                ])
                ->values(),
            'notifications_pagination' => [
                'current_page' => $notificationsPage->currentPage(),
                'last_page' => $notificationsPage->lastPage(),
                'total' => $notificationsPage->total(),
            ],
            'audit_logs' => $auditLogs->map(fn (AuditLog $log): array => [
                'action' => $log->action,
                'actor' => $log->actor?->name ?? 'System',
                'before' => $log->before_values,
                'after' => $log->after_values,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values(),
            'audit_logs_pagination' => [
                'current_page' => $auditLogsPage->currentPage(),
                'last_page' => $auditLogsPage->lastPage(),
                'total' => $auditLogsPage->total(),
            ],
            'jobs' => $jobs->map(fn (Job $job): array => [
                'id' => $job->id,
                'reference' => $job->reference,
                'status' => $job->status->value,
                'rider' => $job->rider?->name,
                'depot' => $job->depot?->name,
                'waybill_number' => $job->waybill_number,
                'goods_description' => $job->goods_description,
                'collector_name' => $job->collector_name,
                'collector_phone' => $job->collector_phone,
                'dropoff_address' => $job->dropoff_address,
                'dropoff_landmark' => $job->dropoff_landmark,
                'receiver_name' => $job->receiver_name,
                'receiver_phone' => $job->receiver_phone,
                'total_kobo' => $job->total_kobo,
                'cancel_reason' => $job->cancel_reason,
                'failure_reason' => $job->failure_reason,
                'created_at' => $job->created_at?->toIso8601String(),
                'status_history' => $job->statusHistory->map(fn ($history): array => [
                    'status' => $history->to_status->value,
                    'actor' => $history->actor?->name ?? 'System',
                    'note' => $history->note,
                    'created_at' => $history->created_at?->toIso8601String(),
                ])->values(),
                'payments' => $job->payments->map(fn (Payment $payment): array => [
                    'reference' => $payment->reference,
                    'status' => $payment->status->value,
                    'provider' => $payment->provider,
                    'channel' => $payment->channel,
                    'amount_kobo' => $payment->amount_kobo,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                    'refunds' => $payment->refunds->map(fn (Refund $refund): array => [
                        'amount_kobo' => $refund->amount_kobo,
                        'status' => $refund->status,
                        'reason' => $refund->reason,
                        'created_at' => $refund->created_at?->toIso8601String(),
                    ])->values(),
                ])->values(),
                'disputes' => $job->disputes->map(fn (Dispute $dispute): array => [
                    'status' => $dispute->status,
                    'reason' => $dispute->reason,
                    'resolution_note' => $dispute->resolution_note,
                    'opened_by' => $dispute->opener?->name,
                    'resolved_by' => $dispute->resolver?->name,
                    'resolved_at' => $dispute->resolved_at?->toIso8601String(),
                ])->values(),
                'notes' => $job->notes->map(fn ($note): array => [
                    'author' => $note->author?->name,
                    'body' => $note->body,
                    'created_at' => $note->created_at?->toIso8601String(),
                ])->values(),
            ])->values(),
            'jobs_pagination' => [
                'current_page' => $jobsPage->currentPage(),
                'last_page' => $jobsPage->lastPage(),
                'total' => $jobsPage->total(),
            ],
        ]);
    }

    public function riderActivity(Request $request, Rider $rider): JsonResponse
    {
        $userId = (int) $rider->user_id;
        $jobMorph = (new Job)->getMorphClass();
        $riderMorph = $rider->getMorphClass();
        $userMorph = (new User)->getMorphClass();

        $currentJobIds = DB::table('jobs')
            ->where('rider_id', $userId)
            ->select('id');
        $assignmentJobIds = DB::table('audit_logs')
            ->where('subject_type', $jobMorph)
            ->whereIn('action', ['job.rider_assigned', 'job.rider_reassigned'])
            ->where(function ($query) use ($userId): void {
                $query->where('after_values->rider_id', $userId)
                    ->orWhere('before_values->rider_id', $userId);
            })
            ->selectRaw('subject_id as id');
        $jobIds = $currentJobIds->union($assignmentJobIds);

        $riderAuditEvents = DB::table('audit_logs as audit')
            ->leftJoin('users as actors', 'actors.id', '=', 'audit.actor_id')
            ->where(function ($query) use ($riderMorph, $rider, $userMorph, $userId): void {
                $query->where(function ($subject) use ($riderMorph, $rider): void {
                    $subject->where('audit.subject_type', $riderMorph)
                        ->where('audit.subject_id', $rider->id);
                })->orWhere(function ($subject) use ($userMorph, $userId): void {
                    $subject->where('audit.subject_type', $userMorph)
                        ->where('audit.subject_id', $userId);
                });
            })
            ->selectRaw("'admin_action' as event_type, audit.id as event_id, audit.created_at as occurred_at, COALESCE(actors.name, 'System') as actor, audit.action as title, NULL as reference, NULL as from_status, NULL as to_status, audit.after_values as details, NULL as amount_kobo");

        $assignmentEvents = DB::table('audit_logs as audit')
            ->join('jobs', 'jobs.id', '=', 'audit.subject_id')
            ->leftJoin('users as actors', 'actors.id', '=', 'audit.actor_id')
            ->where('audit.subject_type', $jobMorph)
            ->whereIn('audit.action', ['job.rider_assigned', 'job.rider_reassigned'])
            ->where(function ($query) use ($userId): void {
                $query->where('audit.after_values->rider_id', $userId)
                    ->orWhere('audit.before_values->rider_id', $userId);
            })
            ->selectRaw("'assignment' as event_type, audit.id as event_id, audit.created_at as occurred_at, COALESCE(actors.name, 'System') as actor, audit.action as title, jobs.reference as reference, NULL as from_status, NULL as to_status, audit.after_values as details, NULL as amount_kobo");

        $profileEvent = DB::table('riders as profiles')
            ->join('users as rider_users', 'rider_users.id', '=', 'profiles.user_id')
            ->where('profiles.id', $rider->id)
            ->whereNotExists(function ($query) use ($riderMorph, $rider): void {
                $query->selectRaw('1')
                    ->from('audit_logs')
                    ->where('subject_type', $riderMorph)
                    ->where('subject_id', $rider->id)
                    ->where('action', 'rider.created');
            })
            ->selectRaw("'profile' as event_type, profiles.id as event_id, profiles.created_at as occurred_at, COALESCE(rider_users.name, 'Rider') as actor, 'rider.profile_submitted' as title, NULL as reference, NULL as from_status, NULL as to_status, NULL as details, NULL as amount_kobo");

        $jobStatusEvents = DB::table('job_status_history as history')
            ->join('jobs', 'jobs.id', '=', 'history.job_id')
            ->leftJoin('users as actors', 'actors.id', '=', 'history.actor_id')
            ->whereIn('history.job_id', $jobIds)
            ->selectRaw("'job_status' as event_type, history.id as event_id, history.created_at as occurred_at, COALESCE(actors.name, 'System') as actor, 'Job status changed' as title, jobs.reference as reference, history.from_status as from_status, history.to_status as to_status, NULL as details, NULL as amount_kobo");

        $photoEvents = DB::table('job_photos as photos')
            ->join('jobs', 'jobs.id', '=', 'photos.job_id')
            ->leftJoin('users as actors', 'actors.id', '=', 'photos.taken_by')
            ->where('photos.taken_by', $userId)
            ->whereIn('photos.job_id', $jobIds)
            ->selectRaw("'photo' as event_type, photos.id as event_id, photos.created_at as occurred_at, COALESCE(actors.name, 'System') as actor, 'Job evidence uploaded' as title, jobs.reference as reference, NULL as from_status, photos.type as to_status, NULL as details, NULL as amount_kobo");

        $payoutEvents = DB::table('rider_payouts as payouts')
            ->join('jobs', 'jobs.id', '=', 'payouts.job_id')
            ->leftJoin('users as actors', 'actors.id', '=', 'payouts.paid_by')
            ->where('payouts.rider_id', $userId)
            ->selectRaw("'payout' as event_type, payouts.id as event_id, COALESCE(payouts.paid_at, payouts.created_at) as occurred_at, COALESCE(actors.name, 'System') as actor, 'Rider payout recorded' as title, jobs.reference as reference, NULL as from_status, payouts.status as to_status, payouts.note as details, payouts.amount_kobo as amount_kobo");

        $activity = $riderAuditEvents
            ->unionAll($assignmentEvents)
            ->unionAll($profileEvent)
            ->unionAll($jobStatusEvents)
            ->unionAll($photoEvents)
            ->unionAll($payoutEvents);
        $page = DB::query()
            ->fromSub($activity, 'activity')
            ->orderByDesc('occurred_at')
            ->orderBy('event_type')
            ->orderByDesc('event_id')
            ->paginate(
                min(max($request->integer('per_page', 20), 1), 100),
                ['*'],
                'page',
                max($request->integer('page', 1), 1),
            );

        return response()->json([
            'rider' => [
                'id' => $rider->id,
                'name' => $rider->user?->name,
                'email' => $rider->user?->email,
                'status' => $rider->status->value,
            ],
            'data' => collect($page->items())->map(fn (object $event): array => $this->serializeRiderActivity($event))->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    private function serializeRiderActivity(object $event): array
    {
        $details = is_string($event->details) ? json_decode($event->details, true) : null;
        $details = is_array($details) ? $details : [];
        $title = match ($event->title) {
            'rider.created' => 'Rider account created',
            'rider.profile_submitted' => 'Rider profile submitted',
            'rider.approved' => 'Rider approved',
            'rider.suspended' => 'Rider suspended',
            'rider.marked_available' => 'Rider marked available',
            'rider.marked_unavailable' => 'Rider marked unavailable',
            'rider.password_reset_requested' => 'Password reset email sent',
            'job.rider_assigned' => 'Rider assigned to job',
            'job.rider_reassigned' => 'Rider reassigned on job',
            default => str($event->title)->replace('.', ' ')->replace('_', ' ')->ucfirst()->toString(),
        };
        $description = match ($event->event_type) {
            'job_status' => trim(($event->reference ? $event->reference.': ' : '').str($event->from_status ?? 'new')->replace('_', ' ').' → '.str($event->to_status ?? 'unknown')->replace('_', ' ')->toString()),
            'photo' => trim(($event->reference ? $event->reference.' · ' : '').str($event->to_status ?? 'evidence')->replace('_', ' ')->toString()),
            'payout' => trim(($event->reference ? $event->reference.' · ' : '').'₦'.number_format(((int) $event->amount_kobo) / 100, 2).' · '.($event->details ?? '')),
            'assignment' => trim(($event->reference ? $event->reference.' · ' : '').($details['reason'] ?? '')),
            default => trim((string) ($details['reason'] ?? '')),
        };

        return [
            'id' => $event->event_type.':'.$event->event_id,
            'type' => $event->event_type,
            'occurred_at' => $event->occurred_at,
            'actor' => $event->actor,
            'title' => $title,
            'description' => $description !== '' ? $description : null,
            'reference' => $event->reference,
        ];
    }

    private function dashboard(): array
    {
        $metrics = app(DashboardMetrics::class)->todayOperations();
        $customerAttention = $this->customerAttention();

        return [
            'title' => 'Dashboard',
            'metrics' => [
                ['label' => 'Revenue today', 'value' => $metrics['revenue_today_kobo'], 'unit' => 'kobo'],
                ['label' => 'Commission', 'value' => $metrics['commission_today_kobo'], 'unit' => 'kobo'],
                ['label' => 'Available riders', 'value' => $metrics['available_riders']],
                ['label' => 'Paid without rider', 'value' => $metrics['paid_unassigned'], 'href' => '/admin/assign-queue', 'attention' => true],
                ['label' => 'Stuck jobs', 'value' => $metrics['stuck_jobs'], 'hint' => 'Depot >2h · in transit >3h', 'attention' => true],
                ['label' => 'Failed pickups', 'value' => $metrics['failed_pickups'], 'attention' => true],
                ['label' => 'Failed deliveries', 'value' => $metrics['failed_deliveries'], 'attention' => true],
                ['label' => 'Open disputes', 'value' => $metrics['open_disputes'], 'href' => '/admin/disputes', 'attention' => true],
                ['label' => 'Customer items needing attention', 'value' => $customerAttention->count(), 'attention' => true],
                [
                    'label' => 'Reported installations (total)',
                    'value' => $metrics['reported_installations'],
                    'hint' => 'Cumulative unique app installs reported; uninstalls are not detected.',
                ],
            ],
            'status_counts' => $metrics['status_counts'],
            'service_areas' => [
                ...app(DeliveryAreaService::class)->adminOverview(),
                'map_center' => $this->serviceAreaMapCenter(),
            ],
            'status_labels' => collect(JobStatus::cases())->mapWithKeys(fn (JobStatus $status): array => [
                $status->value => str($status->value)->replace('_', ' ')->title()->toString(),
            ]),
            'attention_jobs' => Job::query()
                ->with(['customer:id,name', 'depot:id,name'])
                ->where(function (Builder $query): void {
                    $query->where(function (Builder $query): void {
                        $query->where('status', JobStatus::PAID->value)->whereNull('rider_id');
                    })->orWhere(function (Builder $query): void {
                        $query->where('status', JobStatus::AT_DEPOT->value)->where('updated_at', '<=', now()->subHours(2));
                    })->orWhere(function (Builder $query): void {
                        $query->where('status', JobStatus::IN_TRANSIT->value)->where('updated_at', '<=', now()->subHours(3));
                    })->orWhereIn('status', [JobStatus::FAILED_PICKUP->value, JobStatus::FAILED_DELIVERY->value]);
                })
                ->latest('updated_at')
                ->limit(8)
                ->get()
                ->map(fn (Job $job): array => $this->serializeJob($job))
                ->values(),
            'customer_attention' => $customerAttention,
        ];
    }

    private function customerAttention(): Collection
    {
        $pendingIdentity = KycSubmission::query()
            ->where('status', 'pending')
            ->with('user:id,name,email')
            ->oldest()
            ->limit(100)
            ->get()
            ->map(fn (KycSubmission $submission): array => [
                'id' => $submission->id,
                'type' => 'identity',
                'customer_id' => $submission->user_id,
                'customer' => $submission->user?->name,
                'email' => $submission->user?->email,
                'title' => 'Identity review required',
                'detail' => strtoupper($submission->id_type).' ending '.substr((string) $submission->id_number, -4),
                'status' => $submission->status,
                'created_at' => $submission->created_at?->toIso8601String(),
            ]);

        $waitingForCustomer = RefundDetailsRequest::query()
            ->whereIn('status', ['requested', 'submitted'])
            ->with(['user:id,name,email', 'refund.job:id,reference'])
            ->oldest('requested_at')
            ->limit(100)
            ->get()
            ->map(fn (RefundDetailsRequest $request): array => [
                'id' => $request->id,
                'type' => 'refund-details',
                'customer_id' => $request->user_id,
                'customer' => $request->user?->name,
                'email' => $request->user?->email,
                'title' => $request->status === 'submitted'
                    ? 'Refund details submitted for secure review'
                    : 'Waiting for customer refund details',
                'detail' => $request->refund?->job?->reference
                    ? 'Delivery '.$request->refund->job->reference
                    : 'Refund request',
                'status' => $request->status,
                'created_at' => (
                    ($request->status === 'submitted' ? $request->submitted_at : $request->requested_at)
                    ?? $request->created_at
                )?->toIso8601String(),
            ]);

        $openDisputes = Dispute::query()
            ->where('status', 'open')
            ->with('job:id,customer_id,reference', 'job.customer:id,name,email')
            ->oldest()
            ->limit(100)
            ->get()
            ->filter(fn (Dispute $dispute): bool => $dispute->job?->customer_id !== null)
            ->map(fn (Dispute $dispute): array => [
                'id' => $dispute->id,
                'type' => 'dispute',
                'customer_id' => $dispute->job->customer_id,
                'customer' => $dispute->job->customer?->name,
                'email' => $dispute->job->customer?->email,
                'job_id' => $dispute->job_id,
                'title' => 'Customer dispute needs review',
                'detail' => $dispute->job->reference,
                'status' => $dispute->status,
                'created_at' => $dispute->created_at?->toIso8601String(),
            ]);

        return $pendingIdentity
            ->concat($waitingForCustomer)
            ->concat($openDisputes)
            ->sortBy(fn (array $item): string => ($item['type'] === 'identity' ? '0' : '1').($item['created_at'] ?? ''))
            ->take(100)
            ->values();
    }

    private function jobs(Request $request): array
    {
        $query = Job::query()->with(['customer:id,name', 'rider:id,name', 'depot:id,name']);
        $this->applySearch($query, $request, ['reference', 'goods_description']);

        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(array_map(
                fn (JobStatus $status): string => $status->value,
                JobStatus::cases(),
            ))],
            'depot_id' => ['nullable', 'integer', 'exists:depots,id'],
            'rider_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_id' => ['nullable', 'integer', 'exists:users,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        foreach (['status', 'depot_id', 'rider_id', 'customer_id'] as $filter) {
            if (isset($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }
        if (isset($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return [
            'title' => 'Jobs',
            'columns' => [
                ['key' => 'reference', 'label' => 'Reference'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'customer', 'label' => 'Customer'],
                ['key' => 'rider', 'label' => 'Rider'],
                ['key' => 'depot', 'label' => 'Depot'],
                ['key' => 'total_kobo', 'label' => 'Total', 'format' => 'money'],
                ['key' => 'created_at', 'label' => 'Created'],
            ],
            'filters' => [
                'statuses' => collect(JobStatus::cases())->map(fn (JobStatus $status): array => [
                    'value' => $status->value,
                    'label' => str($status->value)->replace('_', ' ')->title()->toString(),
                ]),
                'depots' => Depot::query()->orderBy('name')->get(['id', 'name']),
                'riders' => Rider::query()
                    ->with('user:id,name')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (Rider $rider): array => [
                        'user_id' => $rider->user_id,
                        'name' => $rider->user?->name,
                    ]),
                'customers' => User::query()
                    ->where('role', UserRole::CUSTOMER->value)
                    ->orderBy('name')
                    ->get(['id', 'name']),
            ],
            'riders' => $this->availableRiders(),
            'rows' => $query->latest()->limit(100)->get()->map(fn (Job $job): array => $this->serializeJob($job))->values(),
        ];
    }

    private function assignQueue(): array
    {
        return [
            'title' => 'Assign queue',
            'columns' => [
                ['key' => 'reference', 'label' => 'Job'],
                ['key' => 'customer', 'label' => 'Customer'],
                ['key' => 'depot', 'label' => 'Depot'],
                ['key' => 'sla_minutes', 'label' => 'SLA (min)'],
                ['key' => 'dispatch_deadline_at', 'label' => 'SLA deadline'],
                ['key' => 'paid_at', 'label' => 'Paid at'],
            ],
            'rows' => Job::query()
                ->leftJoinSub(
                    Payment::query()
                        ->select('job_id')
                        ->selectRaw('MIN(paid_at) as paid_at')
                        ->where('status', PaymentStatus::SUCCESS->value)
                        ->whereNotNull('paid_at')
                        ->groupBy('job_id'),
                    'successful_payments',
                    fn ($join) => $join->on('successful_payments.job_id', '=', 'jobs.id'),
                )
                ->join('speed_tiers', 'speed_tiers.id', '=', 'jobs.speed_tier_id')
                ->select('jobs.*')
                ->where('status', JobStatus::PAID->value)
                ->whereNull('jobs.rider_id')
                ->with([
                    'customer:id,name',
                    'depot:id,name',
                    'speedTier:id,sla_minutes',
                    'payments' => fn ($query) => $query
                        ->where('status', PaymentStatus::SUCCESS->value)
                        ->whereNotNull('paid_at')
                        ->orderBy('paid_at'),
                ])
                ->orderBy('speed_tiers.sla_minutes')
                ->orderByRaw('CASE WHEN successful_payments.paid_at IS NULL THEN 1 ELSE 0 END')
                ->orderByRaw('COALESCE(successful_payments.paid_at, jobs.created_at)')
                ->orderBy('jobs.id')
                ->limit(100)
                ->get()
                ->map(function (Job $job): array {
                    $paidAt = $job->payments->first()?->paid_at;
                    $slaMinutes = $job->speedTier?->sla_minutes;

                    return [
                        ...$this->serializeJob($job),
                        'sla_minutes' => $slaMinutes,
                        'paid_at' => $paidAt?->toIso8601String(),
                        'dispatch_deadline_at' => $paidAt && $slaMinutes !== null
                            ? $paidAt->copy()->addMinutes($slaMinutes)->toIso8601String()
                            : null,
                    ];
                })
                ->values(),
            'riders' => $this->availableRiders(),
        ];
    }

    private function availableRiders(): Collection
    {
        $activeStatuses = [
            JobStatus::RIDER_ASSIGNED->value,
            JobStatus::AT_DEPOT->value,
            JobStatus::PICKED_UP->value,
            JobStatus::IN_TRANSIT->value,
            JobStatus::ARRIVED->value,
            JobStatus::DISPUTED->value,
        ];

        return Rider::query()
            ->where('status', RiderStatus::APPROVED->value)
            ->where('is_available', true)
            ->with(['user' => fn ($query) => $query
                ->select('id', 'name')
                ->withCount([
                    'riderJobs as active_jobs_count' => fn (Builder $jobs) => $jobs->whereIn('status', $activeStatuses),
                ])])
            ->get()
            ->sort(fn (Rider $left, Rider $right): int => $left->user->active_jobs_count <=> $right->user->active_jobs_count
                ?: $left->id <=> $right->id)
            ->values()
            ->map(fn (Rider $rider): array => [
                'id' => $rider->id,
                'user_id' => $rider->user_id,
                'name' => $rider->user->name,
                'vehicle' => $rider->vehicle_type->value,
                'active_jobs_count' => $rider->user->active_jobs_count,
            ]);
    }

    private function riders(): array
    {
        return [
            'title' => 'Riders',
            'columns' => [
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'email', 'label' => 'Email'],
                ['key' => 'email_verified', 'label' => 'Email verified'],
                ['key' => 'vehicle', 'label' => 'Vehicle'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'available', 'label' => 'Available'],
                ['key' => 'completed_jobs', 'label' => 'Completed'],
                ['key' => 'failure_rate', 'label' => 'Failure rate'],
                ['key' => 'earnings_owed_kobo', 'label' => 'Owed', 'format' => 'money'],
                ['key' => 'id_document_url', 'label' => 'ID document'],
                ['key' => 'guarantor_name', 'label' => 'Guarantor'],
                ['key' => 'guarantor_phone', 'label' => 'Guarantor phone'],
            ],
            'rows' => Rider::query()
                ->with('user:id,name,email,phone,email_verified_at')
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn (Rider $rider): array => $this->serializeRider($rider))
                ->values(),
        ];
    }

    private function payouts(): array
    {
        return [
            'title' => 'Rider payouts',
            'columns' => [
                ['key' => 'reference', 'label' => 'Job'],
                ['key' => 'rider', 'label' => 'Rider'],
                ['key' => 'rider_earning_kobo', 'label' => 'Earnings', 'format' => 'money'],
                ['key' => 'payout_status', 'label' => 'Status'],
                ['key' => 'payout_reference', 'label' => 'Payment reference'],
                ['key' => 'completed_at', 'label' => 'Completed'],
            ],
            'rows' => Job::query()
                ->where('status', JobStatus::COMPLETED->value)
                ->whereNotNull('rider_id')
                ->with(['rider:id,name', 'riderPayout'])
                ->latest('updated_at')
                ->limit(250)
                ->get()
                ->map(fn (Job $job): array => [
                    'id' => $job->id,
                    'reference' => $job->reference,
                    'rider' => $job->rider?->name,
                    'rider_earning_kobo' => $job->rider_earning_kobo,
                    'payout_status' => $job->riderPayout?->status ?? 'pending',
                    'payout_reference' => $job->riderPayout?->note,
                    'completed_at' => $job->updated_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function payments(): array
    {
        return [
            'title' => 'Payments',
            'columns' => [
                ['key' => 'reference', 'label' => 'Payment reference'],
                ['key' => 'job_reference', 'label' => 'Job'],
                ['key' => 'customer', 'label' => 'Customer'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'amount_kobo', 'label' => 'Amount', 'format' => 'money'],
                ['key' => 'provider', 'label' => 'Provider'],
                ['key' => 'paid_at', 'label' => 'Paid at'],
            ],
            'rows' => Payment::query()
                ->with(['job:id,reference,status', 'user:id,name'])
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'reference' => $payment->reference,
                    'job_id' => $payment->job_id,
                    'job_reference' => $payment->job?->reference,
                    'job_status' => $payment->job?->status?->value,
                    'customer' => $payment->user?->name,
                    'status' => $payment->status->value,
                    'amount_kobo' => $payment->amount_kobo,
                    'provider' => $payment->provider,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function refunds(): array
    {
        return [
            'title' => 'Refunds',
            'columns' => [
                ['key' => 'job_reference', 'label' => 'Job'],
                ['key' => 'payment_reference', 'label' => 'Payment'],
                ['key' => 'amount_kobo', 'label' => 'Amount', 'format' => 'money'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'details_request_status', 'label' => 'Bank details'],
                ['key' => 'reason', 'label' => 'Reason'],
                ['key' => 'creator', 'label' => 'Processed by'],
                ['key' => 'created_at', 'label' => 'Created'],
            ],
            'rows' => Refund::query()
                ->with(['job:id,reference', 'payment:id,reference', 'creator:id,name', 'detailsRequest:id,refund_id,status,submitted_at'])
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (Refund $refund): array => [
                    'id' => $refund->id,
                    'job_id' => $refund->job_id,
                    'job_reference' => $refund->job?->reference,
                    'payment_reference' => $refund->payment?->reference,
                    'amount_kobo' => $refund->amount_kobo,
                    'status' => $refund->status,
                    'details_request_status' => $refund->detailsRequest?->status ?? 'not_requested',
                    'reason' => $refund->reason,
                    'creator' => $refund->creator?->name,
                    'created_at' => $refund->created_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function kyc(): array
    {
        return [
            'title' => 'Customer identity reviews',
            'columns' => [
                ['key' => 'customer', 'label' => 'Customer'],
                ['key' => 'email', 'label' => 'Email'],
                ['key' => 'id_type', 'label' => 'ID type'],
                ['key' => 'id_last_four', 'label' => 'ID ending'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'submitted_at', 'label' => 'Submitted'],
            ],
            'rows' => KycSubmission::query()
                ->with('user:id,name,email')
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (KycSubmission $submission): array => [
                    'id' => $submission->id,
                    'customer' => $submission->user?->name,
                    'email' => $submission->user?->email,
                    'id_type' => $submission->id_type,
                    'id_last_four' => substr((string) $submission->id_number, -4),
                    'status' => $submission->status,
                    'document_available' => Storage::disk('private')->exists($submission->document_path),
                    'submitted_at' => $submission->created_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function webhooks(): array
    {
        return [
            'title' => 'Webhook log',
            'columns' => [
                ['key' => 'provider', 'label' => 'Provider'],
                ['key' => 'event_key', 'label' => 'Event key'],
                ['key' => 'state', 'label' => 'State'],
                ['key' => 'processed_at', 'label' => 'Processed'],
                ['key' => 'created_at', 'label' => 'Received'],
            ],
            'rows' => WebhookEvent::query()
                ->latest()
                ->limit(200)
                ->get(['id', 'provider', 'event_key', 'processed_at', 'created_at'])
                ->map(fn (WebhookEvent $event): array => [
                    'id' => $event->id,
                    'provider' => $event->provider,
                    'event_key' => $event->event_key,
                    'state' => $event->processed_at ? 'Processed' : 'Unprocessed',
                    'processed_at' => $event->processed_at?->toIso8601String(),
                    'created_at' => $event->created_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function disputes(): array
    {
        return [
            'title' => 'Disputes',
            'columns' => [
                ['key' => 'job_reference', 'label' => 'Job'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'reason', 'label' => 'Reason'],
                ['key' => 'opened_by', 'label' => 'Opened by'],
                ['key' => 'created_at', 'label' => 'Opened'],
            ],
            'rows' => Dispute::query()
                ->with(['job:id,reference,status', 'opener:id,name'])
                ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (Dispute $dispute): array => [
                    'id' => $dispute->id,
                    'job_id' => $dispute->job_id,
                    'job_reference' => $dispute->job?->reference,
                    'job_status' => $dispute->job?->status?->value,
                    'status' => $dispute->status,
                    'reason' => $dispute->reason,
                    'opened_by' => $dispute->opener?->name,
                    'created_at' => $dispute->created_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function customers(): array
    {
        return [
            'title' => 'Customers',
            'columns' => [
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'email', 'label' => 'Email'],
                ['key' => 'phone', 'label' => 'Phone'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'email_verified', 'label' => 'Email verified'],
                ['key' => 'phone_verified', 'label' => 'Phone verified'],
                ['key' => 'kyc_status', 'label' => 'Identity'],
                ['key' => 'needs_action', 'label' => 'Action needed'],
                ['key' => 'jobs_count', 'label' => 'Jobs'],
                ['key' => 'created_at', 'label' => 'Joined'],
            ],
            'rows' => User::query()
                ->where('role', UserRole::CUSTOMER->value)
                ->select([
                    'id',
                    'name',
                    'email',
                    'phone',
                    'status',
                    'created_at',
                    'email_verified_at',
                    'phone_verified_at',
                    'profile_completed_at',
                ])
                ->withCount([
                    'customerJobs',
                    'refundDetailsRequests as open_refund_details_requests_count' => fn (Builder $query): Builder => $query->where('status', 'requested'),
                ])
                ->addSelect([
                    'kyc_status' => KycSubmission::query()
                        ->select('status')
                        ->whereColumn('user_id', 'users.id')
                        ->latest('id')
                        ->limit(1),
                ])
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (User $customer): array => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'status' => $customer->status->value,
                    'email_verified' => $customer->email_verified_at !== null,
                    'phone_verified' => $customer->phone_verified_at !== null,
                    'kyc_status' => $customer->kyc_status,
                    'needs_action' => $customer->profile_completed_at === null
                        || $customer->email_verified_at === null
                        || $customer->phone_verified_at === null
                        || $customer->kyc_status === 'rejected'
                        || $customer->open_refund_details_requests_count > 0,
                    'jobs_count' => $customer->customer_jobs_count,
                    'created_at' => $customer->created_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function depots(): array
    {
        return [
            'title' => 'Depots',
            'columns' => [
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'city', 'label' => 'City'],
                ['key' => 'state', 'label' => 'State'],
                ['key' => 'address_text', 'label' => 'Address'],
                ['key' => 'is_active', 'label' => 'Active'],
            ],
            'rows' => Depot::query()->orderBy('name')->limit(200)->get(),
        ];
    }

    private function serviceAreas(): array
    {
        return [
            'title' => 'Service areas',
            ...app(DeliveryAreaService::class)->adminOverview(),
            'map_center' => $this->serviceAreaMapCenter(),
        ];
    }

    private function serviceAreaMapCenter(): ?array
    {
        $depot = Depot::query()
            ->where('is_active', true)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->orderBy('id')
            ->first(['lat', 'lng']);

        return $depot ? [(float) $depot->lat, (float) $depot->lng] : null;
    }

    private function pricing(): array
    {
        return [
            'title' => 'Pricing and settings',
            'distance_bands' => DistanceBand::query()->orderBy('min_km')->get(),
            'speed_tiers' => SpeedTier::query()->orderBy('name')->get(),
            'size_tiers' => SizeTier::query()->orderBy('name')->get(),
            'settings' => Setting::query()->whereIn('key', [
                'base_fee_kobo',
                'commission_percent',
                'free_waiting_minutes',
                'waiting_fee_per_10min_kobo',
                'unpaid_job_expiry_minutes',
            ])->orderBy('key')->get(),
        ];
    }

    private function branding(): array
    {
        return [
            'title' => 'Branding',
            'project_icon_url' => '/admin/branding-assets/icon',
            'favicon_url' => '/admin/branding-assets/favicon',
        ];
    }

    private function admins(): array
    {
        return [
            'title' => 'Admin users',
            'columns' => [
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'email', 'label' => 'Email'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'created_at', 'label' => 'Created'],
            ],
            'rows' => User::query()
                ->where('role', UserRole::ADMIN->value)
                ->latest()
                ->limit(200)
                ->get(['id', 'name', 'email', 'status', 'created_at'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => $user->status->value,
                    'created_at' => $user->created_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    private function auditLogs(): array
    {
        return [
            'title' => 'Audit log',
            'columns' => [
                ['key' => 'created_at', 'label' => 'When'],
                ['key' => 'actor', 'label' => 'Actor'],
                ['key' => 'action', 'label' => 'Action'],
                ['key' => 'subject', 'label' => 'Subject'],
            ],
            'rows' => AuditLog::query()
                ->with('actor:id,name')
                ->latest()
                ->limit(300)
                ->get()
                ->map(fn (AuditLog $log): array => [
                    'id' => $log->id,
                    'created_at' => $log->created_at?->toIso8601String(),
                    'actor' => $log->actor?->name ?? 'System',
                    'action' => $log->action,
                    'subject' => class_basename($log->subject_type).' #'.$log->subject_id,
                    'before' => $log->before_values,
                    'after' => $log->after_values,
                ])
                ->values(),
        ];
    }

    private function notifications(Request $request): array
    {
        $user = $request->user();
        $notifications = $user->notifications()
            ->latest()
            ->limit(100)
            ->get();

        return [
            'title' => 'Notifications',
            'unread_count' => $user->unreadNotifications()->count(),
            'columns' => [
                ['key' => 'created_at', 'label' => 'When'],
                ['key' => 'title', 'label' => 'Update'],
                ['key' => 'body', 'label' => 'Details'],
                ['key' => 'actor', 'label' => 'Changed by'],
                ['key' => 'reason', 'label' => 'Reason'],
                ['key' => 'read_at', 'label' => 'Read'],
            ],
            'rows' => $notifications->map(fn ($notification): array => [
                'id' => $notification->id,
                'created_at' => $notification->created_at?->toIso8601String(),
                'title' => $notification->data['title'] ?? 'Pikit update',
                'body' => $notification->data['body'] ?? '',
                'actor' => $notification->data['data']['actor_name'] ?? 'System',
                'reason' => $notification->data['data']['reason'] ?? '',
                'read_at' => $notification->read_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function serializeJob(Job $job): array
    {
        return [
            'id' => $job->id,
            'reference' => $job->reference,
            'status' => $job->status->value,
            'customer' => $job->customer?->name,
            'customer_id' => $job->customer_id,
            'rider' => $job->rider?->name,
            'rider_id' => $job->rider_id,
            'depot' => $job->depot?->name,
            'depot_id' => $job->depot_id,
            'dropoff_location' => [
                'name' => $job->dropoff_address ?: 'Drop-off for '.$job->reference,
                'subtitle' => implode(' · ', array_filter([
                    $job->dropoff_landmark,
                    'Job '.$job->reference,
                ])),
                'lat' => $job->dropoff_lat === null ? null : (float) $job->dropoff_lat,
                'lng' => $job->dropoff_lng === null ? null : (float) $job->dropoff_lng,
            ],
            'total_kobo' => $job->total_kobo,
            'created_at' => $job->created_at?->toIso8601String(),
            'updated_at' => $job->updated_at?->toIso8601String(),
        ];
    }

    private function serializeRider(Rider $rider): array
    {
        $jobs = Job::query()->where('rider_id', $rider->user_id);
        $total = (clone $jobs)->count();
        $failed = (clone $jobs)->whereIn('status', [JobStatus::FAILED_PICKUP->value, JobStatus::FAILED_DELIVERY->value])->count();
        $completed = (clone $jobs)->where('status', JobStatus::COMPLETED->value)->count();
        $paidPayoutJobIds = RiderPayout::query()->where('status', 'paid')->pluck('job_id');
        $owed = (clone $jobs)->where('status', JobStatus::COMPLETED->value)->whereNotIn('id', $paidPayoutJobIds)->sum('rider_earning_kobo');

        return [
            'id' => $rider->id,
            'user_id' => $rider->user_id,
            'name' => $rider->user?->name,
            'email' => $rider->user?->email,
            'phone' => $rider->user?->phone,
            'email_verified' => $rider->user?->email_verified_at !== null,
            'vehicle' => $rider->vehicle_type->value,
            'status' => $rider->status->value,
            'available' => $rider->is_available,
            'completed_jobs' => $completed,
            'failure_rate' => $total > 0 ? round(($failed / $total) * 100, 1) : null,
            'earnings_owed_kobo' => (int) $owed,
            'id_document_url' => $rider->id_document_path
                ? URL::temporarySignedRoute('admin.riders.document', now()->addMinutes(15), ['rider' => $rider])
                : null,
            'guarantor_name' => $rider->guarantor_name,
            'guarantor_phone' => $rider->guarantor_phone,
        ];
    }

    private function applySearch(Builder $query, Request $request, array $columns): void
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '') {
            return;
        }

        $query->where(function (Builder $query) use ($columns, $search): void {
            foreach ($columns as $column) {
                $query->orWhere($column, 'like', '%'.$search.'%');
            }
        });
    }
}
