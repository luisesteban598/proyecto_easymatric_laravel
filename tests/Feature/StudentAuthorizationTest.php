<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Module;
use App\Models\Module_Enrollment;
use App\Models\Rol;
use App\Models\Student;
use App\Models\Teacher;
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
        $otherInstitution = Institution::create($this->institutionData('other-update'));
        $student = $this->createStudentUser('student-one', $institution);
        $otherStudent = $this->createStudentUser('student-two', $institution);

        $this->getJson('/v1/students/list')->assertUnauthorized();
        $this->postJson('/v1/students/store', [
            'document' => 'DOC-PUBLIC',
            'document_type' => 'CC',
        ])->assertUnauthorized();

        $token = $student['user']->createToken('test')->plainTextToken;
        $this->withToken($token)
            ->getJson('/v1/students/list?student_id=' . $otherStudent['profile']->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $student['profile']->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson("/v1/students/{$student['profile']->id}")
            ->assertOk()
            ->assertJsonPath('id', $student['profile']->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson("/v1/students/{$otherStudent['profile']->id}")
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/students/{$student['profile']->id}", [
                'address' => 'Nueva dirección',
                'user_system_id' => $otherStudent['user']->id,
                'institution_id' => $otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('address', 'Nueva dirección')
            ->assertJsonPath('user_system_id', $student['user']->id)
            ->assertJsonPath('institution_id', $institution->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/students/{$otherStudent['profile']->id}", ['address' => 'Cambio no autorizado'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/v1/students/{$student['profile']->id}")
            ->assertForbidden();
    }

    public function test_student_without_a_profile_gets_an_empty_list(): void
    {
        $student = $this->createUser('estudiante', 'student-without-profile');

        $this->withToken($student->createToken('test')->plainTextToken)
            ->getJson('/v1/students/list')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_teachers_can_only_list_students_in_their_assigned_modules(): void
    {
        $institution = Institution::create($this->institutionData('teacher-students'));
        $otherInstitution = Institution::create($this->institutionData('other-teacher-students'));
        $teacherUser = $this->createUser('docente', 'teacher-students');
        $teacher = Teacher::create([
            'specialty' => 'Matemáticas',
            'user_system_id' => $teacherUser->id,
            'institution_id' => $institution->id,
        ]);
        $module = $this->createModule($teacher);
        $student = $this->createStudentUser('assigned-to-teacher', $institution);
        $unassignedStudent = $this->createStudentUser('not-assigned-to-teacher', $institution);
        $foreignStudent = $this->createStudentUser('foreign-to-teacher', $otherInstitution);
        Module_Enrollment::create([
            'status' => 'Inscrito',
            'module_id' => $module->id,
            'student_id' => $student['profile']->id,
        ]);
        Module_Enrollment::create([
            'status' => 'Inscrito',
            'module_id' => $module->id,
            'student_id' => $foreignStudent['profile']->id,
        ]);

        $token = $teacherUser->createToken('test')->plainTextToken;
        $this->withToken($token)
            ->getJson('/v1/students/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $student['profile']->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/students/{$student['profile']->id}", ['address' => 'Cambio no autorizado'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/v1/students/{$student['profile']->id}")
            ->assertForbidden();
    }

    public function test_teacher_without_assigned_modules_gets_an_empty_student_list(): void
    {
        $institution = Institution::create($this->institutionData('teacher-no-modules'));
        $teacherUser = $this->createUser('docente', 'teacher-no-modules');
        Teacher::create([
            'specialty' => 'Matemáticas',
            'user_system_id' => $teacherUser->id,
            'institution_id' => $institution->id,
        ]);

        $this->withToken($teacherUser->createToken('test')->plainTextToken)
            ->getJson('/v1/students/list')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_rectors_without_an_institution_receive_an_empty_student_list(): void
    {
        $rector = $this->createUser('rector', 'rector-without-institution');

        $this->withToken($rector->createToken('test')->plainTextToken)
            ->getJson('/v1/students/list')
            ->assertOk()
            ->assertExactJson([]);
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

    private function createModule(Teacher $teacher): Module
    {
        return Module::create([
            'name_module' => 'Módulo asignado',
            'description_module' => 'Módulo de prueba',
            'schedule' => 'Lunes',
            'duration' => '12 semanas',
            'seats' => 20,
            'syllabus_url' => 'https://example.test/syllabus.png',
            'syllabus_public_id' => 'syllabus-test',
            'weekly_hours' => 2,
            'enrollment_opens_at' => '2026-01-01',
            'enrollment_closes_at' => '2026-12-01',
            'allow_self_enrollment' => true,
            'is_published' => true,
            'teacher_id' => $teacher->id,
        ]);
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
