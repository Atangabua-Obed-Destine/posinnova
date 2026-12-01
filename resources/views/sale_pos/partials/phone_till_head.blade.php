{{-- PosInnova phone till (sale_pos/partials/phone_till.blade.php): decided before the page draws,
     so the computer till never flashes up on a phone. Included at the top of the till's content. --}}
<link rel="stylesheet" href="{{ asset('css/pos-phone.css?v=' . $asset_v) }}">
<script>
    (function () {
        try {
            var narrow = window.innerWidth < 768;
            document.documentElement.classList.toggle('pi-ph-narrow', narrow);
            if (narrow && localStorage.getItem('pi_ph_off') !== '1') { document.documentElement.classList.add('pi-ph-on'); }
        } catch (e) {}
    })();
</script>
