<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Institution;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserSystemAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_is_forbidden_to_students_and_teachers_and_delete_remains_admin_only(): void
    {
        $this->getJson('/v1/user-systems/list')->assertUnauthorized();

        $student = $this->createUser('estudiante', 'student');
        $studentToken = $student->createToken('test')->plainTextToken;
        $this->withToken($studentToken)
            ->getJson('/v1/user-systems/list')
            ->assertForbidden();

        $teacher = $this->createUser('docente', 'teacher');
        $teacherToken = $teacher->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($teacherToken)
            ->getJson('/v1/user-systems/list')
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->getJson("/v1/user-systems/{$student->id}")
            ->assertOk()
            ->assertJsonPath('id', $student->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->putJson("/v1/user-systems/{$student->id}", ['rol_id' => 1])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->deleteJson("/v1/user-systems/{$student->id}")
            ->assertForbidden();
    }

    public function test_rector_lists_only_teachers_at_their_institution_with_limited_fields(): void
    {
        $institution = $this->createInstitution();
        $otherInstitution = $this->createInstitution();
        $rector = $this->createUser('rector', 'list-rector');
        $rector->update(['institution_id' => $institution->id]);
        $sameInstitutionTeacher = $this->createUser('docente', 'same-institution-teacher');
        $sameInstitutionTeacher->update(['institution_id' => $institution->id]);
        $otherInstitutionTeacher = $this->createUser('docente', 'other-institution-teacher');
        $otherInstitutionTeacher->update(['institution_id' => $otherInstitution->id]);
        $admin = $this->createUser('administrador', 'list-admin');
        $otherRector = $this->createUser('rector', 'other-rector');
        $student = $this->createUser('estudiante', 'list-student');

        $token = $rector->createToken('test')->plainTextToken;
        $response = $this->withToken($token)
            ->getJson('/v1/user-systems/list')
            ->assertOk();

        $this->assertSame(
            [$sameInstitutionTeacher->id],
            collect($response->json())->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing([
            'id',
            'first_name',
            'middle_name',
            'last_name',
            'second_last_name',
            'email',
            'phone',
            'document',
            'rol_id',
            'status',
            'institution_id',
        ], array_keys($response->json('0')));
        $response->assertJsonMissingPath('0.password')
            ->assertJsonMissingPath('0.remember_token');

        $this->assertNotContains($admin->id, collect($response->json())->pluck('id')->all());
        $this->assertNotContains($otherRector->id, collect($response->json())->pluck('id')->all());
        $this->assertNotContains($student->id, collect($response->json())->pluck('id')->all());
        $this->assertNotContains($otherInstitutionTeacher->id, collect($response->json())->pluck('id')->all());
    }

    public function test_rector_without_an_institution_gets_an_empty_list(): void
    {
        $rector = $this->createUser('rector', 'unassigned-rector');
        $institution = $this->createInstitution();
        $teacher = $this->createUser('docente', 'unassigned-teacher');
        $teacher->update(['institution_id' => $institution->id]);

        $this->withToken($rector->createToken('test')->plainTextToken)
            ->getJson('/v1/user-systems/list')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_users_can_view_their_own_account_and_admins_can_view_any_account(): void
    {
        $student = $this->createUser('estudiante', 'self-student');
        $rector = $this->createUser('rector', 'self-rector');
        $otherUser = $this->createUser('estudiante', 'other-user');
        $admin = $this->createUser('administrador', 'self-admin');

        $this->getJson("/v1/user-systems/{$student->id}")->assertUnauthorized();

        foreach ([$student, $rector] as $user) {
            $token = $user->createToken('test')->plainTextToken;
            $this->app['auth']->forgetGuards();
            $this->withToken($token)
                ->getJson("/v1/user-systems/{$user->id}")
                ->assertOk()
                ->assertJsonPath('id', $user->id);

            $this->app['auth']->forgetGuards();
            $this->withToken($token)
                ->getJson("/v1/user-systems/{$otherUser->id}")
                ->assertForbidden();
        }

        $adminToken = $admin->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)
            ->getJson("/v1/user-systems/{$otherUser->id}")
            ->assertOk()
            ->assertJsonPath('id', $otherUser->id);
    }

    public function test_rectors_can_update_only_their_own_profile_and_associate_an_institution_once(): void
    {
        $rector = $this->createUser('rector', 'profile-rector');
        $otherUser = $this->createUser('estudiante', 'profile-student');
        $institution = $this->createInstitution();
        $otherInstitution = $this->createInstitution();
        $token = $rector->createToken('test')->plainTextToken;
        $roleId = $rector->rol_id;
        $status = $rector->status;

        $this->withToken($token)
            ->putJson("/v1/user-systems/{$rector->id}", [
                'first_name' => 'Rector actualizado',
                'phone' => '3111111111',
                'rol_id' => $otherUser->rol_id,
                'status' => false,
            ])
            ->assertOk()
            ->assertJsonPath('first_name', 'Rector actualizado')
            ->assertJsonPath('phone', '3111111111');

        $this->assertSame($roleId, $rector->fresh()->rol_id);
        $this->assertSame((bool) $status, (bool) $rector->fresh()->status);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/user-systems/{$otherUser->id}", ['first_name' => 'No autorizado'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/user-systems/{$rector->id}", [
                'institution_id' => $institution->id,
                'photo_url' => null,
            ])
            ->assertOk()
            ->assertJsonPath('institution_id', $institution->id)
            ->assertJsonPath('photo_url', '');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/user-systems/{$rector->id}", ['institution_id' => $otherInstitution->id])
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

    public function test_public_registration_only_allows_students_without_a_code(): void
    {
        $roles = $this->registrationRoles();
        $institutionId = $this->createInstitution()->id;

        $this->postJson('/v1/user-systems/store', $this->registrationDataForRole(
            'public-student',
            'estudiante',
            $roles['estudiante']->id
        ))->assertCreated();

        foreach (['administrador', 'rector', 'docente'] as $role) {
            $this->postJson('/v1/user-systems/store', $this->registrationDataForRole(
                "no-code-{$role}",
                $role,
                $roles[$role]->id,
                $institutionId
            ))
                ->assertForbidden()
                ->assertJsonPath('message', 'No tienes autorización para crear este tipo de cuenta');
        }
    }

    public function test_each_privileged_role_accepts_its_own_code(): void
    {
        $codes = $this->configureRegistrationCodes();
        $roles = $this->registrationRoles();
        $institutionId = $this->createInstitution()->id;

        foreach (['administrador', 'rector', 'docente'] as $role) {
            $data = $this->registrationDataForRole(
                "authorized-{$role}",
                $role,
                $roles[$role]->id,
                $institutionId
            );
            $data['authorization_code'] = $codes[$role];

            $this->postJson('/v1/user-systems/store', $data)
                ->assertCreated()
                ->assertJsonMissingPath('data.authorization_code')
                ->assertDontSee($codes[$role]);
        }
    }

    public function test_a_registration_code_only_authorizes_its_matching_role(): void
    {
        $codes = $this->configureRegistrationCodes();
        $roles = $this->registrationRoles();
        $institutionId = $this->createInstitution()->id;

        foreach ([
            ['target' => 'administrador', 'code_role' => 'rector'],
            ['target' => 'rector', 'code_role' => 'docente'],
            ['target' => 'docente', 'code_role' => 'administrador'],
        ] as $case) {
            $data = $this->registrationDataForRole(
                "wrong-code-{$case['target']}",
                $case['target'],
                $roles[$case['target']]->id,
                $institutionId
            );
            $data['authorization_code'] = $codes[$case['code_role']];

            $this->postJson('/v1/user-systems/store', $data)
                ->assertForbidden()
                ->assertJsonPath('message', 'No tienes autorización para crear este tipo de cuenta')
                ->assertDontSee($codes[$case['code_role']]);
        }
    }

    public function test_admin_token_can_create_each_privileged_role(): void
    {
        $roles = $this->registrationRoles();
        $institutionId = $this->createInstitution()->id;
        $admin = $this->createUser('administrador', 'token-admin');
        $token = $admin->createToken('test')->plainTextToken;

        foreach (['administrador', 'rector', 'docente'] as $role) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)
                ->postJson('/v1/user-systems/store', $this->registrationDataForRole(
                    "token-created-{$role}",
                    $role,
                    $roles[$role]->id,
                    $institutionId
                ))
                ->assertCreated()
                ->assertJsonMissingPath('data.authorization_code');
        }
    }

    public function test_verify_code_accepts_correct_codes_and_rejects_wrong_or_empty_codes(): void
    {
        $codes = $this->configureRegistrationCodes();

        foreach (['administrador', 'rector', 'docente'] as $role) {
            $this->postJson('/v1/user-systems/verify-code', [
                'role' => $role,
                'authorization_code' => $codes[$role],
            ])->assertOk()->assertExactJson(['valid' => true]);
        }

        $this->postJson('/v1/user-systems/verify-code', [
            'role' => 'administrador',
            'authorization_code' => 'wrong-code',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Código de autorización incorrecto')
            ->assertDontSee('wrong-code');

        $this->postJson('/v1/user-systems/verify-code', [
            'role' => 'rector',
            'authorization_code' => '',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Código de autorización incorrecto');
    }

    public function test_verify_code_rejects_roles_with_unconfigured_codes(): void
    {
        config(['app.registration_codes' => [
            'administrador' => 'configured-admin-code',
            'rector' => 'configured-rector-code',
            'docente' => '',
        ]]);

        $this->postJson('/v1/user-systems/verify-code', [
            'role' => 'docente',
            'authorization_code' => 'any-code',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Código de autorización incorrecto');
    }

    public function test_verify_code_validates_the_requested_role(): void
    {
        $this->postJson('/v1/user-systems/verify-code', [
            'role' => 'estudiante',
            'authorization_code' => 'any-code',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_registration_rejects_roles_outside_the_allowed_list(): void
    {
        $role = $this->createRole('coordinador');

        $this->postJson('/v1/user-systems/store', $this->registrationData('unlisted-role', $role->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rol_id');
    }

    public function test_admin_can_manage_accounts_without_exposing_password_hashes(): void
    {
        $admin = $this->createUser('admin', 'admin');
        $student = $this->createUser('estudiante', 'student');
        $rector = $this->createUser('rector', 'admin-list-rector');
        $teacher = $this->createUser('docente', 'admin-list-teacher');
        $token = $admin->createToken('test')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/v1/user-systems/list')
            ->assertOk()
            ->assertJsonMissingPath('0.password');
        $this->assertEqualsCanonicalizing(
            [$admin->id, $student->id, $rector->id, $teacher->id],
            collect($response->json())->pluck('id')->all()
        );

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

    private function registrationRoles(): array
    {
        $roles = [];
        foreach (['administrador', 'rector', 'docente', 'estudiante'] as $slug) {
            $roles[$slug] = $this->createRole($slug);
        }

        return $roles;
    }

    private function configureRegistrationCodes(): array
    {
        $codes = [
            'administrador' => 'test-admin-registration-code',
            'rector' => 'test-rector-registration-code',
            'docente' => 'test-docente-registration-code',
        ];

        config(['app.registration_codes' => $codes]);

        return $codes;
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
            'city' => 'Ciudad',
            'logo_url' => '',
            'logo_public_id' => '',
            'imagen_url' => '',
            'imagen_public_id' => '',
            'class_start_date' => '2026-01-01',
            'class_end_date' => '2026-12-31',
        ]);
    }

    private function registrationDataForRole(
        string $suffix,
        string $roleSlug,
        int $roleId,
        ?int $institutionId = null
    ): array {
        $data = $this->registrationData($suffix, $roleId);

        if ($roleSlug === 'docente') {
            $data['institution_id'] = $institutionId;
            $data['specialty'] = 'Matemáticas';
        }

        return $data;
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
