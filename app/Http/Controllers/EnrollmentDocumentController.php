<?php

namespace App\Http\Controllers;

use App\Models\Enrollment_Document;
use App\Models\Enrollment;
use App\Models\Requirement_Type;
use App\Models\UserSystem;
use Cloudinary\Cloudinary;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EnrollmentDocumentController extends Controller
{
    public function index(Request $request)
    {
        $query = Enrollment_Document::query();
        $user = $request->user();

        if ($this->isRector($user)) {
            if (!$user->institution_id) {
                return response()->json([]);
            }
            $query->whereHas('enrollment', fn ($query) =>
                $query->where('institution_id', $user->institution_id)
            );
        } elseif ($this->isStudent($user)) {
            $studentId = $user->student()->value('id');
            abort_unless($studentId, 403);
            $query->whereHas('enrollment', fn ($query) =>
                $query->where('student_id', $studentId)
            );
        } else {
            abort_unless($this->isAdmin($user), 403);
        }

        $enrollmentDocuments = $query->get();
        return response()->json($enrollmentDocuments);
    }


    public function store(Request $request)
    {
        $data = $request->validate([
            'status'              => 'required|string|max:255',
            'enrollment_id'       => 'nullable|integer|exists:enrollments,id',
            'requirement_type_id' => 'nullable|integer|exists:requirement__types,id',
            'imagen' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        $this->authorizeEnrollmentDocumentAccess($request, $data['enrollment_id'] ?? null);

        $file = $request->file('imagen');
        $resultado = $this->uploadToCloudinary($file);

        $enrollmentDocument = Enrollment_Document::create([
            'status' => $data['status'],
            'enrollment_id' => $data['enrollment_id'] ?? null,
            'requirement__type_id' => $data['requirement_type_id'] ?? null,
            'file_url' => $resultado['secure_url'],
            'file_public_id' => $resultado['public_id'],
        ]);

        return response()->json([
            'message' => 'Enrollment_Document creada correctamente',
            'data' => $enrollmentDocument,
        ], 201);
    }

    protected function uploadToCloudinary($file)
    {
        $cloudinary = new Cloudinary([
            'cloud' => [
                'cloud_name' => config('services.cloudinary.cloud_name'),
                'api_key' => config('services.cloudinary.api_key'),
                'api_secret' => config('services.cloudinary.api_secret'),
            ],
            'url' => ['secure' => true],
        ]);

        $resultado = $cloudinary->uploadApi()->upload(
            $file->getRealPath(),
            [
                'folder' => 'enrollmentDocuments',
                'resource_type' => 'auto', // o 'image' si solo subes imágenes
            ]
        );

        return method_exists($resultado, 'getArrayCopy')
            ? $resultado->getArrayCopy()
            : (array) $resultado;
    }


    public function show(Request $request, $id)
    {
        $enrollmentDocuments = Enrollment_Document::findOrFail($id);
        $this->authorizeEnrollmentDocumentRecord($request, $enrollmentDocuments);
        return response()->json($enrollmentDocuments);
    }

    public function update(Request $request, Enrollment_Document $enrollmentDocument)
    {
        $this->authorizeEnrollmentDocumentRecord($request, $enrollmentDocument, true);
        $enrollmentDocument->update($request->only([
            'status',
            'enrollment_id',
            'requirement__type_id',
        ]));
        return response()->json($enrollmentDocument);
    }

    public function destroy(Request $request, Enrollment_Document $enrollmentDocument)
    {
        $this->authorizeEnrollmentDocumentRecord($request, $enrollmentDocument, true);
        $enrollmentDocument->delete();
        return response()->json($enrollmentDocument);
    }

    private function authorizeEnrollmentDocumentAccess(Request $request, ?int $enrollmentId): void
    {
        $user = $request->user();
        if ($this->isAdmin($user)) {
            return;
        }
        abort_unless($enrollmentId, 403);
        $enrollment = Enrollment::findOrFail($enrollmentId);

        if ($this->isRector($user)) {
            abort_unless($user->institution_id, 403);
            abort_unless((int) $enrollment->institution_id === (int) $user->institution_id, 404);
            return;
        }
        if ($this->isStudent($user)) {
            $studentId = $user->student()->value('id');
            abort_unless($studentId && (int) $enrollment->student_id === (int) $studentId, 404);
            return;
        }
        abort(403);
    }

    private function authorizeEnrollmentDocumentRecord(Request $request, Enrollment_Document $document, bool $management = false): void
    {
        $user = $request->user();
        if ($management && !$this->isAdmin($user) && !$this->isRector($user)) {
            abort(403);
        }
        if ($document->enrollment_id) {
            $this->authorizeEnrollmentDocumentAccess($request, (int) $document->enrollment_id);
        } elseif (!$this->isAdmin($user) && !$this->isRector($user)) {
            abort(403);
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

    private function isStudent(mixed $user): bool
    {
        return $user instanceof UserSystem
            && in_array($this->roleSlug($user), ['student', 'students', 'estudiante', 'estudiantes', 'alumno', 'alumnos'], true);
    }

    private function roleSlug(UserSystem $user): string
    {
        return Str::slug($user->rol?->slug ?? $user->rol?->name_role ?? '');
    }
}
