{{-- PosInnova as an app (PWA): registers the service worker (public/sw-staff.js, offline page only) and shows every
     [data-pi-install] element (kept display:none) when this device can install the app: the browser offered it
     (Chrome, Edge, Android), or an iPhone/iPad (Share → Add to Home Screen, explained on click). Not inside the
     desktop workspace's tab frames; nothing once the app runs installed (html.pi-app). --}}
<script>
(function () {
    if (window.top !== window) { return; }
    var SW = @json(asset('sw-staff.js')), SCOPE = @json(url('/') . '/'), IOS_TEXT = @json(__('bizlogin.app_ios'));
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () { navigator.serviceWorker.register(SW, { scope: SCOPE }).catch(function () {}); });
    }
    var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
    if (standalone) { document.documentElement.classList.add('pi-app'); return; }
    // a business with its own sub-address installs there: "Install the app" goes to it
    var homeMeta = document.querySelector('meta[name=pi-app-home]'), HOME = homeMeta ? homeMeta.content : '';
    var deferred = null, ua = navigator.userAgent || '';
    var isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    function show(on) {
        [].forEach.call(document.querySelectorAll('[data-pi-install]'), function (e) { e.style.display = on ? '' : 'none'; });
    }
    if (HOME) {
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { show(true); }); } else { show(true); }
    }
    window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferred = e; show(true); });
    window.addEventListener('appinstalled', function () { deferred = null; show(false); });
    if (isIOS) {
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { show(true); }); } else { show(true); }
    }
    document.addEventListener('click', function (e) {
        var t = e.target.closest ? e.target.closest('[data-pi-install-btn]') : null;
        if (!t) { return; }
        e.preventDefault();
        if (HOME) {
            window.location.href = HOME;
        } else if (deferred) {
            deferred.prompt();
            deferred.userChoice.then(function () { deferred = null; show(false); }, function () {});
        } else if (isIOS) {
            alert(IOS_TEXT);
        }
    });
    // arrived to install (?install=1): the button stands out
    if (/[?&]install=1/.test(location.search)) {
        document.documentElement.classList.add('pi-install-ask');
    }
})();
</script>
