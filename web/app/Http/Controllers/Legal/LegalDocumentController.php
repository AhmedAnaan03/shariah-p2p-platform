<?php

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Controller;
use App\Support\Legal\LegalDocuments;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PB-65: the public legal pages, /terms, /privacy and /risk-disclosure, for guests and signed-in
 * users alike. Each shows the version in force (LegalDocuments), rendered on the server, with its
 * version, effective date and table of contents.
 */
class LegalDocumentController extends Controller
{
    public function terms(): Response
    {
        return $this->show(LegalDocuments::TERMS);
    }

    public function privacy(): Response
    {
        return $this->show(LegalDocuments::PRIVACY);
    }

    public function risk(): Response
    {
        return $this->show(LegalDocuments::RISK);
    }

    private function show(string $slug): Response
    {
        return Inertia::render('Legal/Show', [
            'document' => LegalDocuments::render($slug),
            // Every document, for "Other documents" (the current one is marked as being read).
            'documents' => LegalDocuments::links(),
        ]);
    }
}
