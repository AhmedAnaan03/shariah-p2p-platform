<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\DataExport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * PB-65: "Download my data" (the right of access). The route asks for the password first
 * (password.confirm, five minutes) and is rate-limited (the data-export limiter). The file is
 * built on the server from the signed-in user's own records only (App\Support\DataExport), sent
 * with no-cache headers so no browser or proxy keeps a copy, and its contents are never written
 * to a log: the audit log records only that an export happened.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        AuditLog::record('account.data_exported', $user);

        $json = json_encode(DataExport::for($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $name = 'amanah-p2p-my-data-'.Str::slug($user->name).'-'.now()->format('Y-m-d').'.json';

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
