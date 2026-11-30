{{-- Shown by the app's service worker (public/sw-staff.js) when there is no connection. Kept by the worker
     on the device, so it must stand alone: no other files, both languages (it is saved before anyone signs in). --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <title>Hors ligne · Offline</title>
    <style>
        * { box-sizing:border-box; }
        html, body { margin:0; height:100%; }
        body { display:flex; align-items:center; justify-content:center; padding:24px; background:#f4f6f9; color:#101828; font:15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        .box { width:100%; max-width:420px; background:#fff; border:1px solid #e3e7ee; border-radius:14px; padding:28px 24px; text-align:center; box-shadow:0 8px 24px rgba(16,24,40,.06); }
        .ic { width:64px; height:64px; margin:0 auto 16px; border-radius:16px; background:#0f172a; display:flex; align-items:center; justify-content:center; }
        h1 { margin:0 0 4px; font-size:21px; }
        h2 { margin:0 0 14px; font-size:15px; font-weight:600; color:#5d6779; }
        p { margin:0 0 6px; color:#5d6779; font-size:14px; }
        button { margin-top:18px; width:100%; min-height:48px; border:0; border-radius:10px; background:#0f172a; color:#fff; font:inherit; font-size:15.5px; font-weight:700; cursor:pointer; }
        button:focus-visible { outline:3px solid #f59e0b; outline-offset:2px; }
        .foot { margin-top:14px; font-size:12px; color:#98a2b3; }
    </style>
</head>
<body>
    <div class="box" role="alert">
        <div class="ic" aria-hidden="true">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M16.7 11.3A10 10 0 0 1 19 13"/><path d="M5 13a10 10 0 0 1 5.2-2.8"/><path d="M10.7 5.1A16 16 0 0 1 22 9"/><path d="M2 9a16 16 0 0 1 3.3-2.3"/><path d="M8.5 16.4a5 5 0 0 1 7 0"/><path d="M12 20h.01"/></svg>
        </div>
        <h1>Pas de connexion internet</h1>
        <h2 lang="en">No internet connection</h2>
        <p>Vérifiez le Wi-Fi ou les données mobiles, puis réessayez. Rien n'est perdu : ce que vous aviez enregistré est sur le serveur.</p>
        <p lang="en">Check the Wi-Fi or mobile data, then try again. Nothing is lost: what you saved is on the server.</p>
        <button type="button" id="retry" onclick="location.reload()">Réessayer · Try again</button>
        <div class="foot">I-NNOVA POS</div>
    </div>
    <script>
        // back by itself as soon as the connection returns
        window.addEventListener('online', function () { location.reload(); });
    </script>
</body>
</html>
