<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\ExceptionResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The error pages (403, 404, 419, 500, 503) in the design system: the `ErrorPage` page inside the
 * portal layout for someone signed in, or the sign-in pages' layout otherwise, with a plain
 * message and one link back. Registered with Inertia::handleExceptionsUsing (AppServiceProvider),
 * so a page visit and a first load get the same page, with the status code kept.
 *
 * Left to Laravel: a JSON request (the palette's search, an upload) keeps its JSON error; on a
 * developer's machine (APP_DEBUG) an unexpected exception keeps its stack trace; and if the page
 * itself can't be built (the database is down, say), the plain errors/minimal.blade.php page,
 * which needs nothing but the CSP nonce.
 */
final class ErrorPages
{
    /** status => [title, message] */
    public const PAGES = [
        403 => ['You can’t open this page', 'Your account doesn’t have access to this page.'],
        404 => ['Page not found', 'This page doesn’t exist. The link may be wrong, or the page may have moved.'],
        419 => ['This page has expired', 'The page was open for a long time, so it stopped accepting changes to keep your account safe. Nothing was sent. Go back, reload the page and try again.'],
        500 => ['Something went wrong', 'Something went wrong on our side, so this couldn’t be finished. Try again in a few minutes.'],
        503 => ['Back soon', 'The platform is being updated. Try again in a few minutes.'],
    ];

    public static function respond(ExceptionResponse $error): ?Response
    {
        $status = $error->statusCode();
        $request = $error->request;

        if (! isset(self::PAGES[$status]) || $request->expectsJson()) {
            return null;
        }
        if (config('app.debug') && ! $error->exception instanceof HttpExceptionInterface) {
            return null;
        }

        try {
            return $error->render('ErrorPage', self::props($status, $request))->withSharedData()->toResponse($request);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * @return array{status: int, title: string, message: string, link: array{href: string, label: string}}
     */
    public static function props(int $status, Request $request): array
    {
        [$title, $message] = self::PAGES[$status];

        return ['status' => $status, 'title' => $title, 'message' => $message, 'link' => self::link($status, $request)];
    }

    /**
     * One way on: back to the page the form was on (419), otherwise home: the portal's overview
     * when signed in, the public home page when not.
     *
     * @return array{href: string, label: string}
     */
    private static function link(int $status, Request $request): array
    {
        $previous = $request->headers->get('referer');
        if ($status === 419 && $previous !== null && parse_url($previous, PHP_URL_HOST) === $request->getHost()) {
            return ['href' => $previous, 'label' => 'Go back to the page'];
        }

        $user = $request->user();

        return $user instanceof User
            ? ['href' => route($user->portalRoute()), 'label' => 'Go to your overview']
            : ['href' => route('home'), 'label' => 'Go to the home page'];
    }
}
