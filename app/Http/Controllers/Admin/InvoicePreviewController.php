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
     * Preview an invoice template (or the delivery challan) with dummy data,
     * optionally overriding shop details from query parameters for live branch form preview.
     * HTML by default; append ?format=pdf for the generated PDF.
     */
    public function __invoke(Request $request, InvoicePdfService $pdf, string $template): Response
    {
        abort_unless(
            $template === 'delivery-challan' || array_key_exists($template, config('invoice.templates', [])),
            404
        );

        $overrides = $request->only([
            'name',
            'address',
            'phone',
            'email',
            'vat_no',
            'invoice_prefix',
            'primary_color',
            'secondary_color',
            'tagline',
            'sr_mobiles',
            'footer_note',
            'terms',
            'bank_info',
            'location_id',
        ]);

        if ($request->query('format') === 'pdf') {
            return response($pdf->previewPdf($template, $overrides), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="preview-'.$template.'.pdf"',
            ]);
        }

        return response($pdf->previewHtml($template, $overrides));
    }
}
