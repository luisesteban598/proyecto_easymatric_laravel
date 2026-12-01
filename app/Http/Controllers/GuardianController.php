<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Student_Guardian;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GuardianController extends Controller
{
    //
    public function index(Request $request)
    {
        $user = $request->user();
        if ($this->isStudent($user)) {
            $student = $user->student()->first();
            if (!$student) {
                return response()->json([]);
            }

            $guardianIds = Student_Guardian::query()
                ->where('student_id', $student->id)
                ->whereNotNull('guardian_id')
                ->pluck('guardian_id');
            if ($student->guardian_id) {
                $guardianIds->push($student->guardian_id);
            }

            return response()->json(
                Guardian::query()->whereIn('id', $guardianIds->unique())->get()
            );
        }

        $this->authorizeGuardianAccess($request);
        $guardians = Guardian::all();
        return response()->json($guardians);
    }

    public function store(Request $request)
    {
        $this->authorizeGuardianAccess($request);
        $guardians = Guardian::create($request->all());
        return response()->json($guardians);
    }

    public function show(Request $request, $id)
    {
        $this->authorizeGuardianAccess($request);
        $guardians = Guardian::findOrFail($id);
        return response()->json($guardians);
    }

    public function update(Request $request, Guardian $guardian)
    {
        $this->authorizeGuardianAccess($request);
        $guardian->update($request->all());
        return response()->json($guardian);
    }

    public function destroy(Request $request, Guardian $guardian)
    {
        $this->authorizeGuardianAccess($request);
        $guardian->delete();
        return response()->json($guardian);
    }

    private function authorizeGuardianAccess(Request $request): void
    {
        $user = $request->user();
        $role = $user instanceof UserSystem
            ? Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '')
            : '';

        abort_unless(in_array($role, ['admin', 'administrador', 'administrator', 'rector', 'directivo'], true), 403);
    }

    private function isStudent(mixed $user): bool
    {
        if (!$user instanceof UserSystem) {
            return false;
        }

        $role = Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');

        return in_array($role, ['student', 'students', 'estudiante', 'estudiantes', 'alumno', 'alumnos'], true);
    }
}
