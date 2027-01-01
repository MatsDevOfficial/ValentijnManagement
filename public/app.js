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

document.addEventListener('click', async function (event) {
    const target = event.target;
    if (!(target instanceof Element)) {
        return;
    }
    const copyButton = target.closest('button[data-copy]');
    if (!(copyButton instanceof HTMLButtonElement)) {
        return;
    }
    const inputId = copyButton.getAttribute('data-copy');
    const input = inputId ? document.getElementById(inputId) : null;
    if (!(input instanceof HTMLInputElement)) {
        throw new Error('Uitnodigingslink kon niet worden gevonden.');
    }
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(input.value);
        } else {
            input.focus();
            input.select();
            if (!document.execCommand('copy')) {
                throw new Error('Kopiëren wordt door deze browser niet ondersteund.');
            }
        }
        copyButton.textContent = 'Gekopieerd';
        window.setTimeout(function () {
            copyButton.textContent = 'Link kopiëren';
        }, 1800);
    } catch (error) {
        window.alert(error instanceof Error ? error.message : 'De link kon niet worden gekopieerd.');
    }
});
