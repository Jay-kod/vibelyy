<?php

namespace Tests\Feature\Rider;

use App\Enums\RiderStatus;
use App\Enums\VehicleType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RiderApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_apply_as_rider(): void
    {
        $response = $this->postJson('/api/v1/rider/apply', []);

        $response->assertUnauthorized();
    }

    public function test_apply_validates_required_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/rider/apply', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['vehicle_type', 'guarantor_name', 'guarantor_phone']);
    }

    public function test_user_can_submit_rider_application_with_document(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();
        $fakeDoc = UploadedFile::fake()->create('id_card.jpg', 500, 'image/jpeg');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/rider/apply', [
                'vehicle_type' => 'bike',
                'guarantor_name' => 'Musa Ibrahim',
                'guarantor_phone' => '+2348033334444',
                'id_document' => $fakeDoc,
            ]);

        $response->assertCreated()
            ->assertJson([
                'message' => 'Rider application submitted successfully.',
                'rider' => [
                    'status' => RiderStatus::PENDING->value,
                    'vehicle_type' => VehicleType::BIKE->value,
                    'guarantor_name' => 'Musa Ibrahim',
                    'guarantor_phone' => '+2348033334444',
                    'is_available' => false,
                ],
            ]);

        $this->assertDatabaseHas('riders', [
            'user_id' => $user->id,
            'status' => RiderStatus::PENDING->value,
            'vehicle_type' => 'bike',
            'guarantor_name' => 'Musa Ibrahim',
        ]);

        $rider = $user->fresh()->riderProfile;
        $this->assertNotNull($rider->id_document_path);
        Storage::disk('private')->assertExists($rider->id_document_path);
    }

    public function test_cannot_apply_twice(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/rider/apply', [
                'vehicle_type' => 'bike',
                'guarantor_name' => 'Musa Ibrahim',
                'guarantor_phone' => '+2348033334444',
            ])
            ->assertCreated();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/rider/apply', [
                'vehicle_type' => 'car',
                'guarantor_name' => 'Second Guarantor',
                'guarantor_phone' => '+2348055556666',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['rider']);
    }

    public function test_can_check_rider_profile_status(): void
    {
        $user = User::factory()->create();

        // Not applied yet
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/rider/profile')
            ->assertOk()
            ->assertJson(['applied' => false]);

        // Submit application
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/rider/apply', [
                'vehicle_type' => 'tricycle',
                'guarantor_name' => 'Garba Aliyu',
                'guarantor_phone' => '+2348077778888',
            ])
            ->assertCreated();

        // Now applied
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/rider/profile')
            ->assertOk()
            ->assertJson([
                'applied' => true,
                'rider' => [
                    'status' => 'pending',
                    'vehicle_type' => 'tricycle',
                ],
            ]);
    }
}
