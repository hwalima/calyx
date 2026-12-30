<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;

class BillingDocumentPdfService
{
    public function fromView(string $viewName, array $data, string $filename): array
    {
        $html = view($viewName, $data)->render();
        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return [
            'data' => $dompdf->output(),
            'filename' => str_ends_with($filename, '.pdf') ? $filename : $filename . '.pdf',
        ];
    }
}
