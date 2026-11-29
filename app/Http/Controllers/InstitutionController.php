<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\UserSystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class InstitutionController extends Controller
{
    public function index(){
        $institutions = Institution::all();
        return response()->json($institutions);
    }

    public function store(Request $request){
        $user = $request->user();
        $isAdmin = $this->isAdmin($user);
        $isRector = $this->isRector($user);
        abort_unless($isAdmin || $isRector, 403);
        if ($isRector) {
            abort_unless(!$user->institution_id, 403, 'La cuenta ya tiene una institución asignada.');
        }

        $institutions = DB::transaction(function () use ($request, $user, $isRector) {
            $institution = Institution::create($request->all());

            if ($isRector) {
                $user->institution()->associate($institution);
                $user->save();
            }

            return $institution;
        });

        return response()->json($institutions);
    }

    public function show ($id){

        $institutions = Institution::findOrFail($id);
        return response()->json($institutions);
        
    }

    public function update(Request $request, Institution $institution){
        $this->authorizeInstitutionManagement($request->user(), $institution);
        $institution->update($request->all());
        return response()->json($institution);
    }

    public function destroy(Request $request, Institution $institution)
    {
        $this->authorizeInstitutionManagement($request->user(), $institution);
        $institution->delete();
        return $institution;
    }

    private function authorizeInstitutionManagement(mixed $user, Institution $institution): void
    {
        if ($this->isAdmin($user)) {
            return;
        }

        abort_unless($this->isRector($user), 403);
        abort_unless((int) $user->institution_id === (int) $institution->id, 404);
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

    private function roleSlug(?UserSystem $user): string
    {
        return Str::slug($user?->rol?->slug ?? $user?->rol?->name_role ?? '');
    }
}
