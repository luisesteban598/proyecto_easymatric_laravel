<?php

namespace App\Http\Controllers;

use App\Models\Student_Guardian;
use App\Models\Student;
use App\Models\Guardian;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StudentGuardianController extends Controller
{
    public function index(Request $request)
    {
        $query = Student_Guardian::with(['guardian']);
        $user = $request->user();

        if ($this->isRector($user)) {
            abort_unless($user->institution_id, 403);
            $query->whereHas('student', fn ($studentQuery) =>
                $studentQuery->where('institution_id', $user->institution_id)
            );
        } elseif ($this->isStudent($user)) {
            $studentId = $user->student()->value('id');
            abort_unless($studentId, 403);
            $query->where('student_id', $studentId);
        } else {
            abort_unless($this->isAdmin($user), 403);
        }

        $studentGuardians = $query->get();
        return response()->json($studentGuardians);
    }

    public function store(Request $request)
    {
        $this->authorizeManagement($request);
        $data = $request->validate([
            'relationship' => 'required|string|max:255',
            'is_primary' => 'required',
            'student_id' => 'required|integer|exists:students,id',
            'guardian_id' => 'required|integer|exists:guardians,id',
        ]);

        $this->authorizeStudentInstitution($request, (int) $data['student_id']);
        $studentGuardians = Student_Guardian::create($data);
        return response()->json($studentGuardians);
    }

    public function show(Request $request, $id)
    {
        $studentGuardians = Student_Guardian::with(['guardian'])->findOrFail($id);
        $this->authorizeRecord($request, $studentGuardians);
        return response()->json($studentGuardians);
    }

    public function update(Request $request, Student_Guardian $studentGuardian)
    {
        $this->authorizeRecord($request, $studentGuardian, true);
        $data = $request->validate([
            'relationship' => 'sometimes|required|string|max:255',
            'is_primary' => 'sometimes|required',
            'student_id' => 'sometimes|required|integer|exists:students,id',
            'guardian_id' => 'sometimes|required|integer|exists:guardians,id',
        ]);
        if (array_key_exists('student_id', $data)) {
            $this->authorizeStudentInstitution($request, (int) $data['student_id']);
        }
        $studentGuardian->update($data);
        return response()->json($studentGuardian);
    }

    public function destroy(Request $request, Student_Guardian $studentGuardian)
    {
        $this->authorizeRecord($request, $studentGuardian, true);
        $studentGuardian->delete();
        return response()->json($studentGuardian);
    }

    private function authorizeManagement(Request $request): void
    {
        $user = $request->user();
        abort_unless($this->isAdmin($user) || $this->isRector($user), 403);
    }

    private function authorizeRecord(Request $request, Student_Guardian $record, bool $management = false): void
    {
        $user = $request->user();
        if ($management) {
            $this->authorizeManagement($request);
        } elseif (!$this->isAdmin($user) && !$this->isRector($user) && !$this->isStudent($user)) {
            abort(403);
        }

        $student = Student::find($record->student_id);
        if ($this->isAdmin($user)) {
            return;
        }
        if ($this->isRector($user)) {
            abort_unless($user->institution_id, 403);
            abort_unless($student && (int) $student->institution_id === (int) $user->institution_id, 404);
            return;
        }
        if ($this->isStudent($user)) {
            $studentId = $user->student()->value('id');
            abort_unless($studentId && (int) $record->student_id === (int) $studentId, 404);
        }
    }

    private function authorizeStudentInstitution(Request $request, int $studentId): void
    {
        $user = $request->user();
        if ($this->isAdmin($user)) {
            return;
        }
        $student = Student::findOrFail($studentId);
        abort_unless((int) $student->institution_id === (int) $user->institution_id, 404);
    }

    private function isAdmin(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array($this->roleSlug($user), ['admin', 'administrador', 'administrator'], true);
    }

    private function isRector(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array($this->roleSlug($user), ['rector', 'directivo'], true);
    }

    private function isStudent(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array($this->roleSlug($user), ['student', 'students', 'estudiante', 'estudiantes', 'alumno', 'alumnos'], true);
    }

    private function roleSlug(UserSystem $user): string
    {
        return Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
    }
}