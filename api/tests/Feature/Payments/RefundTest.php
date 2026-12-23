<?php

namespace Tests\Feature\Payments;

use App\Actions\Payments\ProcessRefund;
use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private ProcessRefund $action;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->action = app(ProcessRefund::class);
    }

    public function test_admin_can_process_full_refund_for_paid_job(): void
    {
        Event::fake([JobStatusChanged::class]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::PAID,
            'total_kobo' => 300000,
        ]);

        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => 'PKP-REFUND-001',
            'amount_kobo' => 300000,
            'currency' => 'NGN',
            'paid_at' => now(),
        ]);
        $payment->status = PaymentStatus::SUCCESS;
        $payment->save();

        $refund = $this->action->execute(
            job: $job,
            admin: $this->admin,
            reason: 'Customer cancelled prior to dispatch'
        );

        $this->assertEquals(300000, $refund->amount_kobo);
        $this->assertEquals('processed', $refund->status);
        $this->assertEquals($this->admin->id, $refund->created_by);

        // Job transitioned to REFUNDED
        $freshJob = $job->fresh();
        $this->assertEquals(JobStatus::REFUNDED, $freshJob->status);

        // Payment status marked REFUNDED
        $this->assertEquals(PaymentStatus::REFUNDED, $payment->fresh()->status);

        // Status history recorded
        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $job->id,
            'from_status' => JobStatus::PAID->value,
            'to_status' => JobStatus::REFUNDED->value,
            'actor_id' => $this->admin->id,
        ]);

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_admin_can_refund_failed_pickup_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::FAILED_PICKUP,
            'total_kobo' => 200000,
        ]);

        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => 'PKP-FAILED-PICKUP-REF',
            'amount_kobo' => 200000,
            'currency' => 'NGN',
            'paid_at' => now(),
        ]);
        $payment->status = PaymentStatus::SUCCESS;
        $payment->save();

        $refund = $this->action->execute(
            job: $job,
            admin: $this->admin,
            reason: 'Waybill not at depot'
        );

        $this->assertEquals(JobStatus::REFUNDED, $job->fresh()->status);
        $this->assertEquals(PaymentStatus::REFUNDED, $payment->fresh()->status);
    }

    public function test_non_admin_cannot_process_refund(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::PAID,
            'total_kobo' => 200000,
        ]);

        $this->expectException(ValidationException::class);

        $this->action->execute(
            job: $job,
            admin: $this->customer, // non-admin
            reason: 'Trying to self-refund'
        );
    }

    public function test_cannot_refund_unpaid_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 200000,
        ]);

        $this->expectException(ValidationException::class);

        $this->action->execute(
            job: $job,
            admin: $this->admin,
            reason: 'Never paid'
        );
    }

    public function test_admin_can_issue_refund_via_paystack_api(): void
    {
        Http::fake([
            'https://api.paystack.co/refund' => Http::response([
                'status' => true,
                'message' => 'Refund has been queued for processing',
                'data' => [
                    'id' => 99123,
                    'status' => 'pending',
                ],
            ], 200),
        ]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::PAID,
            'total_kobo' => 250000,
        ]);

        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => 'PKP-PAYSTACK-REF-1',
            'amount_kobo' => 250000,
            'currency' => 'NGN',
            'paid_at' => now(),
        ]);
        $payment->status = PaymentStatus::SUCCESS;
        $payment->save();

        $refund = $this->action->execute(
            job: $job,
            admin: $this->admin,
            reason: 'Issued via Paystack',
            viaPaystack: true,
        );

        $this->assertSame('paystack_refund_99123', $refund->provider_reference);
        $this->assertSame(JobStatus::REFUNDED, $job->fresh()->status);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
    }

    public function test_cannot_refund_more_than_remaining_refundable_amount(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::PAID,
            'total_kobo' => 200000,
        ]);

        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => 'PKP-OVER-REF-1',
            'amount_kobo' => 200000,
            'currency' => 'NGN',
            'paid_at' => now(),
        ]);
        $payment->status = PaymentStatus::SUCCESS;
        $payment->save();

        \App\Models\Refund::create([
            'job_id' => $job->id,
            'payment_id' => $payment->id,
            'amount_kobo' => 150000,
            'reason' => 'Prior partial refund',
            'status' => 'processed',
            'provider_reference' => $payment->reference,
            'created_by' => $this->admin->id,
        ]);

        $this->expectException(ValidationException::class);

        $this->action->execute(
            job: $job,
            admin: $this->admin,
            reason: 'Exceeds remaining balance',
            amountKobo: 100000,
        );
    }
}
