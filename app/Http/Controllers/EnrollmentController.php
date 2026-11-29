<?php

namespace App\Http\Controllers;

use App\Models\Enrollment;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EnrollmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Enrollment::query();
        $user = $request->user();

        if ($this->isApiEnrollmentRoute($request)) {
            if ($this->isRector($user)) {
                abort_unless($user->institution_id, 403, 'La cuenta no tiene una institución asignada.');
                $query->where('institution_id', $user->institution_id);
            } else {
                abort_unless($this->isAdmin($user), 403);
            }
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $enrollments=Enrollment::create($request->all());
        //return redirect()->route('enrollments.index')->with('success', 'Matrícula registrada con éxito');
        return response()->json($enrollments);
    }

    public function show(Request $request, $id)
    {
        $enrollments = Enrollment::findOrFail($id);
        $this->authorizeApiEnrollmentAccess($request, $enrollments);

        return response()->json($enrollments);
    }


    public function update(Request $request, Enrollment $enrollment)
    {
        $this->authorizeApiEnrollmentAccess($request, $enrollment);
        $this->preventRectorInstitutionChange($request);
        $enrollment->update($request->all());

        return response()->json($enrollment);
    }

    // Destroy se encuentra el registro para luego eliminarlo..
    public function destroy(Request $request, Enrollment $enrollment)
    {
        $this->authorizeApiEnrollmentAccess($request, $enrollment);
        $enrollment->delete();

        return response()->json($enrollment);
    }

    private function authorizeApiEnrollmentAccess(Request $request, Enrollment $enrollment): void
    {
        if (!$this->isApiEnrollmentRoute($request)) {
            return;
        }

        $user = $request->user();
        if ($this->isAdmin($user)) {
            return;
        }

        abort_unless($this->isRector($user), 403);
        abort_unless($user->institution_id, 403, 'La cuenta no tiene una institución asignada.');
        abort_unless((int) $enrollment->institution_id === (int) $user->institution_id, 404);
    }

    private function preventRectorInstitutionChange(Request $request): void
    {
        if (!$this->isApiEnrollmentRoute($request)) {
            return;
        }

        $user = $request->user();
        if ($this->isRector($user) && $request->exists('institution_id')) {
            abort_unless((int) $request->input('institution_id') === (int) $user->institution_id, 403);
        }
    }

    private function isApiEnrollmentRoute(Request $request): bool
    {
        return str_starts_with((string) $request->route()?->getName(), 'api.v1.enrollment');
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

    private function roleSlug(UserSystem $user): string
    {
        return Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
    }
}
