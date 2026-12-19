{{-- Tapping a chosen chip again clears it (the midwife did not measure it after all). Plain JS, inside a script. --}}
    (function () {
        var last = {};
        document.querySelectorAll('.lb-chip input[type=radio]').forEach(function (r) {
            if (r.name === 'membranes' || r.name === 'when') { return; }
            if (r.checked) { last[r.name] = r.value; }
            r.addEventListener('click', function () {
                if (last[r.name] === r.value) { r.checked = false; delete last[r.name]; } else { last[r.name] = r.value; }
            });
        });
    })();
