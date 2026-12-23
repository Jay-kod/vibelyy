<?php

namespace App\Services\Security;

use App\Enums\KycSecurityCheck;
use App\Models\AuditLog;
use App\Models\KycSubmission;
use Illuminate\Database\Eloquent\Builder;

class KycSecurityCheckService
{
    public function results(KycSubmission $submission): array
    {
        $results = array_fill_keys(
            array_map(
                static fn (KycSecurityCheck $check): string => $check->value,
                KycSecurityCheck::cases(),
            ),
            'unchecked',
        );

        foreach ($this->eventsFor($submission, ['kyc.security_check_updated'])->orderBy('id')->get(['after_values']) as $event) {
            $values = $event->after_values ?? [];
            $checkKey = $values['check_key'] ?? null;
            $result = $values['result'] ?? null;

            if (isset($results[$checkKey]) && in_array($result, ['passed', 'failed'], true)) {
                $results[$checkKey] = $result;
            }
        }

        return $results;
    }

    public function adminChecks(KycSubmission $submission): array
    {
        $results = $this->results($submission);

        return array_map(
            static fn (KycSecurityCheck $check): array => [
                'key' => $check->value,
                'label' => $check->label(),
                'result' => $results[$check->value],
            ],
            KycSecurityCheck::cases(),
        );
    }

    public function customerProgress(KycSubmission $submission): array
    {
        $results = $this->results($submission);
        $totalCount = count($results);
        $checkedCount = count(array_filter($results, static fn (string $result): bool => $result !== 'unchecked'));

        return [
            'checked_count' => $checkedCount,
            'total_count' => $totalCount,
            'all_passed' => $checkedCount === $totalCount
                && ! in_array('failed', $results, true),
            'on_hold' => $this->isOnHold($submission),
        ];
    }

    public function hasFailedCheck(KycSubmission $submission): bool
    {
        return in_array('failed', $this->results($submission), true);
    }

    public function hasBeenViewed(KycSubmission $submission): bool
    {
        return $this->eventsFor($submission, ['kyc.record_viewed'])->exists();
    }

    public function allChecksRecorded(KycSubmission $submission): bool
    {
        return ! in_array('unchecked', $this->results($submission), true);
    }

    public function isOnHold(KycSubmission $submission): bool
    {
        $event = $this->eventsFor($submission, [
            'kyc.security_review_held',
            'kyc.security_review_resumed',
            'kyc.security_review_resolved',
        ])->latest('id')->first(['action']);

        return $event?->action === 'kyc.security_review_held';
    }

    private function eventsFor(KycSubmission $submission, array $actions): Builder
    {
        $query = AuditLog::query()
            ->where('subject_type', $submission->getMorphClass())
            ->where('subject_id', $submission->id)
            ->whereIn('action', $actions);
        $latestSubmissionEventId = AuditLog::query()
            ->where('subject_type', $submission->getMorphClass())
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.submitted')
            ->max('id');

        if ($latestSubmissionEventId) {
            $query->where('id', '>', $latestSubmissionEventId);
        } else {
            $query->where('created_at', '>=', $submission->created_at);
        }

        return $query;
    }
}
