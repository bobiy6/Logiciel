<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Workshop\Services\CustomerImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Import de clients en deux temps : aperçu (rien n'est écrit), puis confirmation.
 */
class CustomerImportController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Workshop/Customers/Import', ['preview' => null, 'columns' => CustomerImporter::COLUMNS]);
    }

    public function preview(Request $request, CustomerImporter $importer, TenantContext $context): Response
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:csv,txt']]);

        $token = Str::uuid()->toString();
        $path = $request->file('file')->storeAs("imports/{$context->organizationId()}", "{$token}.csv", 'local');
        $result = $importer->analyze(Storage::disk('local')->path($path));

        if ($result['columns'] === []) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['file' => 'Aucune colonne reconnue. La première ligne doit contenir les titres (Nom, Prénom, E-mail, Téléphone…).']);
        }

        return Inertia::render('Workshop/Customers/Import', [
            'preview' => [
                'token' => $token,
                'file' => $request->file('file')->getClientOriginalName(),
                'columns' => $result['columns'],
                'counts' => $result['counts'],
                'rows' => array_slice($result['rows'], 0, 200),
                'total' => count($result['rows']),
            ],
            'columns' => CustomerImporter::COLUMNS,
        ]);
    }

    public function store(Request $request, CustomerImporter $importer, TenantContext $context, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $path = "imports/{$context->organizationId()}/{$data['token']}.csv";
        abort_unless(Storage::disk('local')->exists($path), 410, 'Fichier expiré, recommencez l\'import.');

        $counts = $importer->import(Storage::disk('local')->path($path));
        Storage::disk('local')->delete($path);
        $audit->log('customers.imported', null, null, $counts);

        return redirect()->route('customers.index')->with('success', "{$counts['new']} client(s) importé(s), {$counts['duplicate']} doublon(s) ignoré(s), {$counts['error']} ligne(s) en erreur.");
    }
}
