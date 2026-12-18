<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\ClaimDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ClaimDocumentController extends Controller
{
    public function show(Claim $claim, ClaimDocument $document)
    {
        abort_unless($document->claim_id === $claim->id, 404);

        Gate::authorize('view', $claim);

        abort_unless(Storage::disk('public')->exists($document->path), 404);

        $disk = Storage::disk('public');

        if (request()->boolean('download')) {
            return $disk->download($document->path, $document->original_name);
        }

        return $disk->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime_type ?: $disk->mimeType($document->path),
            'Cache-Control' => 'private, max-age=600',
        ]);
    }
}
