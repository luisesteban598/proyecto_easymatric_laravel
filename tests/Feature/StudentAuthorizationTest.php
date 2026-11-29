<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Rol;
use App\Models\Student;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_students_can_only_read_their_own_profile_and_cannot_manage_profiles(): void
    {
        $institution = Institution::create($this->institutionData('students'));
        $student = $this->createStudentUser('student-one', $institution);
        $otherStudent = $this->createStudentUser('student-two', $institution);

        $this->getJson('/v1/students/list')->assertUnauthorized();
        $this->postJson('/v1/students/store', [
            'document' => 'DOC-PUBLIC',
            'document_type' => 'CC',
        ])->assertUnauthorized();

        $token = $student['user']->createToken('test')->plainTextToken;
        $this->withToken($token)
            ->getJson('/v1/students/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $student['profile']->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson("/v1/students/{$otherStudent['profile']->id}")
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/students/{$student['profile']->id}", ['address' => 'Nueva dirección'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/v1/students/{$student['profile']->id}")
            ->assertForbidden();
    }

    public function test_rectors_are_limited_to_their_institution_and_admins_can_manage_all_profiles(): void
    {
        $ownInstitution = Institution::create($this->institutionData('rector'));
        $otherInstitution = Institution::create($this->institutionData('other'));
        $rector = $this->createUser('rector', 'rector-user', $ownInstitution);
        $ownStudent = $this->createStudentUser('own-student', $ownInstitution);
        $otherStudent = $this->createStudentUser('other-student', $otherInstitution);
        $rectorToken = $rector->createToken('test')->plainTextToken;

        $this->withToken($rectorToken)
            ->getJson('/v1/students/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $ownStudent['profile']->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($rectorToken)
            ->putJson("/v1/students/{$ownStudent['profile']->id}", ['address' => 'Dirección actualizada'])
            ->assertOk()
            ->assertJsonPath('address', 'Dirección actualizada');

        $this->app['auth']->forgetGuards();
        $this->withToken($rectorToken)
            ->putJson("/v1/students/{$ownStudent['profile']->id}", [
                'institution_id' => $otherInstitution->id,
            ])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($rectorToken)
            ->deleteJson("/v1/students/{$otherStudent['profile']->id}")
            ->assertNotFound();

        $admin = $this->createUser('admin', 'admin-user');
        $this->app['auth']->forgetGuards();
        $this->withToken($admin->createToken('test')->plainTextToken)
            ->getJson('/v1/students/list')
            ->assertOk()
            ->assertJsonCount(2);
    }

    private function createStudentUser(string $suffix, Institution $institution): array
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
