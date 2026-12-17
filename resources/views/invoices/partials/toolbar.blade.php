@if ($mode === 'screen')
    <p class="inv-toolbar"><button type="button" data-inv-print>{{ __('invoices.print') }}</button></p>
    {{-- The document loads no script bundle; a nonce script replaces the inline onclick the CSP blocks. --}}
    <script @cspNonce>
        document.querySelector('[data-inv-print]').addEventListener('click', function () { window.print(); });
    </script>
@endif
