<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Rol;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EnrollmentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrollment_management_requires_a_privileged_authenticated_user(): void
    {
        $this->getJson('/v1/enrollments/list')->assertUnauthorized();

        $student = $this->createUser('estudiante', 'student');
        $this->withToken($student->createToken('test')->plainTextToken)
            ->getJson('/v1/enrollments/list')
            ->assertForbidden();
    }

    public function test_rectors_can_only_read_and_manage_enrollments_from_their_institution(): void
    {
        $rector = $this->createUser('rector', 'rector');
        $ownInstitution = Institution::create($this->institutionData('rector'));
        $otherInstitution = Institution::create($this->institutionData('other'));
        $rector->update(['institution_id' => $ownInstitution->id]);
        $ownEnrollment = $this->createEnrollment($ownInstitution);
        $otherEnrollment = $this->createEnrollment($otherInstitution);
        $token = $rector->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/v1/enrollments/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $ownEnrollment->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson("/v1/enrollments/{$otherEnrollment->id}")
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/enrollments/{$ownEnrollment->id}", ['status' => 'Aprobado'])
            ->assertOk()
            ->assertJsonPath('status', 'Aprobado');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/enrollments/{$ownEnrollment->id}", [
                'institution_id' => $otherInstitution->id,
            ])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/v1/enrollments/{$otherEnrollment->id}")
            ->assertNotFound();
    }

    public function test_administrators_can_manage_enrollments_across_institutions(): void
    {
        $admin = $this->createUser('admin', 'admin');
        $institution = Institution::create($this->institutionData('admin'));
        $enrollment = $this->createEnrollment($institution);

        $this->withToken($admin->createToken('test')->plainTextToken)
            ->deleteJson("/v1/enrollments/{$enrollment->id}")
            ->assertOk();

        $this->assertDatabaseMissing('enrollments', ['id' => $enrollment->id]);
    }

    private function createUser(string $roleSlug, string $suffix): UserSystem
    {
        $role = Rol::create([
            'name_role' => ucfirst($roleSlug),
            'slug' => $roleSlug,
            'description' => "Rol {$roleSlug}",
        ]);

        return UserSystem::create([
            'first_name' => ucfirst($suffix),
            'last_name' => 'Prueba',
            'document' => "DOC-{$suffix}",
            'document_type' => 'CC',
            'phone' => '3000000000',
            'email' => "{$suffix}@example.test",
            'password' => Hash::make('password123'),
            'photo_url' => '',
            'photo_public_id' => '',
            'username' => $suffix,
            'status' => true,
            'rol_id' => $role->id,
        ]);
    }

    private function createEnrollment(Institution $institution): Enrollment
    {
        return Enrollment::create([
            'enrollment_date' => '2026-11-26',
            'status' => 'Pendiente',
            'enrollment_code' => 'MAT-' . $institution->id . '-' . fake()->unique()->numerify('#####'),
            'shift' => 'Mañana',
            'institution_id' => $institution->id,
        ]);
    }

    private function institutionData(string $suffix): array
    {
        return [
            'name_institution' => "Institución {$suffix}",
            'email_institution' => "{$suffix}@example.test",
            'phone_institution' => '3000000000',
            'address_institution' => 'Calle 1',
            'description_institution' => 'Institución de prueba',
            'nit' => "NIT-{$suffix}",
            'city' => 'Popayán',
            'logo_url' => 'https://example.test/logo.png',
            'logo_public_id' => 'logo-test',
            'imagen_url' => 'https://example.test/facade.png',
            'imagen_public_id' => 'facade-test',
            'class_start_date' => '2026-01-01',
            'class_end_date' => '2026-12-31',
        ];
    }
}
