<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['action', 'user', 'from', 'to']);

        return Inertia::render('Core/Audit/Index', [
            'logs' => $this->query($filters)->paginate(50)->withQueryString()->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'created_at' => $log->created_at->toIso8601String(),
                'user_name' => $log->user_name,
                'action' => $log->action,
                'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
                'subject_label' => $log->subject_label,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'meta' => $log->meta,
            ]),
            'filters' => $filters,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }

    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $filters = $request->only(['action', 'user', 'from', 'to']);
        $audit->log('audit.exported', null, null, null, ['filters' => $filters]);

        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['#', 'Date (UTC)', 'Utilisateur', 'Action', 'Objet', 'Avant', 'Après', 'IP', 'Hash'], ';');
            $this->query($filters)->reorder('id')->lazyById(1000)->each(function (AuditLog $log) use ($out) {
                fputcsv($out, [
                    $log->id, $log->created_at->format('Y-m-d H:i:s.u'), $log->user_name, $log->action,
                    $log->subject_label, json_encode($log->old_values, JSON_UNESCAPED_UNICODE),
                    json_encode($log->new_values, JSON_UNESCAPED_UNICODE), $log->meta['ip'] ?? null, $log->hash,
                ], ';');
            });
            fclose($out);
        }, 'journal-audit-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param array<string, mixed> $filters */
    private function query(array $filters): Builder
    {
        return AuditLog::query()
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['user'] ?? null, fn ($q, $v) => $q->where('user_name', 'ilike', "%{$v}%"))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()))
            ->latest('id');
    }
}
