<?php

namespace Tests\Feature;

use App\Models\Grade;
use App\Models\Module;
use App\Models\Module_Enrollment;
use App\Models\Rol;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\UserSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherModuleIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_teacher_roles_can_access_grades_even_if_another_role_has_a_teacher_profile(): void
    {
        $studentRole = Rol::create([
            'name_role' => 'Estudiante',
            'slug' => 'student',
            'description' => 'Rol de estudiante',
        ]);
        $institutionId = DB::table('institutions')->insertGetId([
            'name_institution' => 'Institución de prueba',
            'email_institution' => 'institution@example.test',
            'phone_institution' => '3000000000',
            'address_institution' => 'Calle 1',
            'description_institution' => 'Prueba',
            'nit' => '900000001',
            'city' => 'Popayán',
            'logo_url' => 'https://example.test/logo.png',
            'logo_public_id' => 'logo-test',
            'imagen_url' => 'https://example.test/facade.png',
            'imagen_public_id' => 'facade-test',
            'class_start_date' => '2026-01-01',
            'class_end_date' => '2026-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $student = UserSystem::create([
            'first_name' => 'Estudiante',
            'last_name' => 'ConPerfilDocente',
            'document' => 'DOC-STUDENT',
            'document_type' => 'CC',
            'phone' => '3000000000',
            'email' => 'student@example.test',
            'password' => Hash::make('password123'),
            'photo_url' => '',
            'photo_public_id' => '',
            'username' => 'student',
            'status' => true,
            'institution_id' => $institutionId,
            'rol_id' => $studentRole->id,
        ]);
        $teacherProfile = Teacher::create([
            'specialty' => 'Matemáticas',
            'user_system_id' => $student->id,
            'institution_id' => $institutionId,
        ]);
        $module = $this->createModule($teacherProfile->id, 'Módulo asignado');
        $grade = Grade::create([
            'grade' => 4.5,
            'evaluation_type' => 'Parcial',
            'registration_date' => '2026-01-15',
            'recovery_grade' => 0,
            'module_id' => $module->id,
        ]);

        $this->withToken($student->createToken('test')->plainTextToken)
            ->getJson("/v1/grades/{$grade->id}")
            ->assertForbidden();
    }

    public function test_grade_writes_require_the_student_to_be_enrolled_in_the_module(): void
    {
        $teacherRole = Rol::create([
            'name_role' => 'Docente',
            'slug' => 'docente',
            'description' => 'Rol de docente',
        ]);
        $institutionId = DB::table('institutions')->insertGetId([
            'name_institution' => 'Institución de prueba',
            'email_institution' => 'institution@example.test',
            'phone_institution' => '3000000000',
            'address_institution' => 'Calle 1',
            'description_institution' => 'Prueba',
            'nit' => '900000001',
            'city' => 'Popayán',
            'logo_url' => 'https://example.test/logo.png',
            'logo_public_id' => 'logo-test',
            'imagen_url' => 'https://example.test/facade.png',
            'imagen_public_id' => 'facade-test',
            'class_start_date' => '2026-01-01',
            'class_end_date' => '2026-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $teacher = $this->createTeacher($teacherRole, $institutionId, 'grade-teacher');
        $module = $this->createModule($teacher['teacher_id'], 'Módulo de calificaciones');
        $enrolledStudent = $this->createStudent();
        $otherStudent = $this->createStudent();

        Module_Enrollment::create([
            'status' => 'Inscrito',
            'module_id' => $module->id,
            'student_id' => $enrolledStudent->id,
        ]);

        $payload = [
            'grade' => 4.5,
            'evaluation_type' => 'Final',
            'registration_date' => '2026-01-15',
            'recovery_grade' => 0,
            'module_id' => $module->id,
            'student_id' => $enrolledStudent->id,
        ];

        $grade = $this->withToken($teacher['token'])
            ->postJson('/v1/grades/store', $payload)
            ->assertOk()
            ->assertJsonPath('student_id', $enrolledStudent->id)
            ->json();

        $this->app['auth']->forgetGuards();
        $this->withToken($teacher['token'])
            ->postJson('/v1/grades/store', [...$payload, 'student_id' => $otherStudent->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('student_id');

        $this->app['auth']->forgetGuards();
        $this->withToken($teacher['token'])
            ->putJson("/v1/grades/{$grade['id']}", ['student_id' => $otherStudent->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('student_id');

        $this->assertDatabaseHas('grades', [
            'id' => $grade['id'],
            'student_id' => $enrolledStudent->id,
        ]);
    }

    public function test_students_only_list_and_create_their_own_module_enrollments(): void
    {
        $teacherRole = Rol::create([
            'name_role' => 'Docente',
            'slug' => 'docente',
            'description' => 'Rol de docente',
        ]);
        $studentRole = Rol::create([
            'name_role' => 'Estudiante',
            'slug' => 'estudiante',
            'description' => 'Rol de estudiante',
        ]);
        $institutionId = $this->createInstitution();
        $teacher = $this->createTeacher($teacherRole, $institutionId, 'enrollment-teacher');
        $module = $this->createModule($teacher['teacher_id'], 'Módulo de inscripción');
        $student = $this->createStudentUser($studentRole, $institutionId, 'student-one');
        $otherStudent = $this->createStudentUser($studentRole, $institutionId, 'student-two');

        Module_Enrollment::create([
            'status' => 'inscrito',
            'module_id' => $module->id,
            'student_id' => $otherStudent['student']->id,
        ]);

        $studentToken = $student['user']->createToken('test')->plainTextToken;
        $this->withToken($studentToken)
            ->getJson('/v1/module-enrollments/list?student_id=' . $otherStudent['student']->id)
            ->assertOk()
            ->assertJsonCount(0);

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->postJson('/v1/module-enrollments/store', [
                'module_id' => $module->id,
                'student_id' => $otherStudent['student']->id,
                'status' => 'aprobado',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('module__enrollments', [
            'module_id' => $module->id,
            'student_id' => $student['student']->id,
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->postJson('/v1/module-enrollments/store', [
                'module_id' => $module->id,
                'student_id' => $student['student']->id,
                'status' => 'aprobado',
            ])
            ->assertOk()
            ->assertJsonPath('student_id', $student['student']->id)
            ->assertJsonPath('status', 'inscrito');

        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->getJson('/v1/module-enrollments/list?student_id=' . $otherStudent['student']->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.student_id', $student['student']->id);
    }

    public function test_teacher_login_only_lists_and_opens_modules_owned_by_their_profile(): void
    {
        $role = Rol::create([
            'name_role' => 'Docente',
            'slug' => 'docente',
            'description' => 'Rol de docente',
        ]);
        $institutionId = DB::table('institutions')->insertGetId([
            'name_institution' => 'Institución de prueba',
            'email_institution' => 'institution@example.test',
            'phone_institution' => '3000000000',
            'address_institution' => 'Calle 1',
            'description_institution' => 'Prueba',
            'nit' => '900000001',
            'city' => 'Popayán',
            'logo_url' => 'https://example.test/logo.png',
            'logo_public_id' => 'logo-test',
            'imagen_url' => 'https://example.test/facade.png',
            'imagen_public_id' => 'facade-test',
            'class_start_date' => '2026-01-01',
            'class_end_date' => '2026-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $firstTeacher = $this->createTeacher($role, $institutionId, 'ana');
        $secondTeacher = $this->createTeacher($role, $institutionId, 'luis');
        $firstModule = $this->createModule($firstTeacher['teacher_id'], 'Módulo de Ana');
        $secondModule = $this->createModule($secondTeacher['teacher_id'], 'Módulo de Luis');
        Module_Enrollment::create([
            'status' => 'Inscrito',
            'module_id' => $firstModule->id,
        ]);
        Module_Enrollment::create([
            'status' => 'Inscrito',
            'module_id' => $secondModule->id,
        ]);

        $this->getJson('/v1/teachers/list')
            ->assertOk()
            ->assertJsonPath('0.user_system.first_name', 'Ana')
            ->assertJsonPath('0.user_system.last_name', 'Docente');

        $this->app['auth']->forgetGuards();
        $this->withToken($firstTeacher['token'])
            ->getJson('/v1/teacher/profile')
            ->assertOk()
            ->assertJsonPath('teacher.id', $firstTeacher['teacher_id'])
            ->assertJsonPath('teacher.user.email', 'ana@example.test')
            ->assertJsonPath('teacher.institution.name_institution', 'Institución de prueba');

        $unlinkedUser = UserSystem::create([
            'first_name' => 'Sin',
            'last_name' => 'Perfil',
            'document' => 'DOC-ORPHAN',
            'document_type' => 'CC',
            'phone' => '3000000000',
            'email' => 'orphan@example.test',
            'password' => Hash::make('password123'),
            'photo_url' => '',
            'photo_public_id' => '',
            'username' => 'orphan',
            'status' => true,
            'institution_id' => $institutionId,
            'rol_id' => $role->id,
        ]);
        $this->assertDatabaseMissing('teachers', ['user_system_id' => $unlinkedUser->id]);
        $this->app['auth']->forgetGuards();
        $this->withToken($unlinkedUser->createToken('test')->plainTextToken)
            ->getJson('/v1/teacher/profile')
            ->assertForbidden()
            ->assertJsonPath('message', 'La cuenta no tiene un perfil docente asociado.');

        $this->app['auth']->forgetGuards();
        $this->withToken($firstTeacher['token'])
            ->getJson('/v1/modules/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $firstModule->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($firstTeacher['token'])
            ->getJson('/v1/modules/' . $firstModule->id)
            ->assertOk()
            ->assertJsonPath('id', $firstModule->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($firstTeacher['token'])
            ->getJson('/v1/module-enrollments/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.module_id', $firstModule->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($firstTeacher['token'])
            ->getJson("/v1/modules/{$secondModule->id}")
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($firstTeacher['token'])
            ->putJson("/v1/modules/{$firstModule->id}", ['name_module' => 'Módulo corregido'])
            ->assertOk()
            ->assertJsonPath('name_module', 'Módulo corregido')
            ->assertJsonPath('description_module', 'Módulo de prueba');

        $this->app['auth']->forgetGuards();
        $this->withToken($firstTeacher['token'])
            ->putJson("/v1/modules/{$secondModule->id}", ['name_module' => 'No autorizado'])
            ->assertNotFound();

        foreach (['1', '0'] as $booleanValue) {
            $this->app['auth']->forgetGuards();
            $this->withToken($firstTeacher['token'])
                ->postJson('/v1/modules/store', [
                    'name_module' => 'Módulo de prueba',
                    'description_module' => 'Descripción',
                    'schedule' => 'Lunes',
                    'duration' => '12 semanas',
                    'seats' => 20,
                    'weekly_hours' => 2,
                    'enrollment_opens_at' => '2026-01-01',
                    'enrollment_closes_at' => '2026-12-01',
                    'allow_self_enrollment' => $booleanValue,
                    'is_published' => '1',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['syllabus'])
                ->assertJsonMissingValidationErrors(['allow_self_enrollment']);
        }
    }

    private function createTeacher(Rol $role, int $institutionId, string $suffix): array
    {
        $adminRole = Rol::firstOrCreate(
            ['slug' => 'admin'],
            [
                'name_role' => 'Admin',
                'description' => 'Rol administrador',
            ],
        );
        $admin = UserSystem::create([
            'first_name' => 'Admin',
            'last_name' => 'Prueba',
            'document' => "DOC-ADMIN-{$suffix}",
            'document_type' => 'CC',
            'phone' => '3000000000',
            'email' => "admin-{$suffix}@example.test",
            'password' => Hash::make('password123'),
            'photo_url' => '',
            'photo_public_id' => '',
            'username' => "admin-{$suffix}",
            'status' => true,
            'rol_id' => $adminRole->id,
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($admin->createToken('test')->plainTextToken)
            ->postJson('/v1/user-systems/store', [
                'first_name' => ucfirst($suffix),
                'last_name' => 'Docente',
                'document' => "DOC-{$suffix}",
                'document_type' => 'CC',
                'phone' => '3000000000',
                'email' => "{$suffix}@example.test",
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'username' => $suffix,
                'status' => true,
                'institution_id' => $institutionId,
                'rol_id' => $role->id,
                'specialty' => 'Matemáticas',
            ])->assertCreated()
            ->assertJsonPath('data.teacher.specialty', 'Matemáticas');

        $this->app['auth']->forgetGuards();
        $login = $this->postJson('/v1/login', [
            'identifier' => "{$suffix}@example.test",
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('user.teacher_id', DB::table('teachers')
                ->where('user_system_id', DB::table('user_systems')->where('username', $suffix)->value('id'))
                ->value('id'));

        return [
            'token' => $login->json('token'),
            'teacher_id' => $login->json('user.teacher_id'),
        ];
    }

    private function createModule(int $teacherId, string $name): Module
    {
        return Module::create([
            'name_module' => $name,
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
            'teacher_id' => $teacherId,
        ]);
    }

    private function createInstitution(): int
    {
        return DB::table('institutions')->insertGetId([
            'name_institution' => 'Institución de prueba',
            'email_institution' => 'institution@example.test',
            'phone_institution' => '3000000000',
            'address_institution' => 'Calle 1',
            'description_institution' => 'Prueba',
            'nit' => '900000001',
            'city' => 'Popayán',
            'logo_url' => 'https://example.test/logo.png',
            'logo_public_id' => 'logo-test',
            'imagen_url' => 'https://example.test/facade.png',
            'imagen_public_id' => 'facade-test',
            'class_start_date' => '2026-01-01',
            'class_end_date' => '2026-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createStudentUser(Rol $role, int $institutionId, string $suffix): array
    {
        $user = UserSystem::create([
            'first_name' => ucfirst($suffix),
            'last_name' => 'Estudiante',
            'document' => "DOC-{$suffix}",
            'document_type' => 'CC',
            'phone' => '3000000000',
            'email' => "{$suffix}@example.test",
            'password' => Hash::make('password123'),
            'photo_url' => '',
            'photo_public_id' => '',
            'username' => $suffix,
            'status' => true,
            'institution_id' => $institutionId,
            'rol_id' => $role->id,
        ]);

        return [
            'user' => $user,
            'student' => $this->createStudent($user->id),
        ];
    }

    private function createStudent(?int $userSystemId = null): Student
    {
        return Student::create([
            'birth_date' => '2010-01-01',
            'gender' => 'Femenino',
            'address' => 'Calle 1',
            'socieconomic_stratum' => 2,
            'user_system_id' => $userSystemId,
        ]);
    }
}
