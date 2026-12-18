{{--
    SweetAlert for every notice and confirmation. Include in <head>.
      <form data-confirm="Delete this?">      asks before submitting (also works on the submit button)
      await appConfirm('…') / appAlert('…') / appToast('…')   from scripts
--}}
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
    .swal2-popup { font-family:Inter, system-ui, sans-serif; border-radius:14px; font-size:.95rem; }
    .swal2-title { font-size:1.2rem; }
    .swal2-html-container { white-space:pre-line; }
    .swal2-html-container ul, .swal2-html-container .swal-form { white-space:normal; }
</style>
<script>
(function () {
    // Inside an open Bootstrap modal (or side panel) the pop-up has to live in it, or the modal / panel takes the focus back
    // (a panel's focus trap would also send the cursor, and the panel's scroll, to the top the moment a confirmation opens).
    var target = function () { return document.querySelector('.modal.show') || document.querySelector('.offcanvas.show') || document.body; };

    window.appPopup = function (options) {
        return Swal.fire(Object.assign({ target: target(), confirmButtonColor: '#C9A227', cancelButtonColor: '#6B7280', reverseButtons: true }, options));
    };
    window.appAlert = function (message, icon, title) {
        if (!window.Swal) { window.alert(message); return Promise.resolve(); }
        return appPopup({ icon: icon || 'warning', title: title || '', text: message });
    };
    window.appToast = function (message, icon) {
        if (!window.Swal) return;
        Swal.fire({ toast: true, position: 'top-end', icon: icon || 'success', title: message, showConfirmButton: false, timer: 4500, timerProgressBar: true });
    };
    window.appConfirm = function (message, options) {
        if (!window.Swal) return Promise.resolve(window.confirm(message));
        var verb = message.replace(/^permanently /i, '').split(/\s/)[0];
        var danger = /^(delete|remove|reject)$/i.test(verb);
        return appPopup(Object.assign({
            icon: danger ? 'warning' : 'question', title: 'Are you sure?', text: message, showCancelButton: true, focusCancel: danger,
            confirmButtonText: danger ? 'Yes, ' + verb.toLowerCase() : 'Yes, continue',
            confirmButtonColor: danger ? '#DC2626' : '#C9A227'
        }, options || {})).then(function (r) { return r.isConfirmed; });
    };

    var passed = new WeakSet();
    // Capture phase, so nothing else reacts to the submit until the user has said yes.
    document.addEventListener('submit', function (e) {
        var form = e.target, button = e.submitter;
        var message = (button && button.dataset.confirm) || form.dataset.confirm;
        if (!message) return;
        if (passed.has(form)) { passed.delete(form); return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        appConfirm(message).then(function (yes) {
            if (!yes) return;
            passed.add(form);
            form.requestSubmit(button || undefined);
        });
    }, true);
})();
</script>
