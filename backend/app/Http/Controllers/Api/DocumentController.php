<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BusinessDocument;
use App\Models\Document;
use App\Models\ReviewEvidence;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files live on the private disk (storage/app/private) and are served through short-lived signed links.
 */
class DocumentController extends Controller
{
    public static function store(Relation $relation, Request $request): Document
    {
        $file = $request->file('file');

        return $relation->create([
            'name' => $request->input('name') ?: $file->getClientOriginalName(),
            'path' => $file->store('documents', 'local'),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);
    }

    public function document(Document $document): StreamedResponse
    {
        return \Storage::disk('local')->download($document->path, $document->name);
    }

    public function evidence(ReviewEvidence $evidence): StreamedResponse
    {
        return \Storage::disk('local')->download($evidence->path, $evidence->original_name ?: 'evidence');
    }

    public function businessDocument(BusinessDocument $businessDocument): StreamedResponse
    {
        return \Storage::disk('local')->download($businessDocument->path, $businessDocument->original_name ?: 'document');
    }
}
