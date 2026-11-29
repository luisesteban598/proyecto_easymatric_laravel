<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DocumentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_routes_require_authentication(): void
    {
        $this->getJson('/v1/enrollment-documents/list')->assertUnauthorized();
        $this->postJson('/v1/enrollment-documents/store', [])
            ->assertUnauthorized();
        $this->getJson('/v1/institution-documents/list')->assertUnauthorized();
        $this->postJson('/v1/institution-documents/store', [])
            ->assertUnauthorized();
    }

    public function test_students_cannot_list_or_manage_institution_documents(): void
    {
        $student = $this->createUser('estudiante', 'student-doc');

        $this->withToken($student->createToken('test')->plainTextToken)
            ->getJson('/v1/institution-documents/list')
            ->assertForbidden();
    }

    public function test_admin_can_list_document_collections(): void
    {
        $admin = $this->createUser('admin', 'admin-doc');
        $token = $admin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/v1/enrollment-documents/list')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/v1/institution-documents/list')
            ->assertOk();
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
