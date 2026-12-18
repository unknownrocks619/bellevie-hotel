{{-- The two scripts of a recorded hand-over page (Restaurant and Housekeeping alike). Needs $autoprint; the <body> carries data-autoprint or data-reprint. --}}
@unless($autoprint)
<script>
    // the saved page opened on its own (View, Open the page): every print of it, by the button above or Ctrl+P, is kept in History as "Reprinted"
    (function () {
        var url = document.body.dataset.reprint, tok = document.querySelector('meta[name="csrf-token"]').content, last = 0;
        window.addEventListener('beforeprint', function () {
            var now = Date.now(); if (now - last < 3000) return; last = now;   // one print, one entry, even if the browser fires the event twice
            fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-CSRF-TOKEN': tok, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        });
    })();
</script>
@endunless
@if($autoprint)
<script>
    // opened by Print in the Hand over dialog: the hand-over is already recorded, so open the print dialog as soon as the page is ready
    window.addEventListener('load', function () { setTimeout(function () { window.focus(); window.print(); }, 150); });
</script>
@endif
