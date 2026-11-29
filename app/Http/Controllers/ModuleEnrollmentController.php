<?php

namespace App\Http\Controllers;

use App\Models\Module_Enrollment;
use App\Models\Module;
use App\Models\Student;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ModuleEnrollmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Module_Enrollment::query();
        $user = $request->user();

        if ($this->isTeacher($user)) {
            $teacherId = $this->teacherId($user);
            abort_unless($teacherId, 403, 'La cuenta no tiene un perfil docente asociado.');
            $query->whereHas('module', fn ($moduleQuery) => $moduleQuery->where('teacher_id', $teacherId));
        } elseif ($this->isStudent($user)) {
            $studentId = $this->studentId($user);
            abort_unless($studentId, 403, 'La cuenta no tiene un perfil de estudiante asociado.');
            $query->where('student_id', $studentId);
        } else {
            abort_unless($this->isAdmin($user), 403);
        }

        $moduleEnrollments = $query->get();
        return response()->json($moduleEnrollments);
    }



    public function store(Request $request)
    {
        $user = $request->user();
        $isAdmin = $this->isAdmin($user);
        $isStudent = $this->isStudent($user);
        abort_unless($isAdmin || $isStudent, 403);

        $studentId = $isStudent ? $this->studentId($user) : null;
        if ($isStudent) {
            abort_unless($studentId, 403, 'La cuenta no tiene un perfil de estudiante asociado.');
        }

        $rules = [
            'module_id' => ['required', 'integer', 'exists:modules,id'],
            'student_id' => $isAdmin
                ? ['required', 'integer', 'exists:students,id']
                : ['sometimes', 'integer'],
        ];
        if ($isAdmin) {
            $rules['status'] = ['required', 'string', 'max:255'];
        }

        $data = $request->validate($rules);
        if ($isStudent) {
            abort_unless(
                !array_key_exists('student_id', $data) || (int) $data['student_id'] === $studentId,
                403,
                'No puedes crear una inscripción para otro estudiante.',
            );
            $data['student_id'] = $studentId;
            $data['status'] = 'inscrito';
        }

        $moduleEnrollments = Module_Enrollment::create($data);
        return response()->json($moduleEnrollments);
    }

    public function show(Request $request, $id)
    {
        $moduleEnrollments = Module_Enrollment::with('module')->findOrFail($id);
        $this->authorizeEnrollmentAccess($request->user(), $moduleEnrollments);

        return response()->json($moduleEnrollments);
    }


    public function update(Request $request, Module_Enrollment $module_enrollment)
    {
        $this->authorizeEnrollmentAccess($request->user(), $module_enrollment);
        $module_enrollment->update($request->all());
        return response()->json($module_enrollment);
    }

    public function destroy(Request $request, Module_Enrollment $module_enrollment)
    {
        $this->authorizeEnrollmentAccess($request->user(), $module_enrollment);
        $module_enrollment->delete();
        return response()->json($module_enrollment);
    }

    private function isTeacher(?UserSystem $user): bool
    {
        $role = $this->roleSlug($user);
        return in_array($role, ['teacher', 'docente', 'profesor', 'profesora'], true);
    }

    private function isStudent(?UserSystem $user): bool
    {
        $role = $this->roleSlug($user);
        return in_array($role, ['student', 'students', 'estudiante', 'estudiantes', 'alumno', 'alumnos', 'aspirante'], true);
    }

    private function isAdmin(?UserSystem $user): bool
    {
        $role = $this->roleSlug($user);
        return in_array($role, ['admin', 'administrador', 'administrator'], true);
    }

    private function roleSlug(?UserSystem $user): string
    {
        return Str::slug($user?->rol?->slug ?? $user?->rol?->name_role ?? '');
    }

    private function authorizeEnrollmentAccess(?UserSystem $user, Module_Enrollment $enrollment): void
    {
        if ($this->isTeacher($user)) {
            $teacherId = $this->teacherId($user);
            abort_unless(
                $teacherId && (int) $enrollment->module?->teacher_id === (int) $teacherId,
                404,
            );
            return;
        }

        abort_unless($this->isAdmin($user), 403);
    }

    private function teacherId(?UserSystem $user): ?int
    {
        if (!$user) {
            return null;
        }

        $teacherId = $user->teacher()->value('id');
        return $teacherId ? (int) $teacherId : null;
    }

    private function studentId(?UserSystem $user): ?int
    {
        if (!$user) {
            return null;
        }

        $studentId = $user->student()->value('id');
        return $studentId ? (int) $studentId : null;
    }
}