<?php

namespace App\Http\Controllers;

use App\Models\Institution_Document;
use App\Models\UserSystem;
use Cloudinary\Cloudinary;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class InstitutionDocumentController extends Controller
{
    public function index(Request $request)
    {
        $query = Institution_Document::query();
        $user = $request->user();

        if ($this->isRector($user)) {
            abort_unless($user->institution_id, 403);
            $query->where('institution_id', $user->institution_id);
        } else {
            abort_unless($this->isAdmin($user), 403);
        }

        $institution_documents = $query->get();
        return response()->json($institution_documents);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'doc_type'       => 'required|string|max:255',
            'title'          => 'required|string|max:255',
            'institution_id' => 'nullable|integer|exists:institutions,id',
            'campuse_id'     => 'nullable|integer|exists:campuses,id',
            'imagen'         => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        $this->authorizeInstitutionDocumentManagement($request, $data['institution_id'] ?? null);

        $file = $request->file('imagen');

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
                'folder' => 'institution_documents',
                'resource_type' => 'image',
            ]
        );

        $institution_document = Institution_Document::create([
            'doc_type' => $data['doc_type'],
            'title' => $data['title'],
            'institution_id' => $this->institutionIdForRequest($request, $data['institution_id'] ?? null),
            'campuse_id' => $data['campuse_id'] ?? null,
            'file_url' => $resultado['secure_url'],
            'file_public_id' => $resultado['public_id'],
        ]);

        return response()->json([
            'message' => 'Institution_Document creada correctamente',
            'data' => $institution_document,
        ], 201);
    }


    public function show(Request $request, $id)
    {
        $institution_documents = Institution_Document::findOrFail($id);
        $this->authorizeInstitutionDocumentRecord($request, $institution_documents);
        return response()->json($institution_documents);
    }


    public function edit(Institution_Document $institution_documents)
    { //Encuentro el Curso

        return response()->json($institution_documents);
    }

    public function update(Request $request, Institution_Document $institution_documents)
    {
        $this->authorizeInstitutionDocumentRecord($request, $institution_documents);
        $institution_documents->update($request->only([
            'doc_type',
            'title',
            'institution_id',
            'campuse_id',
        ]));

        return response()->json($institution_documents);
    }
    //Destroy se encuentra el registro para luego eliminarlo..
    public function destroy(Request $request, Institution_Document $institution_documents)
    {
        $this->authorizeInstitutionDocumentRecord($request, $institution_documents);
        $institution_documents->delete();
        return response()->json($institution_documents);
    }

    private function authorizeInstitutionDocumentManagement(Request $request, ?int $institutionId): void
    {
        $user = $request->user();
        if ($this->isAdmin($user)) {
            return;
        }
        abort_unless($this->isRector($user), 403);
        abort_unless($user->institution_id, 403);
        if ($institutionId !== null) {
            abort_unless((int) $institutionId === (int) $user->institution_id, 404);
        }
    }

    private function institutionIdForRequest(Request $request, ?int $institutionId): ?int
    {
        if ($this->isRector($request->user())) {
            return (int) $request->user()->institution_id;
        }
        return $institutionId;
    }

    private function authorizeInstitutionDocumentRecord(Request $request, Institution_Document $document): void
    {
        $user = $request->user();
        if ($this->isAdmin($user)) {
            return;
        }
        abort_unless($this->isRector($user), 403);
        abort_unless($user->institution_id, 403);
        abort_unless((int) $document->institution_id === (int) $user->institution_id, 404);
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
