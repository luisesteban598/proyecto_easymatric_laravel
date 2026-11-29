<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\Module;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class GradeController extends Controller
{
    //
    public function index(Request $request)
    {
        $query = Grade::query();
        $user = $request->user();
        $role = $this->roleSlug($user);

        if (in_array($role, ['teacher', 'docente', 'profesor', 'profesora'], true)) {
            $teacherId = $user->teacher?->id;
            abort_unless($teacherId, 403, 'La cuenta no tiene un perfil docente asociado.');
            $query->whereHas('module', fn ($moduleQuery) => $moduleQuery->where('teacher_id', $teacherId));
        } else {
            abort_unless(in_array($role, ['admin', 'administrador', 'administrator'], true), 403);
        }

        $grades = $query->get();

        return response()->json($grades);
    }

    public function salida(Request $request)
    {
        $this->authorizeModule($request->user(), $request->input('module_id'));
        $data = $request->validate([
            'grade' => ['required', 'numeric'],
            'evaluation_type' => ['required', 'string', 'max:255'],
            'registration_date' => ['required', 'date'],
            'recovery_grade' => ['required', 'numeric'],
            'module_id' => ['required', 'integer', 'exists:modules,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
        ]);
        $this->validateStudentModuleEnrollment($data['student_id'] ?? null, $data['module_id']);

        $grades = Grade::create($data);

        return response()->json($grades);
    }

    public function show(Request $request, $id)
    {
        $grades = Grade::with('module')->findOrFail($id);
        $this->authorizeGrade($request->user(), $grades);

        return response()->json($grades);
    }

    public function update(Request $request, Grade $grade)
    {
        $this->authorizeGrade($request->user(), $grade);
        $data = $request->validate([
            'grade' => ['sometimes', 'required', 'numeric'],
            'evaluation_type' => ['sometimes', 'required', 'string', 'max:255'],
            'registration_date' => ['sometimes', 'required', 'date'],
            'recovery_grade' => ['sometimes', 'required', 'numeric'],
            'module_id' => ['sometimes', 'required', 'integer', 'exists:modules,id'],
            'student_id' => ['sometimes', 'nullable', 'integer', 'exists:students,id'],
        ]);

        if (array_key_exists('module_id', $data)) {
            $this->authorizeModule($request->user(), $data['module_id']);
        }
        if (array_key_exists('module_id', $data) || array_key_exists('student_id', $data)) {
            $moduleId = $data['module_id'] ?? $grade->module_id;
            $studentId = array_key_exists('student_id', $data) ? $data['student_id'] : $grade->student_id;
            $this->validateStudentModuleEnrollment($studentId, $moduleId);
        }

        $grade->update($data);

        return response()->json($grade);
    }

    public function destroy(Request $request, Grade $grade)
    {
        $this->authorizeGrade($request->user(), $grade);
        $grade->delete();

        return response()->json($grade);
    }

    private function roleSlug(?UserSystem $user): string
    {
        return Str::slug($user?->rol?->slug ?? $user?->rol?->name_role ?? '');
    }

    private function authorizeModule(?UserSystem $user, $moduleId): void
    {
        $role = $this->roleSlug($user);

        if (in_array($role, ['admin', 'administrador', 'administrator'], true)) {
            return;
        }

        abort_unless(in_array($role, ['teacher', 'docente', 'profesor', 'profesora'], true), 403);

        $teacherId = $user?->teacher?->id;
        abort_unless(
            $teacherId && Module::whereKey($moduleId)->where('teacher_id', $teacherId)->exists(),
            404,
        );
    }

    private function authorizeGrade(?UserSystem $user, Grade $grade): void
    {
        $this->authorizeModule($user, $grade->module_id);
    }

    private function validateStudentModuleEnrollment($studentId, $moduleId): void
    {
        if ($studentId === null) {
            return;
        }

        Validator::make(
            ['student_id' => $studentId],
            [
                'student_id' => [
                    'required',
                    Rule::exists('module__enrollments', 'student_id')->where('module_id', $moduleId),
                ],
            ],
        )->validate();
    }
}
