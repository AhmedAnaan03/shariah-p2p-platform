<?php

namespace App\Http\Controllers;

use App\Support\LandingMode;
use App\Support\ModelReports;
use App\Support\PlatformMode;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public landing page at `/` (PB-64), for guests and signed-in users alike.
 *
 * - `mode` overrides the shared prop of the same name, so app.blade.php paints <html data-mode>
 *   in the mode the visitor picked earlier this visit (the `landing_mode` cookie). With no
 *   choice yet, a signed-in user starts in their own mode and a guest in Conventional.
 * - `dashboardUrl` is the signed-in user's portal ("Go to dashboard"); null for a guest.
 * - `gradeBands` and `factorWeights` are the risk model's measured figures, read from the
 *   committed reports (ModelReports), for the risk section's grade bars and sample factors.
 * - The SEO meta comes from the page's copy file and is rendered by the server (`meta` view
 *   data), so it is in the first HTML a crawler or link preview reads.
 */
class LandingController extends Controller
{
    public const COPY_FILE = 'js/landing/copy.json';

    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $copy = self::copy();
        $meta = $copy['meta'];

        return Inertia::render('Landing', [
            'mode' => LandingMode::chosen($request) ?? PlatformMode::for($user),
            'dashboardUrl' => $user ? route($user->portalRoute()) : null,
            'gradeBands' => ModelReports::gradeBands(),
            'factorWeights' => ModelReports::factorWeights(array_column($copy['risk']['factors'], 'feature')),
        ])->withViewData(['meta' => [
            'title' => $meta['title'].' - '.config('app.name'),
            'description' => $meta['description'],
            'url' => url('/'),
            'siteName' => config('app.name'),
        ]]);
    }

    /**
     * The landing page's copy (resources/js/landing/copy.json), shared with the React page.
     *
     * @return array<string, mixed>
     */
    public static function copy(): array
    {
        return json_decode(file_get_contents(resource_path(self::COPY_FILE)), true, flags: JSON_THROW_ON_ERROR);
    }
}
