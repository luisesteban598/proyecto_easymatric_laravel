<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Teacher;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TeacherController extends Controller
{
    public function index(Request $request)
    {
        if ($this->isStudent($request->user())) {
            $teachers = Teacher::query()
                ->with([
                    'userSystem:id,first_name,middle_name,last_name,second_last_name',
                    'institution:id,name_institution',
                ])
                ->get(['id', 'specialty', 'user_system_id', 'institution_id'])
                ->map(fn (Teacher $teacher) => [
                    'id' => $teacher->id,
                    'specialty' => $teacher->specialty,
                    'institution_id' => $teacher->institution_id,
                    'user_system' => $teacher->userSystem?->only([
                        'first_name',
                        'middle_name',
                        'last_name',
                        'second_last_name',
                    ]),
                    'institution' => $teacher->institution?->only(['id', 'name_institution']),
                ]);

            return response()->json($teachers);
        }

        $this->authorizeTeacherRead($request);
        $query = Teacher::with('userSystem:id,first_name,middle_name,last_name,second_last_name');

        if ($this->isRector($request->user())) {
            abort_unless($request->user()->institution_id, 403);
            $query->where('institution_id', $request->user()->institution_id);
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $this->authorizeTeacherManagement($request);
        $this->forceRectorInstitution($request);
        $teacher = Teacher::create($request->all());
        return response()->json($teacher);
    }

    public function show(Request $request, $id)
    {
        $this->authorizeTeacherRead($request);
        $teacher = Teacher::with(['userSystem', 'institution'])->findOrFail($id);

        if ($this->isRector($request->user())) {
            abort_unless((int) $teacher->institution_id === (int) $request->user()->institution_id, 404);
        } elseif ($this->isTeacher($request->user())) {
            abort_unless((int) $teacher->user_system_id === (int) $request->user()->getAuthIdentifier(), 404);
        }

        return response()->json($teacher);
    }

    public function update(Request $request, Teacher $teacher)
    {
        $this->authorizeTeacherRecordManagement($request, $teacher);
        $this->forceRectorInstitution($request);
        $teacher->update($request->all());
        return response()->json($teacher);
    }

    public function destroy(Request $request, Teacher $teacher)
    {
        $this->authorizeTeacherRecordManagement($request, $teacher);
        $teacher->delete();
        return response()->json($teacher);
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $role = Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
        abort_unless(in_array($role, ['teacher', 'docente', 'profesor', 'profesora'], true), 403);

        $teacher = $user->teacher()
            ->with([
                'userSystem:id,first_name,middle_name,last_name,second_last_name,document,phone,email,photo_url',
                'institution:id,name_institution,city',
            ])
            ->first();

        abort_unless($teacher, 403, 'La cuenta no tiene un perfil docente asociado.');

        return response()->json([
            'teacher' => [
                'id' => $teacher->id,
                'specialty' => $teacher->specialty,
                'user' => $teacher->userSystem,
                'institution' => $teacher->institution,
            ],
        ]);
    }

    private function authorizeTeacherRead(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $this->isAdmin($user) || $this->isRector($user) || $this->isTeacher($user),
            403,
        );
    }

    private function authorizeTeacherManagement(Request $request): void
    {
        $user = $request->user();
        abort_unless($this->isAdmin($user) || $this->isRector($user), 403);
    }

    private function authorizeTeacherRecordManagement(Request $request, Teacher $teacher): void
    {
        $this->authorizeTeacherManagement($request);
        if ($this->isRector($request->user())) {
            abort_unless(
                (int) $teacher->institution_id === (int) $request->user()->institution_id,
                404,
            );
        }
    }

    private function forceRectorInstitution(Request $request): void
    {
        if ($this->isRector($request->user())) {
            abort_unless($request->user()->institution_id, 403);
            $request->merge(['institution_id' => $request->user()->institution_id]);
        }
    }

    private function isAdmin(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array(Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? ''), ['admin', 'administrador', 'administrator'], true);
    }

    private function isRector(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array(Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? ''), ['rector', 'directivo'], true);
    }

    private function isTeacher(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array(Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? ''), ['teacher', 'docente', 'profesor', 'profesora'], true);
    }

    private function isStudent(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array(Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? ''), ['student', 'students', 'estudiante', 'estudiantes', 'alumno', 'alumnos'], true);
    }
}
