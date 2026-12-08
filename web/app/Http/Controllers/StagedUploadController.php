<?php

namespace App\Http\Controllers;

use App\Http\Requests\Uploads\StageUploadRequest;
use App\Models\StagedUpload;
use App\Services\KycDocumentStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * PB-69 (hand-test fix): the one place every upload slot sends its file (FileDropzone). A chosen
 * file is uploaded at once and waits as a StagedUpload until its form is sent; its owner can
 * open it (View) and remove it (Remove, and Replace before uploading the new one). Answers in
 * JSON, as the component sends it with XMLHttpRequest to show the progress.
 */
class StagedUploadController extends Controller
{
    public function store(StageUploadRequest $request, KycDocumentStore $store): JsonResponse
    {
        $upload = $store->stage($request->user(), $request->file('file'), $request->validated('purpose'));

        return response()->json($upload->toFile(), 201);
    }

    public function show(Request $request, StagedUpload $upload, KycDocumentStore $store): Response
    {
        self::ownerOnly($request, $upload);

        return response($store->stagedContents($upload), 200, [
            'Content-Type' => $upload->mime_type,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $upload->original_name, 'document'),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function destroy(Request $request, StagedUpload $upload, KycDocumentStore $store): Response
    {
        self::ownerOnly($request, $upload);
        $store->discardStaged($upload);

        return response()->noContent();
    }

    /** Someone else's upload doesn't exist, as far as they can tell. */
    private static function ownerOnly(Request $request, StagedUpload $upload): void
    {
        abort_unless($upload->user_id === $request->user()->id, 404);
    }
}
