<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Institution;
use App\Models\Guardian;
use App\Models\Teacher;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_api_routes_require_authentication(): void
    {
        $this->getJson('/v1/teachers/list')->assertUnauthorized();
        $this->getJson('/v1/guardians/list')->assertUnauthorized();
        $this->getJson('/v1/staff-profiles/list')->assertUnauthorized();
    }

    public function test_students_can_only_read_the_basic_teacher_list_and_cannot_manage_profiles(): void
    {
        $student = $this->createUser('estudiante', 'student-profile');
        $teacherUser = $this->createUser('docente', 'catalog-teacher');
        $institution = $this->createInstitution();
        $teacher = Teacher::create([
            'specialty' => 'Matemáticas',
            'user_system_id' => $teacherUser->id,
            'institution_id' => $institution->id,
        ]);
        $token = $student->createToken('test')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/v1/teachers/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $teacher->id)
            ->assertJsonPath('0.specialty', 'Matemáticas')
            ->assertJsonPath('0.user_system.first_name', 'Catalog-teacher')
            ->assertJsonPath('0.institution.name_institution', 'Institución de prueba');
        $teacherData = $response->json('0');
        $this->assertEqualsCanonicalizing(
            ['id', 'specialty', 'institution_id', 'user_system', 'institution'],
            array_keys($teacherData)
        );
        $this->assertEqualsCanonicalizing(
            ['first_name', 'middle_name', 'last_name', 'second_last_name'],
            array_keys($teacherData['user_system'])
        );
        $this->assertEqualsCanonicalizing(
            ['id', 'name_institution'],
            array_keys($teacherData['institution'])
        );
        $response->assertJsonMissingPath('0.user_system.email')
            ->assertJsonMissingPath('0.user_system.phone')
            ->assertJsonMissingPath('0.user_system.document')
            ->assertJsonMissingPath('0.user_system.password');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/v1/teachers/{$teacher->id}")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/v1/teachers/store', [])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson("/v1/teachers/{$teacher->id}", [])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->deleteJson("/v1/teachers/{$teacher->id}")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/v1/guardians/list')
            ->assertOk()
            ->assertExactJson([]);
        $guardian = Guardian::create([
            'first_name' => 'Acudiente',
            'last_name' => 'Prueba',
            'document' => 'DOC-GUARDIAN',
            'phone' => '3000000000',
            'email' => 'guardian@example.test',
            'document_type' => 'CC',
            'emergency_phone' => '3000000001',
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/v1/guardians/store', [])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson("/v1/guardians/{$guardian->id}", [])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->deleteJson("/v1/guardians/{$guardian->id}")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/v1/staff-profiles/list')->assertForbidden();
    }

    public function test_students_can_read_requirement_types(): void
    {
        $student = $this->createUser('estudiante', 'student-requirement-types');

        $this->withToken($student->createToken('test')->plainTextToken)
            ->getJson('/v1/requirement-types/list')
            ->assertOk();
    }

    public function test_admin_can_list_teacher_guardian_and_staff_profiles(): void
    {
        $admin = $this->createUser('admin', 'admin-profile');
        $token = $admin->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/v1/teachers/list')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/v1/guardians/list')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/v1/staff-profiles/list')->assertOk();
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

    private function createInstitution(): Institution
    {
        return Institution::create([
            'name_institution' => 'Institución de prueba',
            'email_institution' => 'institucion@example.test',
            'phone_institution' => '3000000000',
            'address_institution' => 'Calle de prueba',
            'description_institution' => 'Institución usada en pruebas',
            'nit' => '900000000-1',
            'city' => 'Popayán',
            'logo_url' => '',
            'logo_public_id' => '',
            'imagen_url' => '',
            'imagen_public_id' => '',
            'class_start_date' => '2026-01-01',
            'class_end_date' => '2026-12-31',
        ]);
    }
}
