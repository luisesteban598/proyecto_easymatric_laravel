<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Rol;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstitutionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_institution_reads_remain_public_but_writes_require_a_privileged_role(): void
    {
        $this->getJson('/v1/institutions/list')->assertOk();
        $this->postJson('/v1/institutions/store', $this->institutionData('public'))
            ->assertUnauthorized();

        $student = $this->createUser('estudiante', 'student');
        $this->withToken($student->createToken('test')->plainTextToken)
            ->postJson('/v1/institutions/store', $this->institutionData('student'))
            ->assertForbidden();
    }

    public function test_rectors_can_create_and_manage_only_their_assigned_institution(): void
    {
        $rector = $this->createUser('rector', 'rector');
        $token = $rector->createToken('test')->plainTextToken;

        $createdInstitution = $this->withToken($token)
            ->postJson('/v1/institutions/store', $this->institutionData('rector'))
            ->assertOk()
            ->json();

        $this->assertDatabaseHas('user_systems', [
            'id' => $rector->id,
            'institution_id' => $createdInstitution['id'],
        ]);

        $otherInstitution = Institution::create($this->institutionData('other'));

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/institutions/{$createdInstitution['id']}", [
                'name_institution' => 'Institución actualizada',
            ])
            ->assertOk()
            ->assertJsonPath('name_institution', 'Institución actualizada');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/institutions/{$otherInstitution->id}", [
                'name_institution' => 'Cambio no autorizado',
            ])
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/v1/institutions/{$otherInstitution->id}")
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson('/v1/institutions/store', $this->institutionData('second-rector'))
            ->assertForbidden();
    }

    public function test_administrators_can_manage_any_institution(): void
    {
        $admin = $this->createUser('admin', 'admin');
        $institution = Institution::create($this->institutionData('admin'));

        $this->withToken($admin->createToken('test')->plainTextToken)
            ->putJson("/v1/institutions/{$institution->id}", [
                'name_institution' => 'Institución administrada',
            ])
            ->assertOk()
            ->assertJsonPath('name_institution', 'Institución administrada');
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
