<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Rol;
use App\Models\Student;
use App\Models\Student_Guardian;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentGuardianAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_guardian_routes_require_authentication(): void
    {
        $this->getJson('/v1/student-guardians/list')->assertUnauthorized();
        $this->postJson('/v1/student-guardians/store', [])
            ->assertUnauthorized();
    }

    public function test_students_only_see_their_guardians_and_cannot_manage_links(): void
    {
        $institution = Institution::create($this->institutionData('student'));
        $student = $this->createStudent('own-student', $institution);
        $otherStudent = $this->createStudent('other-student', $institution);
        $guardian = Guardian::create($this->guardianData('own'));
        $otherGuardian = Guardian::create($this->guardianData('other'));
        $ownLink = Student_Guardian::create([
            'relationship' => 'Madre',
            'is_primary' => '1',
            'student_id' => $student['profile']->id,
            'guardian_id' => $guardian->id,
        ]);
        Student_Guardian::create([
            'relationship' => 'Padre',
            'is_primary' => '1',
            'student_id' => $otherStudent['profile']->id,
            'guardian_id' => $otherGuardian->id,
        ]);

        $token = $student['user']->createToken('test')->plainTextToken;
        $this->withToken($token)
            ->getJson('/v1/student-guardians/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $ownLink->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson('/v1/student-guardians/store', [
                'relationship' => 'Acudiente',
                'is_primary' => '1',
                'student_id' => $student['profile']->id,
                'guardian_id' => $guardian->id,
            ])
            ->assertForbidden();
    }

    public function test_students_only_list_guardians_linked_to_their_own_profile(): void
    {
        $institution = Institution::create($this->institutionData('guardian-list'));
        $student = $this->createStudent('guardian-list-own', $institution);
        $otherStudent = $this->createStudent('guardian-list-other', $institution);
        $guardian = Guardian::create($this->guardianData('guardian-list-own'));
        $otherGuardian = Guardian::create($this->guardianData('guardian-list-other'));
        Student_Guardian::create([
            'relationship' => 'Madre',
            'is_primary' => '1',
            'student_id' => $student['profile']->id,
            'guardian_id' => $guardian->id,
        ]);
        Student_Guardian::create([
            'relationship' => 'Padre',
            'is_primary' => '1',
            'student_id' => $otherStudent['profile']->id,
            'guardian_id' => $otherGuardian->id,
        ]);

        $this->withToken($student['user']->createToken('test')->plainTextToken)
            ->getJson('/v1/guardians/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $guardian->id)
            ->assertJsonMissing(['id' => $otherGuardian->id]);
    }

    public function test_student_without_a_profile_or_guardians_gets_an_empty_guardian_list(): void
    {
        $student = $this->createUser('estudiante', 'guardian-list-no-profile');

        $this->withToken($student->createToken('test')->plainTextToken)
            ->getJson('/v1/guardians/list')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_admin_and_rector_can_manage_links_within_their_scope(): void
    {
        $ownInstitution = Institution::create($this->institutionData('own'));
        $otherInstitution = Institution::create($this->institutionData('other'));
        $rector = $this->createUser('rector', 'rector-link', $ownInstitution);
        $ownStudent = $this->createStudent('own-link', $ownInstitution);
        $otherStudent = $this->createStudent('other-link', $otherInstitution);
        $guardian = Guardian::create($this->guardianData('link'));
        $token = $rector->createToken('test')->plainTextToken;

        $link = $this->withToken($token)
            ->postJson('/v1/student-guardians/store', [
                'relationship' => 'Madre',
                'is_primary' => '1',
                'student_id' => $ownStudent['profile']->id,
                'guardian_id' => $guardian->id,
            ])
            ->assertOk()
            ->json();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson('/v1/student-guardians/store', [
                'relationship' => 'Padre',
                'is_primary' => '1',
                'student_id' => $otherStudent['profile']->id,
                'guardian_id' => $guardian->id,
            ])
            ->assertNotFound();

        $admin = $this->createUser('admin', 'admin-link');
        $this->app['auth']->forgetGuards();
        $this->withToken($admin->createToken('test')->plainTextToken)
            ->deleteJson("/v1/student-guardians/{$link['id']}")
            ->assertOk();

        $this->assertDatabaseMissing('student__guardians', ['id' => $link['id']]);
    }

    private function createStudent(string $suffix, Institution $institution): array
    {
        $user = $this->createUser('estudiante', $suffix, $institution);
        $profile = Student::create([
            'document' => "DOC-{$suffix}",
            'document_type' => 'CC',
            'user_system_id' => $user->id,
            'institution_id' => $institution->id,
        ]);

        return ['user' => $user, 'profile' => $profile];
    }

    private function createUser(string $roleSlug, string $suffix, ?Institution $institution = null): UserSystem
    {
        $role = Rol::create([
            'name_role' => ucfirst($roleSlug),
            'slug' => $roleSlug,
            'description' => "Rol {$roleSlug}",
        ]);

        return UserSystem::create([
            'first_name' => ucfirst($suffix),
            'last_name' => 'Prueba',
            'document' => "USER-{$suffix}",
            'document_type' => 'CC',
            'phone' => '3000000000',
            'email' => "{$suffix}@example.test",
            'password' => Hash::make('password123'),
            'photo_url' => '',
            'photo_public_id' => '',
            'username' => $suffix,
            'status' => true,
            'institution_id' => $institution?->id,
            'rol_id' => $role->id,
        ]);
    }

    private function guardianData(string $suffix): array
    {
        return [
            'first_name' => 'Acudiente',
            'last_name' => ucfirst($suffix),
            'document' => "GUARD-{$suffix}",
            'phone' => '3000000000',
            'email' => "{$suffix}@example.test",
            'document_type' => 'CC',
            'emergency_phone' => '3000000001',
        ];
    }

    private function institutionData(string $suffix): array
    {
        return [
            'name_institution' => "Institución {$suffix}",
            'email_institution' => "{$suffix}@example.test",
            'phone_institution' => '3000000000',
            'address_institution' => 'Calle 1',
            'description_institution' => 'Prueba',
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
