<div class="policy-panel">
    <div class="policy-grid">
        <div class="policy-col">
            <div class="policy-heading">Terms &amp; Conditions · <span class="bn">শর্তাবলী</span></div>
            <ol class="policy-list">
                @if (! empty($shop['terms']))
                    <li class="bn"><strong>Store Policy:</strong> {{ $shop['terms'] }}</li>
                @endif
                <li><strong>Original Invoice &amp; Box:</strong> Keep this e-Invoice and original box with matching IMEI for any warranty or service claim.</li>
                <li><strong>Brand Warranty:</strong> Covered under authorized brand policy; physical, liquid, burn, or unauthorized repair voids warranty.</li>
                <li><strong>Counter Check:</strong> Goods once sold are not refundable. Verify handset condition, IMEI, and accessories at delivery.</li>
            </ol>
        </div>

        <div class="policy-col">
            <div class="policy-heading">Warranty Verification &amp; Customer Care</div>
            <p class="policy-note">
                <strong>IMEI Check:</strong> Dial <strong>*#06#</strong> and match your device IMEI against the box sticker and this invoice.
            </p>
            <p class="policy-note">
                <strong>Support:</strong>
                @if (! empty($shop['phone']))
                    Call <strong>{{ $shop['phone'] }}</strong>
                @else
                    Contact our showroom counter
                @endif
                @if (! empty($shop['email']))
                    · <strong>{{ $shop['email'] }}</strong>
                @endif
                for authorized service assistance.
            </p>
            <div class="policy-declaration">
                <strong>Customer Declaration:</strong> Received product(s) in good condition with verified IMEI &amp; accessories.
                <span class="bn" style="display:block;margin-top:1.5px;color:#4b5563">উপরোক্ত পণ্যসমূহ সঠিক অবস্থায় এবং আইএমইআই যাচাই করে বুঝে পেলাম।</span>
            </div>
        </div>
    </div>
</div>
