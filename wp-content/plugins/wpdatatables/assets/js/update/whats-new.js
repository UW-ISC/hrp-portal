(function () {
    var modal = document.getElementById('wdt-whats-new');
    if (!modal) return;
    var dialog = modal.querySelector('.wdt-wn-dialog');
    var opener = document.activeElement;

    function dismiss() {
        var body = new URLSearchParams({action: modal.dataset.action, nonce: modal.dataset.nonce});
        // A failed request only means the popup opens once more on the next page.
        try { fetch(window.ajaxurl, {method: 'POST', credentials: 'same-origin', body: body, keepalive: true}).catch(function () {}); } catch (e) {}
    }

    function close() {
        dismiss();
        modal.hidden = true;
        document.documentElement.classList.remove('wdt-wn-open');
        document.removeEventListener('keydown', onKey);
        if (opener && opener.focus) opener.focus();
    }

    function onKey(event) {
        if (event.key === 'Escape') { close(); return; }
        if (event.key !== 'Tab') return;
        var items = dialog.querySelectorAll('a[href], button, summary');
        var first = items[0], last = items[items.length - 1];
        if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }

    modal.querySelectorAll('[data-wn-close]').forEach(function (element) { element.addEventListener('click', close); });
    // The links lead to what the popup announces, so following one also counts as having seen it.
    modal.querySelectorAll('[data-wn-go]').forEach(function (element) { element.addEventListener('click', dismiss); });
    document.addEventListener('keydown', onKey);

    modal.hidden = false;
    document.documentElement.classList.add('wdt-wn-open');
    dialog.focus();
})();
