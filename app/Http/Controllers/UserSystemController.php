<?php

namespace App\Http\Controllers;

use App\Models\UserSystem;
use App\Models\Rol;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;

class UserSystemController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeApiAccountManagement($request);
        $user_systems = UserSystem::all();
        return response()->json($user_systems);
    }

    public function store(Request $request)
    {
        $isAdmin = $this->isAdmin($request->user('sanctum'));
        $data = $request->validate([
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'second_last_name' => 'nullable|string|max:255',
            'document' => 'required|string|unique:user_systems,document|max:255',
            'phone' => 'nullable|string|max:255',
            'email' => 'required|string|email|unique:user_systems,email|max:255',
            'password' => 'required|string|min:8|confirmed',
            'photo_url' => 'nullable|string|max:255',
            'photo_public_id' => 'nullable|string|max:255',
            'document_type' => 'nullable|string|max:255',
            'username' => 'required|string|unique:user_systems,username|max:255',
            'status' => 'sometimes|boolean',
            'institution_id' => 'nullable|integer|exists:institutions,id',
            'rol_id' => $isAdmin
                ? 'required|integer|exists:rols,id'
                : 'nullable|integer|exists:rols,id',
            'specialty' => 'nullable|string|max:255',
        ]);

        $role = isset($data['rol_id']) ? Rol::findOrFail($data['rol_id']) : null;
        if (!$isAdmin) {
            $studentRole = Rol::query()->get()->first(fn (Rol $candidate) => $this->isStudentRole($candidate));
            abort_if(!$studentRole, 500, 'No hay un rol de estudiante configurado.');
            abort_unless(!$role || $this->isStudentRole($role), 403, 'El registro público solo permite crear cuentas de estudiante.');
            $role = $studentRole;
            $data['rol_id'] = $studentRole->id;
            $data['status'] = true;
        } else {
            $data['status'] = $data['status'] ?? true;
        }

        $teacherRole = $this->isTeacherRole($role);
        if ($teacherRole) {
            $teacherData = $request->validate([
                'institution_id' => 'required|integer|exists:institutions,id',
                'specialty' => 'required|string|max:255',
            ]);
            $data = array_merge($data, $teacherData);
        }

        unset($data['password_confirmation']);
        $specialty = $data['specialty'] ?? null;
        unset($data['specialty']);
        $data['password'] = Hash::make($data['password']);

        $userSystem = DB::transaction(function () use ($data, $specialty) {
            $userSystem = UserSystem::create($data);

            if ($this->isStudentRole($userSystem->rol)) {
                $userSystem->student()->create([
                    'document' => $userSystem->document,
                    'document_type' => $userSystem->document_type,
                    'institution_id' => $userSystem->institution_id,
                ]);
            }

            if ($this->isTeacherRole($userSystem->rol)) {
                $userSystem->teacher()->create([
                    'specialty' => $specialty,
                    'institution_id' => $userSystem->institution_id,
                ]);
            }

            return $userSystem->load(['student', 'teacher']);
        });

        return response()->json([
            'message' => 'Usuario creado correctamente',
            'data' => $userSystem,
        ], 201);
    }

    private function isStudentRole(?Rol $role): bool
    {
        if (!$role) {
            return false;
        }

        $studentRoleNames = ['student', 'students', 'estudiante', 'estudiantes', 'alumno', 'alumnos'];

        return in_array(Str::slug($role->slug), $studentRoleNames, true)
            || in_array(Str::slug($role->name_role), $studentRoleNames, true);
    }

    private function isTeacherRole(?Rol $role): bool
    {
        if (!$role) {
            return false;
        }

        $teacherRoleNames = ['teacher', 'docente', 'profesor', 'profesora'];

        return in_array(Str::slug($role->slug), $teacherRoleNames, true)
            || in_array(Str::slug($role->name_role), $teacherRoleNames, true);
    }

    public function show(Request $request, $id)
    {
        $this->authorizeApiAccountManagement($request);
        $user_systems = UserSystem::findOrFail($id);
        return response()->json($user_systems);
    }

    public function update(Request $request, UserSystem $user_system)
    {
        $this->authorizeApiAccountManagement($request);
        if ($request->filled('password')) {
            $request->merge(['password' => Hash::make($request->input('password'))]);
        }
        $user_system->update($request->all());
        return response()->json($user_system);
    }

    public function destroy(Request $request, UserSystem $user_system)
    {
        $this->authorizeApiAccountManagement($request);
        $user_system->delete();
        return response()->json($user_system);
    }

    private function authorizeApiAccountManagement(Request $request): void
    {
        $routeName = (string) $request->route()?->getName();
        if (str_starts_with($routeName, 'api.v1.user_system')) {
            abort_unless($this->isAdmin($request->user()), 403);
        }
    }

    private function isAdmin(mixed $user): bool
    {
        if (!$user instanceof UserSystem) {
            return false;
        }

        $role = Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
        return in_array($role, ['admin', 'administrador', 'administrator'], true);
    }
}
