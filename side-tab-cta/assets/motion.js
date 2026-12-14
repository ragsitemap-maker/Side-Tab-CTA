// A site using the same player may have registered the element already.
if (!customElements.get('dotlottie-wc')) {
    await import('./vendor/dotlottie/dotlottie-wc.js');
}
const preference = matchMedia('(prefers-reduced-motion: reduce)');
for (const element of document.querySelectorAll('.stcta dotlottie-wc[data-src]')) {
    const player = element.dotLottie;
    if (!player) continue;
    const update = () => {
        element.parentElement.classList.toggle('is-playing', player.isLoaded && !preference.matches);
        if (preference.matches) player.pause();
        else if (player.isLoaded) player.play();
    };
    player.addEventListener('load', update);
    player.addEventListener('loadError', () => element.parentElement.classList.remove('is-playing'));
    function start() {
        if (player.isReady && !preference.matches && !element.hasAttribute('src')) {
            element.setAttribute('src', element.dataset.src);
        }
        update();
    }
    player.addEventListener('ready', start);
    preference.addEventListener('change', start);
    start();
}

