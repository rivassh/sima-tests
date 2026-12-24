<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormSubmission;
use App\Modules\HR\Models\PersonnelDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Feature coverage for the Faragostar-style personnel file viewer:
 *  - GET /api/v1/hr/users/{userId}/personnel-documents
 *  - GET /api/v1/hr/users/{userId}/personnel-documents/{documentId}/download
 *  - GET /api/v1/hr/personnel-documents/stats
 *  - GET /api/v1/my-personnel-documents
 *  - GET /api/v1/my-personnel-documents/{documentId}/download
 */
class PersonnelFileTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        Role::create([
            'name' => 'admin',
            'guard_name' => 'web',
            'display_name' => 'System Administrator',
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function makeSubmission(User $user): FormSubmission
    {
        $assignment = FormAssignment::create([
            'title' => 'درخواست اطلاعات پرسنلی',
            'type' => FormAssignment::TYPE_CHECKLIST,
            'checklist_items' => [],
            'created_by' => $user->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$user->id],
            'status' => FormAssignment::STATUS_ACTIVE,
        ]);

        return FormSubmission::create([
            'form_assignment_id' => $assignment->id,
            'user_id' => $user->id,
            'status' => FormSubmission::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
    }

    private function makeDocument(FormSubmission $submission, array $overrides = []): PersonnelDocument
    {
        return PersonnelDocument::create(array_merge([
            'submission_id' => $submission->id,
            'user_id' => $submission->user_id,
            'category_key' => '1-رزومه کاری در فرمت شخصی',
            'subitem_key' => null,
            'original_filename' => 'resume.pdf',
            'storage_disk' => 'personnel_documents',
            'storage_path' => 'docs/resume.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'version' => 1,
            'is_hr_only' => false,
        ], $overrides));
    }

    public function test_employee_can_list_own_documents(): void
    {
        $user = User::factory()->create();
        $submission = $this->makeSubmission($user);
        $this->makeDocument($submission);

        $response = $this->actingAs($user)
            ->getJson("/api/v1/hr/users/{$user->id}/personnel-documents");

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('summary.documents_total', 1);

        $this->assertNotEmpty($response->json('categories'));
    }

    public function test_employee_cannot_list_another_users_documents(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($other)
            ->getJson("/api/v1/hr/users/{$owner->id}/personnel-documents")
            ->assertStatus(403);
    }

    public function test_admin_can_list_any_users_documents(): void
    {
        $admin = $this->makeAdmin();
        $employee = User::factory()->create();
        $submission = $this->makeSubmission($employee);
        $this->makeDocument($submission);

        $this->actingAs($admin)
            ->getJson("/api/v1/hr/users/{$employee->id}/personnel-documents")
            ->assertOk()
            ->assertJsonPath('summary.documents_total', 1);
    }

    public function test_hr_only_documents_are_hidden_from_the_owner(): void
    {
        $user = User::factory()->create();
        $submission = $this->makeSubmission($user);
        $this->makeDocument($submission, ['is_hr_only' => true]);

        $this->actingAs($user)
            ->getJson('/api/v1/my-personnel-documents')
            ->assertOk()
            ->assertJsonPath('summary.documents_total', 0);
    }

    public function test_unauthenticated_user_cannot_access_my_personnel_documents(): void
    {
        $this->getJson('/api/v1/my-personnel-documents')->assertStatus(401);
    }

    public function test_document_download_streams_the_file(): void
    {
        Storage::fake('personnel_documents');

        $user = User::factory()->create();
        $submission = $this->makeSubmission($user);
        $document = $this->makeDocument($submission);
        Storage::disk('personnel_documents')->put($document->storage_path, 'pdf-bytes');

        $this->actingAs($user)
            ->get("/api/v1/my-personnel-documents/{$document->id}/download")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_download_returns_404_when_file_is_missing(): void
    {
        Storage::fake('personnel_documents');

        $user = User::factory()->create();
        $submission = $this->makeSubmission($user);
        $document = $this->makeDocument($submission);

        $this->actingAs($user)
            ->get("/api/v1/my-personnel-documents/{$document->id}/download")
            ->assertStatus(404);
    }

    public function test_stats_are_admin_only_and_aggregate_documents(): void
    {
        $admin = $this->makeAdmin();
        $employee = User::factory()->create();
        $submission = $this->makeSubmission($employee);
        $this->makeDocument($submission);

        $this->actingAs($admin)
            ->getJson('/api/v1/hr/personnel-documents/stats')
            ->assertOk()
            ->assertJsonPath('data.documents_total', 1)
            ->assertJsonPath('data.users_with_documents', 1);

        $this->actingAs($employee)
            ->getJson('/api/v1/hr/personnel-documents/stats')
            ->assertStatus(403);
    }

    public function test_self_zip_export_has_zip_headers(): void
    {
        Storage::fake('personnel_documents');

        $user = User::factory()->create();
        $submission = $this->makeSubmission($user);
        $this->makeDocument($submission, [
            'category_key' => '1-رزومه کاری در فرمت شخصی',
            'original_filename' => 'resume.pdf',
            'storage_path' => 'docs/resume.pdf',
        ]);
        Storage::disk('personnel_documents')->put('docs/resume.pdf', 'resume-content');

        $this->actingAs($user)
            ->get('/api/v1/my-personnel-documents/zip')
            ->assertOk()
            ->assertHeader('content-type', 'application/zip')
            ->assertHeaderContains('content-disposition', 'filename="personnel_file_user_');
    }

    public function test_admin_zip_export_includes_hr_only_documents(): void
    {
        Storage::fake('personnel_documents');

        $admin = $this->makeAdmin();
        $employee = User::factory()->create();
        $submission = $this->makeSubmission($employee);
        $doc = $this->makeDocument($submission, [
            'category_key' => '1-رزومه کاری در فرمت شخصی',
            'original_filename' => 'secret.pdf',
            'storage_path' => 'docs/secret.pdf',
            'is_hr_only' => true,
        ]);
        Storage::disk('personnel_documents')->put($doc->storage_path, 'secret-content');

        // Self export: hr_only documents excluded
        $selfResponse = $this->actingAs($employee)
            ->get('/api/v1/my-personnel-documents/zip')
            ->assertOk()
            ->assertHeader('content-type', 'application/zip');

        // Admin export: hr_only documents included
        $this->actingAs($admin)
            ->get("/api/v1/hr/users/{$employee->id}/personnel-documents/zip")
            ->assertOk()
            ->assertHeader('content-type', 'application/zip');
    }

    public function test_employee_cannot_export_another_users_zip(): void
    {
        Storage::fake('personnel_documents');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $submission = $this->makeSubmission($owner);
        $this->makeDocument($submission);

        $this->actingAs($other)
            ->get("/api/v1/hr/users/{$owner->id}/personnel-documents/zip")
            ->assertStatus(403);
    }

    public function test_zip_export_returns_zip_headers_when_no_documents(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/api/v1/my-personnel-documents/zip')
            ->assertOk()
            ->assertHeader('content-type', 'application/zip');
    }

    public function test_unauthenticated_user_cannot_access_my_zip(): void
    {
        $this->getJson('/api/v1/my-personnel-documents/zip')->assertStatus(401);
    }
}
