(() => {
    for (const rail of document.querySelectorAll('nav[data-stcta-dom]')) {
        const fit = () => {
            const natural = Math.max(rail.scrollHeight, rail.offsetHeight);
            rail.toggleAttribute('data-scroll', natural > window.innerHeight * 0.96 + 1);
            rail.style.setProperty('--stcta-half-height', Math.ceil(rail.offsetHeight / 2) + 'px');
        };
        new ResizeObserver(fit).observe(rail);
        window.addEventListener('resize', fit);
        fit();
    }
})();
