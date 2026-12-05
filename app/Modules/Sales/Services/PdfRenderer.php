<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quote;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;

/**
 * Génère le PDF d'un devis ou d'une facture (dompdf, sans service externe).
 * Le PDF d'un document émis est conservé : la version envoyée au client ne change plus.
 */
class PdfRenderer
{
    public function render(Quote|Invoice $document): string
    {
        $data = DocumentPresenter::present($document);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(resource_path());

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('sales::pdf.document', ['doc' => $data])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    /** Chemin du PDF sur le disque local (généré et conservé au besoin pour un document émis). */
    public function stored(Quote|Invoice $document): string
    {
        if ($document instanceof Invoice && ! $document->isDraft()) {
            if ($document->pdf_path && Storage::disk('local')->exists($document->pdf_path)) {
                return $document->pdf_path;
            }
            $path = "invoices/{$document->organization_id}/{$document->id}/{$document->number}.pdf";
            Storage::disk('local')->put($path, $this->render($document));
            $document->forceFill(['pdf_path' => $path])->saveQuietly();

            return $path;
        }

        $path = "quotes/{$document->organization_id}/{$document->id}/{$document->number}-".now()->format('YmdHis').'.pdf';
        Storage::disk('local')->put($path, $this->render($document));

        return $path;
    }

    public static function filename(Quote|Invoice $document): string
    {
        $prefix = $document instanceof Quote ? 'Devis' : ($document->isCreditNote() ? 'Note-de-credit' : 'Facture');

        return $prefix.'-'.($document->number ?: 'brouillon').'.pdf';
    }
}
