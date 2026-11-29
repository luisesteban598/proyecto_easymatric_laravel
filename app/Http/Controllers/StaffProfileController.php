<?php

namespace App\Http\Controllers;

use App\Models\Staff_Profile;
use App\Models\UserSystem;
use App\Models\Institution;
use Illuminate\Http\Request;

class StaffProfileController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeStaffAccess($request);
        $query = Staff_Profile::query();
        $this->scopeStaffToRectorInstitution($query, $request);
        $staffProfiles = $query->get();
        return response()->json($staffProfiles);
    }


    public function store(Request $request)
    {
        $this->authorizeStaffManagement($request);
        if ($this->isRector($request->user())) {
            abort_unless($request->user()->institution_id, 403);
            $request->merge(['institution_id' => $request->user()->institution_id]);
        }
        $staffProfiles = Staff_Profile::create($request->all());
        return response()->json($staffProfiles);
    }

    public function show(Request $request, $id)
    {
        $this->authorizeStaffAccess($request);
        $staffProfiles = Staff_Profile::findOrFail($id);
        $this->authorizeStaffRecord($request, $staffProfiles);
        return response()->json($staffProfiles);
    }


    public function update(Request $request, Staff_Profile $staffProfiles)
    {
        $this->authorizeStaffRecord($request, $staffProfiles);
        if ($this->isRector($request->user()) && $request->exists('institution_id')) {
            abort_unless((int) $request->input('institution_id') === (int) $request->user()->institution_id, 403);
        }
        $staffProfiles->update($request->all());
        return response()->json($staffProfiles);
    }

    public function destroy(Request $request, Staff_Profile $staffProfiles)
    {
        $this->authorizeStaffRecord($request, $staffProfiles);
        $staffProfiles->delete();
        return response()->json($staffProfiles);
    }

    private function authorizeStaffAccess(Request $request): void
    {
        abort_unless($this->isAdmin($request->user()) || $this->isRector($request->user()), 403);
    }

    private function authorizeStaffManagement(Request $request): void
    {
        $this->authorizeStaffAccess($request);
    }

    private function authorizeStaffRecord(Request $request, Staff_Profile $staffProfile): void
    {
        $this->authorizeStaffManagement($request);
        if ($this->isRector($request->user())) {
            abort_unless((int) $staffProfile->institution_id === (int) $request->user()->institution_id, 404);
        }
    }

    private function scopeStaffToRectorInstitution($query, Request $request): void
    {
        if ($this->isRector($request->user())) {
            abort_unless($request->user()->institution_id, 403);
            $query->where('institution_id', $request->user()->institution_id);
        }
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
        return \Illuminate\Support\Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
    }
}