<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Sales\Services\AccountingExporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountingController extends Controller
{
    public function index(Request $request): Response
    {
        [$from, $to, $storeIds, $filters] = $this->period($request);
        $exporter = new AccountingExporter($from, $to, $storeIds);

        return Inertia::render('Sales/Accounting/Index', [
            'filters' => $filters,
            'summary' => $exporter->summary(),
            'stores' => $request->user()->accessibleStores()->map(fn (Store $s) => ['id' => $s->id, 'name' => $s->name, 'code' => $s->code]),
            'paymentLabels' => collect($request->user()->accessibleStores())->flatMap(fn (Store $s) => $s->country()->paymentMethods())->all(),
        ]);
    }

    public function export(Request $request, string $type, AuditLogger $audit): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(in_array($type, ['journal', 'lines', 'payments', 'fec'], true), 404);
        [$from, $to, $storeIds] = $this->period($request);
        $exporter = new AccountingExporter($from, $to, $storeIds);
        $period = $from->format('Ymd').'-'.$to->format('Ymd');

        [$content, $name, $mime] = match ($type) {
            'journal' => [$exporter->salesJournalCsv(), "journal-ventes-{$period}.csv", 'text/csv; charset=UTF-8'],
            'lines' => [$exporter->linesCsv(), "lignes-ventes-{$period}.csv", 'text/csv; charset=UTF-8'],
            'payments' => [$exporter->paymentsCsv(), "paiements-{$period}.csv", 'text/csv; charset=UTF-8'],
            'fec' => [$exporter->fec(), $this->fecName($storeIds, $to), 'text/plain; charset=UTF-8'],
        };

        $audit->log('accounting.exported', null, null, ['type' => $type, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'stores' => $storeIds]);

        return response($content, 200, ['Content-Type' => $mime, 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    /** Nom officiel du FEC : SIREN + « FEC » + date de clôture. */
    private function fecName(array $storeIds, CarbonImmutable $to): string
    {
        $store = Store::whereIn('id', $storeIds)->first();
        $siren = substr(preg_replace('/\D/', '', (string) $store?->company_number), 0, 9) ?: '000000000';

        return "{$siren}FEC{$to->format('Ymd')}.txt";
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: list<int>, 3: array} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'store' => ['nullable', 'string'],
        ]);
        $from = CarbonImmutable::parse($data['from'] ?? now()->startOfMonth())->startOfDay();
        $to = CarbonImmutable::parse($data['to'] ?? now()->endOfMonth())->startOfDay();
        $accessible = $request->user()->accessibleStores()->pluck('id')->all();
        $store = $data['store'] ?? 'all';
        $storeIds = $store === 'all' ? $accessible : array_values(array_intersect($accessible, [(int) $store]));
        abort_if($storeIds === [], 403);

        return [$from, $to, $storeIds, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'store' => $store]];
    }
}
