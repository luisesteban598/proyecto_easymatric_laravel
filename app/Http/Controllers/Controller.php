<?php

namespace App\Http\Controllers;

use App\Models\UserSystem;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    protected function authorizeAdminOrRector(Request $request): void
    {
        $role = $this->roleSlug($request->user());
        abort_unless(in_array($role, ['admin', 'administrador', 'administrator', 'rector', 'directivo'], true), 403);
    }

    protected function authorizeAdmin(Request $request): void
    {
        $role = $this->roleSlug($request->user());
        abort_unless(in_array($role, ['admin', 'administrador', 'administrator'], true), 403);
    }

    private function roleSlug(mixed $user): string
    {
        if (!$user instanceof UserSystem) {
            return '';
        }

        return Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
    }
}
