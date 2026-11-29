<?php

namespace App\Http\Controllers;

use App\Models\Requirement_Type;
use App\Models\UserSystem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RequirementTypeController extends Controller
{
    public function index()
    {
        $requirementTypes = Requirement_Type::all();
        return response()->json($requirementTypes);
    }


    public function store(Request $request)
    {
        $this->authorizeAdminOrRector($request);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:255',
            'is_required' => 'required|boolean',
            'applies_to_cycle' => 'required|string|max:255',
            'institution_id' => 'nullable|integer|exists:institutions,id',
        ]);
        $this->setRectorInstitution($request, $data);
        $requirementTypes = Requirement_Type::create($data);
        return response()->json($requirementTypes);
    }

    public function show($id)
    {
        $requirementTypes = Requirement_Type::find($id);
        return response()->json($requirementTypes);
    }


    public function update(Request $request, Requirement_Type $requirementType)
    {
        $this->authorizeAdminOrRector($request);
        $this->authorizeRequirementTypeRecord($request, $requirementType);
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'code' => 'sometimes|required|string|max:255',
            'is_required' => 'sometimes|required|boolean',
            'applies_to_cycle' => 'sometimes|required|string|max:255',
            'institution_id' => 'sometimes|nullable|integer|exists:institutions,id',
        ]);
        if ($this->isRector($request->user()) && array_key_exists('institution_id', $data)) {
            abort_unless((int) $data['institution_id'] === (int) $request->user()->institution_id, 403);
        }
        $requirementType->update($data);
        return response()->json($requirementType);
    }

    public function destroy(Request $request, Requirement_Type $requirementType)
    {
        $this->authorizeAdminOrRector($request);
        $this->authorizeRequirementTypeRecord($request, $requirementType);
        $requirementType->delete();
        return response()->json($requirementType);
    }

    private function setRectorInstitution(Request $request, array &$data): void
    {
        if (!$this->isRector($request->user())) {
            return;
        }
        abort_unless($request->user()->institution_id, 403);
        if (array_key_exists('institution_id', $data) && $data['institution_id'] !== null) {
            abort_unless((int) $data['institution_id'] === (int) $request->user()->institution_id, 403);
        }
        $data['institution_id'] = $request->user()->institution_id;
    }

    private function authorizeRequirementTypeRecord(Request $request, Requirement_Type $requirementType): void
    {
        if ($this->isRector($request->user())) {
            abort_unless($request->user()->institution_id, 403);
            abort_unless(
                (int) $requirementType->institution_id === (int) $request->user()->institution_id,
                404,
            );
        }
    }

    private function isRector(mixed $user): bool
    {
        if (!$user instanceof UserSystem) {
            return false;
        }
        $role = Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
        return in_array($role, ['rector', 'directivo'], true);
    }
}