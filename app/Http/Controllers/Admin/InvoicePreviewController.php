<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\InvoicePdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvoicePreviewController extends Controller
{
    /**
     * Preview an invoice template (or the delivery challan) with dummy data.
     * HTML by default; append ?format=pdf for the generated PDF.
     */
    public function __invoke(Request $request, InvoicePdfService $pdf, string $template): Response
    {
        abort_unless(
            $template === 'delivery-challan' || array_key_exists($template, config('invoice.templates', [])),
            404
        );

        if ($request->query('format') === 'pdf') {
            return response($pdf->previewPdf($template), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="preview-'.$template.'.pdf"',
            ]);
        }

        return response($pdf->previewHtml($template));
    }
}
