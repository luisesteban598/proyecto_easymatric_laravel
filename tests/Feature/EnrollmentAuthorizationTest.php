<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Enrollment_Document;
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

class EnrollmentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrollment_management_requires_authentication_and_students_without_profiles_get_empty_lists(): void
    {
        $this->getJson('/v1/enrollments/list')->assertUnauthorized();

        $student = $this->createUser('estudiante', 'student');
        $this->withToken($student->createToken('test')->plainTextToken)
            ->getJson('/v1/enrollments/list')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_rectors_can_only_read_and_manage_enrollments_from_their_institution(): void
    {
        $rector = $this->createUser('rector', 'rector');
        $ownInstitution = Institution::create($this->institutionData('rector'));
        $otherInstitution = Institution::create($this->institutionData('other'));
        $rector->update(['institution_id' => $ownInstitution->id]);
        $ownEnrollment = $this->createEnrollment($ownInstitution);
        $otherEnrollment = $this->createEnrollment($otherInstitution);
        $token = $rector->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/v1/enrollments/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $ownEnrollment->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson("/v1/enrollments/{$otherEnrollment->id}")
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/enrollments/{$ownEnrollment->id}", ['status' => 'Aprobado'])
            ->assertOk()
            ->assertJsonPath('status', 'Aprobado');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/enrollments/{$ownEnrollment->id}", [
                'institution_id' => $otherInstitution->id,
            ])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/v1/enrollments/{$otherEnrollment->id}")
            ->assertNotFound();
    }

    public function test_students_can_list_only_their_own_enrollments(): void
    {
        $institution = Institution::create($this->institutionData('student-enrollments'));
        $studentUser = $this->createUser('estudiante', 'own-student-enrollment');
        $otherStudentUser = $this->createUser('estudiante', 'other-student-enrollment');
        $student = Student::create([
            'document' => 'DOC-OWN-STUDENT',
            'document_type' => 'CC',
            'user_system_id' => $studentUser->id,
            'institution_id' => $institution->id,
        ]);
        $otherStudent = Student::create([
            'document' => 'DOC-OTHER-STUDENT',
            'document_type' => 'CC',
            'user_system_id' => $otherStudentUser->id,
            'institution_id' => $institution->id,
        ]);
        $ownEnrollment = $this->createEnrollment($institution);
        $ownEnrollment->update(['student_id' => $student->id]);
        $otherEnrollment = $this->createEnrollment($institution);
        $otherEnrollment->update(['student_id' => $otherStudent->id]);

        $response = $this->withToken($studentUser->createToken('test')->plainTextToken)
            ->getJson('/v1/enrollments/list?student_id=' . $otherStudent->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $ownEnrollment->id);

        $this->assertSame(
            [$ownEnrollment->id],
            collect($response->json())->pluck('id')->all()
        );
    }

    public function test_teachers_can_only_list_enrollments_for_their_assigned_modules(): void
    {
        $institution = Institution::create($this->institutionData('teacher-enrollments'));
        $otherInstitution = Institution::create($this->institutionData('other-teacher-enrollments'));
        $teacherUser = $this->createUser('docente', 'teacher-enrollments');
        $teacher = Teacher::create([
            'specialty' => 'Matemáticas',
            'user_system_id' => $teacherUser->id,
            'institution_id' => $institution->id,
        ]);
        $module = $this->createModule($teacher);
        $student = Student::create([
            'document' => 'DOC-ASSIGNED',
            'document_type' => 'CC',
            'user_system_id' => $this->createUser('estudiante', 'assigned-student')->id,
            'institution_id' => $institution->id,
        ]);
        $unassignedStudent = Student::create([
            'document' => 'DOC-UNASSIGNED',
            'document_type' => 'CC',
            'user_system_id' => $this->createUser('estudiante', 'unassigned-student')->id,
            'institution_id' => $institution->id,
        ]);
        $foreignStudent = Student::create([
            'document' => 'DOC-FOREIGN',
            'document_type' => 'CC',
            'user_system_id' => $this->createUser('estudiante', 'foreign-student')->id,
            'institution_id' => $otherInstitution->id,
        ]);
        Module_Enrollment::create([
            'status' => 'Inscrito',
            'module_id' => $module->id,
            'student_id' => $student->id,
        ]);
        Module_Enrollment::create([
            'status' => 'Inscrito',
            'module_id' => $module->id,
            'student_id' => $foreignStudent->id,
        ]);
        $ownEnrollment = $this->createEnrollment($institution);
        $ownEnrollment->update(['student_id' => $student->id]);
        $unassignedEnrollment = $this->createEnrollment($institution);
        $unassignedEnrollment->update(['student_id' => $unassignedStudent->id]);
        $foreignEnrollment = $this->createEnrollment($otherInstitution);
        $foreignEnrollment->update(['student_id' => $foreignStudent->id]);

        $token = $teacherUser->createToken('test')->plainTextToken;
        $this->withToken($token)
            ->getJson('/v1/enrollments/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $ownEnrollment->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->putJson("/v1/enrollments/{$ownEnrollment->id}", ['status' => 'Aprobado'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/v1/enrollments/{$ownEnrollment->id}")
            ->assertForbidden();
    }

    public function test_teacher_without_assigned_modules_gets_an_empty_enrollment_list(): void
    {
        $institution = Institution::create($this->institutionData('teacher-no-modules'));
        $teacherUser = $this->createUser('docente', 'teacher-no-modules');
        Teacher::create([
            'specialty' => 'Matemáticas',
            'user_system_id' => $teacherUser->id,
            'institution_id' => $institution->id,
        ]);

        $this->withToken($teacherUser->createToken('test')->plainTextToken)
            ->getJson('/v1/enrollments/list')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_rectors_can_only_list_enrollment_documents_from_their_institution(): void
    {
        $rector = $this->createUser('rector', 'document-rector');
        $ownInstitution = Institution::create($this->institutionData('document-rector'));
        $otherInstitution = Institution::create($this->institutionData('document-other'));
        $rector->update(['institution_id' => $ownInstitution->id]);
        $ownEnrollment = $this->createEnrollment($ownInstitution);
        $otherEnrollment = $this->createEnrollment($otherInstitution);
        $ownDocument = $this->createEnrollmentDocument($ownEnrollment);
        $otherDocument = $this->createEnrollmentDocument($otherEnrollment);
        $token = $rector->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/v1/enrollment-documents/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $ownDocument->id)
            ->assertJsonMissing(['id' => $otherDocument->id]);
    }

    public function test_rectors_without_an_institution_receive_an_empty_enrollment_list(): void
    {
        $rector = $this->createUser('rector', 'rector-without-institution');
        $token = $rector->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/v1/enrollments/list')
            ->assertOk()
            ->assertExactJson([]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/v1/enrollment-documents/list')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_administrators_can_manage_enrollments_across_institutions(): void
    {
        $admin = $this->createUser('admin', 'admin');
        $institution = Institution::create($this->institutionData('admin'));
        $otherInstitution = Institution::create($this->institutionData('other-admin'));
        $enrollment = $this->createEnrollment($institution);
        $this->createEnrollment($otherInstitution);

        $adminToken = $admin->createToken('test')->plainTextToken;
        $this->withToken($adminToken)
            ->getJson('/v1/enrollments/list')
            ->assertOk()
            ->assertJsonCount(2);

        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)
            ->deleteJson("/v1/enrollments/{$enrollment->id}")
            ->assertOk();

        $this->assertDatabaseMissing('enrollments', ['id' => $enrollment->id]);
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

    private function createEnrollment(Institution $institution): Enrollment
    {
        return Enrollment::create([
            'enrollment_date' => '2026-11-26',
            'status' => 'Pendiente',
            'enrollment_code' => 'MAT-' . $institution->id . '-' . fake()->unique()->numerify('#####'),
            'shift' => 'Mañana',
            'institution_id' => $institution->id,
        ]);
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

    private function createEnrollmentDocument(Enrollment $enrollment): Enrollment_Document
    {
        return Enrollment_Document::create([
            'status' => 'Pendiente',
            'enrollment_id' => $enrollment->id,
            'file_url' => 'https://example.test/document.png',
            'file_public_id' => "document-{$enrollment->id}",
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
