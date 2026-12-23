<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Job;
use App\Models\JobNote;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_values_redact_secrets_and_records_are_append_only(): void
    {
        $admin = User::factory()->create();

        $entry = app(AuditLogger::class)->record(
            $admin,
            'admin.test',
            $admin,
            ['password' => 'raw-password'],
            [
                'delivery_pin' => '1234',
                'document_path' => 'private/document.jpg',
                'id_number' => '12345678901',
                'account_number' => '9876543210',
                'account_name' => 'Private Name',
                'bank_name' => 'Private Bank',
                'label' => 'safe',
                'nested' => ['access_token' => 'secret-token'],
            ],
        );

        $this->assertSame(['password' => '[REDACTED]'], $entry->before_values);
        $this->assertSame([
            'delivery_pin' => '[REDACTED]',
            'document_path' => '[REDACTED]',
            'id_number' => '[REDACTED]',
            'account_number' => '[REDACTED]',
            'account_name' => '[REDACTED]',
            'bank_name' => '[REDACTED]',
            'label' => 'safe',
            'nested' => ['access_token' => '[REDACTED]'],
        ], $entry->after_values);

        $this->expectException(LogicException::class);
        $entry->action = 'changed';
        $entry->save();
    }

    public function test_job_notes_cannot_be_updated_or_deleted(): void
    {
        $job = Job::factory()->create();
        $author = User::factory()->create();
        $note = JobNote::query()->create([
            'job_id' => $job->id,
            'author_id' => $author->id,
            'body' => 'Internal note',
        ]);

        try {
            $note->body = 'Edited note';
            $note->save();
            $this->fail('Updating a job note should be rejected.');
        } catch (LogicException) {
            $this->assertDatabaseHas('job_notes', [
                'id' => $note->id,
                'body' => 'Internal note',
            ]);
        }

        $this->expectException(LogicException::class);
        $note->delete();
    }
}
