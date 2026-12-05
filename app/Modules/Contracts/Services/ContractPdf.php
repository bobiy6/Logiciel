<?php

namespace App\Modules\Contracts\Services;

use App\Modules\Contracts\Models\Contract;
use Dompdf\Dompdf;
use Dompdf\Options;

/** PDF du contrat (sans notes internes). */
class ContractPdf
{
    public function render(Contract $contract): string
    {
        $contract->loadMissing(['customer', 'store.organization', 'usages']);
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('contracts::pdf.contract', ['c' => $contract])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public static function filename(Contract $contract): string
    {
        return 'Contrat-'.$contract->number.'.pdf';
    }
}
