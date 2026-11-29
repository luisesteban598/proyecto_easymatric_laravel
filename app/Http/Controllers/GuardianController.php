<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GuardianController extends Controller
{
    //
    public function index(Request $request)
    {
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
}
