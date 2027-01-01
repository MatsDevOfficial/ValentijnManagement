'use strict';

// Vinkjes in het bezorgoverzicht worden direct opgeslagen; zonder JS werkt de Opslaan-knop.
document.addEventListener('change', function (event) {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.matches('input[data-autosubmit="1"]')) {
        const form = target.closest('form');
        if (form && typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else if (form) {
            form.submit();
        }
    }
});

// Bevestiging bij verwijderen, en afdrukken vanuit de beheerdersweergave.
document.addEventListener('click', function (event) {
    const target = event.target;
    if (!(target instanceof Element)) {
        return;
    }
    const printable = target.closest('button[data-print="1"]');
    if (printable) {
        window.print();
        return;
    }
    const confirming = target.closest('form[data-confirm]');
    if (confirming && !window.confirm(confirming.getAttribute('data-confirm') || 'Weet je het zeker?')) {
        event.preventDefault();
    }
});
