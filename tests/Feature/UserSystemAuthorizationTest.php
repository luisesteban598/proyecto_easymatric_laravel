<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserSystemAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_management_routes_require_admin_authentication(): void
    {
        $this->getJson('/v1/user-systems/list')->assertUnauthorized();

        $student = $this->createUser('estudiante', 'student');
        $studentToken = $student->createToken('test')->plainTextToken;
        $this->withToken($studentToken)
            ->getJson('/v1/user-systems/list')
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->getJson("/v1/user-systems/{$student->id}")
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->putJson("/v1/user-systems/{$student->id}", ['rol_id' => 1])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->deleteJson("/v1/user-systems/{$student->id}")
            ->assertForbidden();
    }

    public function test_public_registration_creates_only_active_students(): void
    {
        $studentRole = $this->createRole('estudiante');
        $adminRole = $this->createRole('admin');

        $this->postJson('/v1/user-systems/store', $this->registrationData('forbidden', $adminRole->id))
            ->assertForbidden();

        $this->assertDatabaseMissing('user_systems', ['email' => 'forbidden@example.test']);

        $response = $this->postJson('/v1/user-systems/store', $this->registrationData('student', $studentRole->id, false))
            ->assertCreated()
            ->assertJsonPath('data.rol_id', $studentRole->id)
            ->assertJsonPath('data.status', true)
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('user_systems', [
            'email' => 'student@example.test',
            'rol_id' => $studentRole->id,
            'status' => true,
        ]);
        $this->assertNotNull($response->json('data.student.id'));
    }

    public function test_admin_can_manage_accounts_without_exposing_password_hashes(): void
    {
        $admin = $this->createUser('admin', 'admin');
        $student = $this->createUser('estudiante', 'student');
        $token = $admin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/v1/user-systems/list')
            ->assertOk()
            ->assertJsonMissingPath('0.password');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/user-systems/{$student->id}", [
                'password' => 'new-password',
            ])
            ->assertOk()
            ->assertJsonMissingPath('password');

        $this->assertTrue(Hash::check('new-password', $student->fresh()->password));
    }

    private function createUser(string $roleSlug, string $suffix): UserSystem
    {
        $role = $this->createRole($roleSlug);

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

    private function createRole(string $slug): Rol
    {
        return Rol::create([
            'name_role' => ucfirst($slug),
            'slug' => $slug,
            'description' => "Rol {$slug}",
        ]);
    }

    private function registrationData(string $suffix, int $roleId, bool $status = true): array
    {
        return [
            'first_name' => ucfirst($suffix),
            'last_name' => 'Prueba',
            'document' => "DOC-{$suffix}",
            'document_type' => 'CC',
            'email' => "{$suffix}@example.test",
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'username' => $suffix,
            'status' => $status,
            'rol_id' => $roleId,
        ];
    }
}
