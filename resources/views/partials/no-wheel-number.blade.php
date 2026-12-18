{{--
    Turning the mouse wheel over a focused number box must scroll the page, never change the number (a stray scroll used to
    change nights, rates and quantities without anyone noticing). One listener on the document covers every number input,
    including the ones added later by scripts. Include this in every full-page layout.
--}}
<script>
(function () {
    if (window.__noWheelNumber) return;
    window.__noWheelNumber = true;
    document.addEventListener('wheel', function (e) {
        var el = document.activeElement;
        if (el && el.tagName === 'INPUT' && el.type === 'number' && el === e.target) el.blur();   // not focused, so the wheel no longer changes it
    }, { capture: true, passive: true });
})();
</script>
