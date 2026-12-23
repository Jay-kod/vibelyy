<?php

namespace Tests\Feature\Payments;

use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\IntegrationCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaystackPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $otherCustomer;

    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secretKey = (string) config('paystack.secret_key');
        $this->customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->otherCustomer = User::factory()->create(['role' => UserRole::CUSTOMER]);
    }

    public function test_customer_can_initialize_payment(): void
    {
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/mock-url-123',
                    'access_code' => 'mock_access_code',
                    'reference' => 'PKP-MOCK-REF',
                ],
            ], 200),
        ]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 350000, // NGN 3,500
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/pay");

        $response->assertOk()
            ->assertJson([
                'authorization_url' => 'https://checkout.paystack.com/mock-url-123',
                'access_code' => 'mock_access_code',
                'amount_kobo' => 350000,
                'message' => 'Payment initialized successfully.',
            ]);

        $this->assertDatabaseHas('payments', [
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'amount_kobo' => 350000,
            'status' => PaymentStatus::INITIALIZED->value,
        ]);

        Http::assertSent(fn (HttpRequest $request): bool => $request['email'] === $this->customer->email);

        Http::assertSent(fn (HttpRequest $request): bool => $request['callback_url'] === config('paystack.callback_url'));
    }

    public function test_local_test_customer_uses_the_configured_paystack_email(): void
    {
        $this->app['env'] = 'local';
        config(['pikit.test_customer.payment_email' => 'checkout@example.com']);

        $customer = User::factory()->create([
            'email' => config('pikit.test_customer.email'),
            'role' => UserRole::CUSTOMER,
        ]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/mock-url-123',
                    'access_code' => 'mock_access_code',
                    'reference' => 'PKP-MOCK-REF',
                ],
            ], 200),
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/pay")
            ->assertOk();

        Http::assertSent(fn (HttpRequest $request): bool => $request['email'] === 'checkout@example.com');
    }

    public function test_local_test_customer_requires_a_valid_paystack_email_and_records_failed_attempt(): void
    {
        $this->app['env'] = 'local';
        config(['pikit.test_customer.payment_email' => null]);

        $customer = User::factory()->create([
            'email' => config('pikit.test_customer.email'),
            'role' => UserRole::CUSTOMER,
        ]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        Http::fake();

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/pay")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment'])
            ->assertJsonPath('errors.payment.0', 'Set PIKIT_TEST_CUSTOMER_PAYMENT_EMAIL in api/.env to a valid email before testing Paystack with the local test customer.');

        $this->assertDatabaseHas('payments', [
            'job_id' => $job->id,
            'user_id' => $customer->id,
            'status' => PaymentStatus::FAILED->value,
        ]);
        Http::assertNothingSent();
    }

    public function test_paystack_rejection_marks_the_payment_attempt_failed(): void
    {
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => false,
                'message' => 'The email must be a valid email.',
            ], 422),
        ]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/pay")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment']);

        $this->assertDatabaseHas('payments', [
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'status' => PaymentStatus::FAILED->value,
        ]);
    }

    public function test_customer_payment_uses_the_admin_saved_paystack_secret_key(): void
    {
        $adminSavedKey = 'sk_test_admin_saved_payment_credential_123';
        Setting::set(
            IntegrationCredentialService::PAYSTACK_SECRET_KEY,
            Crypt::encryptString($adminSavedKey),
        );
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/mock-url-123',
                    'access_code' => 'mock_access_code',
                    'reference' => 'PKP-MOCK-REF',
                ],
            ], 200),
        ]);
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 350000,
        ]);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/pay")
            ->assertOk();

        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'Bearer '.$adminSavedKey));
    }

    public function test_cannot_initialize_payment_for_already_paid_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::PAID,
            'total_kobo' => 350000,
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/pay");

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_other_customer_cannot_initialize_payment(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        $response = $this->actingAs($this->otherCustomer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/pay");

        $response->assertForbidden();
    }

    public function test_webhook_with_valid_signature_marks_job_paid(): void
    {
        Event::fake([JobStatusChanged::class]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 250000,
        ]);

        $reference = 'PKP-20261116-VALID01';

        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => 250000,
            'currency' => 'NGN',
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'id' => 987654321,
                'reference' => $reference,
                'amount' => 250000,
                'currency' => 'NGN',
                'channel' => 'card',
                'status' => 'success',
                'customer' => [
                    'email' => $this->customer->email,
                ],
            ],
        ];

        $rawBody = json_encode($payload);
        $signature = hash_hmac('sha512', $rawBody, $this->secretKey);

        $response = $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
            ],
            $rawBody
        );

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        // Payment marked successful
        $freshPayment = $payment->fresh();
        $this->assertEquals(PaymentStatus::SUCCESS, $freshPayment->status);
        $this->assertEquals('card', $freshPayment->channel);
        $this->assertNotNull($freshPayment->paid_at);

        // Job transitioned to paid
        $freshJob = $job->fresh();
        $this->assertEquals(JobStatus::PAID, $freshJob->status);

        // Status history recorded
        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $job->id,
            'from_status' => JobStatus::AWAITING_PAYMENT->value,
            'to_status' => JobStatus::PAID->value,
        ]);

        // Webhook event recorded for idempotency
        $this->assertDatabaseHas('webhook_events', [
            'provider' => 'paystack',
            'event_key' => 'paystack_charge.success_987654321',
        ]);

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_duplicate_webhook_is_handled_idempotently(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 200000,
        ]);

        $reference = 'PKP-20261116-DUP01';

        Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => 200000,
            'currency' => 'NGN',
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'id' => 11223344,
                'reference' => $reference,
                'amount' => 200000,
            ],
        ];

        $rawBody = json_encode($payload);
        $signature = hash_hmac('sha512', $rawBody, $this->secretKey);

        // First call
        $first = $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature],
            $rawBody
        );
        $first->assertOk()->assertJsonPath('status', 'success');

        // Second call (replay)
        $second = $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature],
            $rawBody
        );
        $second->assertOk()->assertJsonPath('status', 'duplicate');

        // Exactly one webhook event recorded
        $this->assertEquals(1, WebhookEvent::where('event_key', 'paystack_charge.success_11223344')->count());
    }

    public function test_webhook_rejects_forged_signature(): void
    {
        $payload = [
            'event' => 'charge.success',
            'data' => ['reference' => 'FAKE-REF'],
        ];

        $rawBody = json_encode($payload);
        $bogusSignature = 'forged_fake_signature_hash';

        $response = $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $bogusSignature],
            $rawBody
        );

        $response->assertStatus(400);
    }

    public function test_webhook_flags_underpaid_transaction(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 500000,
        ]);

        $reference = 'PKP-20261116-UNDERPAID';

        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => 500000,
            'currency' => 'NGN',
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'id' => 55667788,
                'reference' => $reference,
                'amount' => 100000, // Underpaid (1,000 NGN instead of 5,000 NGN)
            ],
        ];

        $rawBody = json_encode($payload);
        $signature = hash_hmac('sha512', $rawBody, $this->secretKey);

        $response = $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature],
            $rawBody
        );

        $response->assertOk()
            ->assertJsonPath('status', 'underpaid');

        // Payment status marked failed
        $this->assertEquals(PaymentStatus::FAILED, $payment->fresh()->status);

        // Job status remains awaiting payment
        $this->assertEquals(JobStatus::AWAITING_PAYMENT, $job->fresh()->status);
    }

    public function test_payment_callback_verifies_transaction_and_redirects_to_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 250000,
        ]);
        $reference = 'PKP-CALLBACK-001';
        Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => 250000,
            'currency' => 'NGN',
        ]);

        Http::fake([
            "https://api.paystack.co/transaction/verify/{$reference}" => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => [
                    'reference' => $reference,
                    'amount' => 250000,
                    'channel' => 'card',
                    'status' => 'success',
                ],
            ], 200),
        ]);

        $this->get("/payments/callback?reference={$reference}")
            ->assertRedirect("http://127.0.0.1:3000/jobs/{$job->id}?payment=success");

        $this->assertEquals(PaymentStatus::SUCCESS, Payment::where('reference', $reference)->firstOrFail()->status);
        $this->assertEquals(JobStatus::PAID, $job->fresh()->status);
    }

    public function test_webhook_rejects_currency_mismatch(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'total_kobo' => 250000,
        ]);
        $reference = 'PKP-CURR-MISMATCH';
        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => 250000,
            'currency' => 'NGN',
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'id' => 777111,
                'reference' => $reference,
                'amount' => 250000,
                'currency' => 'USD',
            ],
        ];
        $rawBody = json_encode($payload);
        $signature = hash_hmac('sha512', $rawBody, $this->secretKey);

        $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature],
            $rawBody
        )->assertOk()->assertJsonPath('status', 'currency_mismatch');

        $this->assertEquals(PaymentStatus::FAILED, $payment->fresh()->status);
        $this->assertEquals(JobStatus::AWAITING_PAYMENT, $job->fresh()->status);
    }

    public function test_late_payment_webhook_notifies_operations_without_overwriting_cancelled_job(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::CANCELLED,
            'total_kobo' => 250000,
        ]);
        $reference = 'PKP-LATE-PAY';
        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $this->customer->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => 250000,
            'currency' => 'NGN',
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'id' => 888222,
                'reference' => $reference,
                'amount' => 250000,
                'currency' => 'NGN',
            ],
        ];
        $rawBody = json_encode($payload);
        $signature = hash_hmac('sha512', $rawBody, $this->secretKey);

        $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature],
            $rawBody
        )->assertOk()->assertJsonPath('status', 'late_payment');

        $this->assertEquals(PaymentStatus::SUCCESS, $payment->fresh()->status);
        $this->assertEquals(JobStatus::CANCELLED, $job->fresh()->status);
        $this->assertGreaterThan(0, $admin->notifications()->count());
    }

    public function test_webhook_leaves_event_unprocessed_when_charge_processing_throws(): void
    {
        $mock = \Mockery::mock(\App\Actions\Payments\ProcessPaystackCharge::class);
        $mock->shouldReceive('execute')->once()->andThrow(new \RuntimeException('Transient failure'));
        $this->app->instance(\App\Actions\Payments\ProcessPaystackCharge::class, $mock);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'id' => 999333,
                'reference' => 'PKP-TRANSIENT',
                'amount' => 100000,
            ],
        ];
        $rawBody = json_encode($payload);
        $signature = hash_hmac('sha512', $rawBody, $this->secretKey);

        $this->call(
            'POST',
            '/api/v1/webhooks/paystack',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature],
            $rawBody
        )->assertStatus(500);

        $event = WebhookEvent::where('event_key', 'paystack_charge.success_999333')->firstOrFail();
        $this->assertNull($event->processed_at);
    }
}
