(() => {
    function track(event) {
        if (event.defaultPrevented || !(event.target instanceof Element)) return;
        if (event.button !== (event.type === 'auxclick' ? 1 : 0)) return;
        const link = event.target.closest('nav.stcta[data-stcta-dom] > a.stcta__button[data-stcta-tracking][href]');
        if (!link) return;
        const layer = window.dataLayer || (window.dataLayer = []);
        if (typeof layer.push === 'function') {
            layer.push({
                event: link.dataset.stctaTracking,
                stcta_button_id: link.dataset.action,
                stcta_language: link.parentElement.dataset.stctaLanguage,
                stcta_destination: link.href
            });
        }
    }
    document.addEventListener('click', track);
    document.addEventListener('auxclick', track);
})();
