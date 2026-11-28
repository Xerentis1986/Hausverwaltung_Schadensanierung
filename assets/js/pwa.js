(function () {
    var standalone = window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
    var hint = document.getElementById('ios-a2hs-hint');
    if (hint && !standalone && /iPhone|iPad|iPod/i.test(navigator.userAgent || '')) {
        hint.style.display = 'block';
    }

    if (!('serviceWorker' in navigator)) {
        return;
    }
    var base = document.documentElement.getAttribute('data-crm-base') || '';
    var sw = (base || './') + 'sw.js';
    window.addEventListener('load', function () {
        navigator.serviceWorker.register(sw).catch(function () {});
    });
})();
