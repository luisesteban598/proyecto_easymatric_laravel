<?php

namespace Tests\Feature;

use App\Models\Rol;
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

    public function test_students_cannot_access_teacher_guardian_or_staff_management_routes(): void
    {
        $student = $this->createUser('estudiante', 'student-profile');
        $token = $student->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/v1/teachers/list')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/v1/guardians/list')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/v1/staff-profiles/list')->assertForbidden();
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
}
