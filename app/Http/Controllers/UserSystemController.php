<?php

namespace App\Http\Controllers;

use App\Models\UserSystem;
use App\Models\Rol;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserSystemController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        if ($this->isAdmin($user)) {
            $user_systems = UserSystem::all();
            return response()->json($user_systems);
        }

        abort_unless($user instanceof UserSystem && $this->isRectorRole($user->rol), 403);
        if (!$user->institution_id) {
            return response()->json([]);
        }

        $teacherRoleIds = Rol::query()
            ->get()
            ->filter(fn (Rol $role) => $this->isTeacherRole($role))
            ->modelKeys();

        $user_systems = UserSystem::query()
            ->where('institution_id', $user->institution_id)
            ->whereIn('rol_id', $teacherRoleIds)
            ->get([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'second_last_name',
                'email',
                'phone',
                'document',
                'rol_id',
                'status',
                'institution_id',
            ]);

        return response()->json($user_systems);
    }

    public function store(Request $request)
    {
        $isAdmin = $this->isAdmin(Auth::guard('sanctum')->user());
        $allowedRoleIds = Rol::query()->get()
            ->filter(fn (Rol $role) => $this->isAllowedRegistrationRole($role))
            ->modelKeys();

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
            'rol_id' => [
                $isAdmin ? 'required' : 'nullable',
                'integer',
                Rule::in($allowedRoleIds),
                'exists:rols,id',
            ],
            'specialty' => 'nullable|string|max:255',
        ]);

        $role = isset($data['rol_id']) ? Rol::findOrFail($data['rol_id']) : null;
        if (!$role) {
            $studentRole = Rol::query()->get()->first(fn (Rol $candidate) => $this->isStudentRole($candidate));
            abort_if(!$studentRole, 500, 'No hay un rol de estudiante configurado.');
            $role = $studentRole;
            $data['rol_id'] = $studentRole->id;
        }

        $hasValidAuthorizationCode = $this->hasValidRegistrationCode(
            $role,
            $request->input('authorization_code')
        );

        if (!$isAdmin && !$this->isStudentRole($role)) {
            abort_unless(
                $hasValidAuthorizationCode,
                403,
                'No tienes autorización para crear este tipo de cuenta'
            );
        }

        if (!$isAdmin && $this->isStudentRole($role)) {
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

    public function verifyCode(Request $request)
    {
        $data = $request->validate([
            'role' => ['required', 'string', Rule::in(['administrador', 'rector', 'docente'])],
        ]);

        $authorizationCode = $request->input('authorization_code');
        $configuredCode = config("app.registration_codes.{$data['role']}");
        $isValid = is_string($authorizationCode)
            && is_string($configuredCode)
            && $configuredCode !== ''
            && hash_equals($configuredCode, $authorizationCode);

        abort_unless($isValid, 403, 'Código de autorización incorrecto');

        return response()->json(['valid' => true]);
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

    private function isRectorRole(?Rol $role): bool
    {
        return $this->roleMatches($role, ['rector', 'rectora', 'rectores', 'rectoras']);
    }

    private function isAdminRole(?Rol $role): bool
    {
        return $this->roleMatches($role, ['admin', 'administrador', 'administradora', 'administrator']);
    }

    private function isAllowedRegistrationRole(?Rol $role): bool
    {
        return $this->isStudentRole($role)
            || $this->isAdminRole($role)
            || $this->isRectorRole($role)
            || $this->isTeacherRole($role);
    }

    private function hasValidRegistrationCode(?Rol $role, mixed $authorizationCode): bool
    {
        if ($this->isAdminRole($role)) {
            $codeRole = 'administrador';
        } elseif ($this->isRectorRole($role)) {
            $codeRole = 'rector';
        } elseif ($this->isTeacherRole($role)) {
            $codeRole = 'docente';
        } else {
            return false;
        }

        $configuredCode = config("app.registration_codes.{$codeRole}");

        return is_string($authorizationCode)
            && is_string($configuredCode)
            && $configuredCode !== ''
            && hash_equals($configuredCode, $authorizationCode);
    }

    private function roleMatches(?Rol $role, array $names): bool
    {
        if (!$role) {
            return false;
        }

        return in_array(Str::slug($role->slug), $names, true)
            || in_array(Str::slug($role->name_role), $names, true);
    }

    public function show(Request $request, $id)
    {
        $user_systems = UserSystem::findOrFail($id);
        $authenticatedUser = Auth::guard('sanctum')->user();

        abort_unless(
            $this->isAdmin($authenticatedUser)
                || ($authenticatedUser instanceof UserSystem && $authenticatedUser->is($user_systems)),
            403
        );

        return response()->json($user_systems);
    }

    public function update(Request $request, UserSystem $user_system)
    {
        $authenticatedUser = Auth::guard('sanctum')->user();
        if (!$this->isAdmin($authenticatedUser)) {
            abort_unless(
                $authenticatedUser instanceof UserSystem && $authenticatedUser->is($user_system),
                403
            );

            $data = $request->validate([
                'first_name' => 'sometimes|required|string|max:255',
                'middle_name' => 'sometimes|nullable|string|max:255',
                'last_name' => 'sometimes|required|string|max:255',
                'second_last_name' => 'sometimes|nullable|string|max:255',
                'phone' => 'sometimes|string|max:255',
                'photo_url' => 'sometimes|nullable|string|max:255',
                'photo_public_id' => 'sometimes|string|max:255',
            ]);

            if ($request->exists('institution_id')) {
                abort_unless(
                    $this->isRectorRole($authenticatedUser->rol)
                        && $authenticatedUser->institution_id === null,
                    403
                );
                $institutionData = $request->validate([
                    'institution_id' => 'required|integer|exists:institutions,id',
                ]);
                $data['institution_id'] = $institutionData['institution_id'];
            }

            if (array_key_exists('photo_url', $data) && $data['photo_url'] === null) {
                unset($data['photo_url']);
            }

            $user_system->update($data);
            return response()->json($user_system);
        }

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

        return $this->isAdminRole($user->rol);
    }
}
