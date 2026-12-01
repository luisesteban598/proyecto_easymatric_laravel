<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Module;
use App\Models\Module_Enrollment;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $query = Student::with(['userSystem', 'guardian', 'institution']);

        if ($this->isApiStudentRoute($request)) {
            $user = $request->user();
            if (!$this->isAdmin($user)) {
                if ($this->isRector($user)) {
                    if (!$user->institution_id) {
                        return response()->json([]);
                    }
                    $query->where('institution_id', $user->institution_id);
                } elseif ($this->isStudent($user)) {
                    $query->where('user_system_id', $user->getAuthIdentifier());
                } elseif ($this->isTeacher($user)) {
                    $teacher = $user->teacher()->first();
                    if (!$teacher || !$teacher->institution_id) {
                        return response()->json([]);
                    }

                    $moduleIds = Module::query()
                        ->where('teacher_id', $teacher->id)
                        ->pluck('id');
                    if ($moduleIds->isEmpty()) {
                        return response()->json([]);
                    }

                    $classGroupIds = Module::query()
                        ->whereIn('id', $moduleIds)
                        ->whereNotNull('class_group_id')
                        ->pluck('class_group_id');
                    $query->where('institution_id', $teacher->institution_id)
                        ->where(function ($studentQuery) use ($moduleIds, $classGroupIds) {
                            $studentQuery->whereIn('id', Module_Enrollment::query()
                                ->whereIn('module_id', $moduleIds)
                                ->whereNotNull('student_id')
                                ->select('student_id'));

                            if ($classGroupIds->isNotEmpty()) {
                                $studentQuery->orWhereIn('class__group_id', $classGroupIds);
                            }
                        });
                } else {
                    abort(403);
                }
            }
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $this->authorizeApiStudentManagement($request);
        $this->preventRectorInstitutionChange($request);

        $data = $request->all();
        if ($this->isApiStudentRoute($request) && $this->isRector($request->user())) {
            $data['institution_id'] = $request->user()->institution_id;
            $this->ensureRectorOwnsUserSystem($request, $data['user_system_id'] ?? null);
        }

        $students = Student::create($data);
        return response()->json($students);
    }

    public function show(Request $request, $id)
    {
        $student = Student::with(['userSystem', 'guardian', 'institution'])->findOrFail($id);
        $this->authorizeApiStudentRead($request, $student);

        return response()->json($student);
    }

    public function byDocument(Request $request)
    {
        $data = $request->validate([
            'document' => 'required|string|max:255',
            'document_type' => 'sometimes|nullable|string|max:255',
        ]);

        $document = trim($data['document']);
        $documentType = isset($data['document_type'])
            ? trim($data['document_type'])
            : null;

        $student = Student::query()
            ->select(['id', 'user_system_id'])
            ->where('user_system_id', $request->user()->getAuthIdentifier())
            ->whereHas('userSystem', function ($userQuery) use ($document, $documentType) {
                $userQuery->where('document', $document);

                if ($documentType !== null && $documentType !== '') {
                    $userQuery->where('document_type', $documentType);
                }
            })
            ->first();

        if (!$student) {
            return response()->json([
                'message' => 'No se encontró un estudiante con el documento indicado.',
            ], 404);
        }

        return response()->json([
            'data' => $student,
        ]);
    }

    public function update(Request $request, Student $student)
    {
        if ($this->isApiStudentRoute($request) && $this->isStudent($request->user())) {
            $this->authorizeApiStudentRead($request, $student);
            $data = $request->validate([
                'birth_date' => 'sometimes|nullable|date',
                'gender' => 'sometimes|nullable|string|max:255',
                'address' => 'sometimes|nullable|string|max:255',
                'socieconomic_stratum' => 'sometimes|nullable|integer|min:1|max:6',
            ]);

            $student->update(array_filter($data, static fn ($value) => $value !== null));
            return response()->json($student);
        }

        $this->authorizeApiStudentManagement($request, $student);
        $this->preventRectorInstitutionChange($request, $student);
        if ($this->isApiStudentRoute($request) && $this->isRector($request->user())) {
            if ($request->exists('user_system_id')) {
                abort_unless((int) $request->input('user_system_id') === (int) $student->user_system_id, 403);
            }
        }

        $student->update($request->all());
        return response()->json($student);
    }

    public function destroy(Request $request, Student $student)
    {
        $this->authorizeApiStudentManagement($request, $student);
        $student->delete();
        return response()->json($student);
    }

    private function authorizeApiStudentRead(Request $request, Student $student): void
    {
        if (!$this->isApiStudentRoute($request)) {
            return;
        }

        $user = $request->user();
        if ($this->isAdmin($user)) {
            return;
        }

        if ($this->isRector($user)) {
            abort_unless($user->institution_id, 403, 'La cuenta no tiene una institución asignada.');
            abort_unless((int) $student->institution_id === (int) $user->institution_id, 404);
            return;
        }

        if ($this->isStudent($user)) {
            abort_unless((int) $student->user_system_id === (int) $user->getAuthIdentifier(), 403);
            return;
        }

        abort(403);
    }

    private function authorizeApiStudentManagement(Request $request, ?Student $student = null): void
    {
        if (!$this->isApiStudentRoute($request)) {
            return;
        }

        $user = $request->user();
        if ($this->isAdmin($user)) {
            return;
        }

        abort_unless($this->isRector($user), 403);
        abort_unless($user->institution_id, 403, 'La cuenta no tiene una institución asignada.');
        if ($student) {
            abort_unless((int) $student->institution_id === (int) $user->institution_id, 404);
        }
    }

    private function preventRectorInstitutionChange(Request $request, ?Student $student = null): void
    {
        if (!$this->isApiStudentRoute($request) || !$this->isRector($request->user())) {
            return;
        }

        $institutionId = $request->user()->institution_id;
        if ($request->exists('institution_id')) {
            abort_unless((int) $request->input('institution_id') === (int) $institutionId, 403);
        }

        if ($student) {
            abort_unless((int) $student->institution_id === (int) $institutionId, 404);
        }
    }

    private function ensureRectorOwnsUserSystem(Request $request, mixed $userSystemId): void
    {
        if (!$this->isApiStudentRoute($request) || !$this->isRector($request->user()) || $userSystemId === null) {
            return;
        }

        $isInInstitution = UserSystem::query()
            ->whereKey($userSystemId)
            ->where('institution_id', $request->user()->institution_id)
            ->exists();
        abort_unless($isInInstitution, 403);
    }

    private function isApiStudentRoute(Request $request): bool
    {
        return str_starts_with((string) $request->route()?->getName(), 'api.v1.student');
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

    private function isTeacher(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array($this->roleSlug($user), ['teacher', 'docente', 'profesor', 'profesora'], true);
    }

    private function roleSlug(UserSystem $user): string
    {
        return Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
    }
}
