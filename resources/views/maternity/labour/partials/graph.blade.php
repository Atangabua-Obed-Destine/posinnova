{{--
    PosInnova labour ward: the WHO (modified) partograph drawn from the standing checks. $w, $live (oldest first),
    $paper (true on the printed sheet: no colours needed to read it).
    Top to bottom: the baby's heart (110–160 shaded), the waters and moulding, the cervix X and the head O with the
    alert and action lines, the hours, contractions in 10 minutes (shaded by length), oxytocin and drugs, the pulse
    and blood pressure, the temperature, the urine.
--}}
@php
    $P = \App\Utils\Partograph::class;
    $paper = ! empty($paper);
    $live = collect($live)->values();
    $first = $live->first();
    $t0 = $w->started_at->copy();
    if ($first && $first->observed_at->lt($t0)) {
        $t0 = $first->observed_at->copy();
    }
    $t0 = $t0->copy()->minute($t0->minute >= 30 ? 30 : 0)->second(0);
    $endT = $w->status === 'open' ? now() : ($w->ended_at ?: optional($live->last())->observed_at ?: $t0);
    if ($live->last() && $live->last()->observed_at->gt($endT)) {
        $endT = $live->last()->observed_at;
    }
    $H = (int) min(36, max(12, ceil(max(0, $endT->getTimestamp() - $t0->getTimestamp()) / 3600) + 1));
    $L = 112;
    $ph = 54;
    $W = $L + $H * $ph + 14;
    $x = fn ($t) => round($L + ($t->getTimestamp() - $t0->getTimestamp()) / 3600 * $ph, 1);
    $red = $paper ? '#111827' : '#b42318';
    $start = $P::activeStart($live);
    $y = 8;
    $out = [];
    $txt = fn ($xx, $yy, $s, $extra = '') => '<text x="' . $xx . '" y="' . $yy . '" ' . $extra . '>' . e($s) . '</text>';
    $hline = fn ($yy, $c = '#e4e7ec', $wd = 1) => '<line x1="' . $L . '" y1="' . $yy . '" x2="' . ($L + $H * $ph) . '" y2="' . $yy . '" stroke="' . $c . '" stroke-width="' . $wd . '"/>';
    $vgrid = function ($top, $h, $half = true) use ($L, $H, $ph) {
        $s = '';
        for ($i = 0; $i <= $H * ($half ? 2 : 1); $i++) {
            $xx = $L + $i * $ph / ($half ? 2 : 1);
            $s .= '<line x1="' . $xx . '" y1="' . $top . '" x2="' . $xx . '" y2="' . ($top + $h) . '" stroke="' . ($i % ($half ? 2 : 1) === 0 ? '#d0d5dd' : '#f2f4f7') . '"/>';
        }

        return $s;
    };
    $label = fn ($top, $h, $s) => '<text x="6" y="' . ($top + $h / 2 + 4) . '" font-size="11" font-weight="bold" fill="#344054">' . e($s) . '</text>';
    $row = function ($name, $h, $values) use (&$y, &$out, $L, $H, $ph, $vgrid, $label, $hline, $x) {
        $out[] = $label($y, $h, $name) . $vgrid($y, $h) . '<rect x="' . $L . '" y="' . $y . '" width="' . ($H * $ph) . '" height="' . $h . '" fill="none" stroke="#98a2b3"/>';
        $values = array_values($values);
        foreach ($values as $i => [$t, $s, $bad]) {
            $room = isset($values[$i + 1]) ? $x($values[$i + 1][0]) - $x($t) - 4 : $L + $H * $ph - $x($t) - 4;
            $max = max(2, (int) floor($room / 5.6));
            $s = mb_strlen($s) > $max ? mb_substr($s, 0, max(1, $max - 1)) . '…' : $s;
            $out[] = '<text x="' . ($x($t) + 2) . '" y="' . ($y + $h - 5) . '" font-size="10" ' . ($bad ? 'font-weight="bold" fill="' . ($bad === true ? '#b42318' : $bad) . '"' : 'fill="#101828"') . '><title>' . e($values[$i][1]) . '</title>' . e($s) . '</text>';
        }
        $y += $h;
    };

    // 1. the baby's heart 80–200
    $top = $y; $h = 150; $fy = fn ($v) => round($top + (200 - max(80, min(200, $v))) / 120 * $h, 1);
    $out[] = '<rect x="' . $L . '" y="' . $fy(160) . '" width="' . ($H * $ph) . '" height="' . ($fy(110) - $fy(160)) . '" fill="' . ($paper ? '#f3f4f6' : '#ecfdf3') . '"/>';
    $out[] = $vgrid($top, $h);
    for ($v = 80; $v <= 200; $v += 10) {
        $out[] = $hline($fy($v), in_array($v, [110, 160]) ? '#6ce9a6' : '#eaecf0', in_array($v, [110, 160]) ? 1.5 : 1);
        if ($v % 20 === 0) {
            $out[] = $txt($L - 4, $fy($v) + 4, $v, 'font-size="10" text-anchor="end" fill="#475467"');
        }
    }
    $out[] = $label($top, $h, __('labour.ax_fhr')) . '<rect x="' . $L . '" y="' . $top . '" width="' . ($H * $ph) . '" height="' . $h . '" fill="none" stroke="#98a2b3"/>';
    $pts = $live->filter(fn ($c) => $c->fhr)->values();
    if ($pts->count() > 1) {
        $out[] = '<polyline fill="none" stroke="#1d4ed8" stroke-width="1.6" points="' . $pts->map(fn ($c) => $x($c->observed_at) . ',' . $fy($c->fhr))->implode(' ') . '"/>';
    }
    foreach ($pts as $c) {
        $bad = $c->fhr < 110 || $c->fhr > 160;
        $out[] = '<circle cx="' . $x($c->observed_at) . '" cy="' . $fy($c->fhr) . '" r="' . ($bad ? 4.5 : 3) . '" fill="' . ($bad ? $red : '#1d4ed8') . '"/>';
        if ($bad) {
            $out[] = $txt($x($c->observed_at) + 6, $fy($c->fhr) - 4, $c->fhr, 'font-size="10" font-weight="bold" fill="' . $red . '"');
        }
    }
    $y += $h + 4;

    // 2. the waters, moulding
    $row(__('labour.ax_liquor'), 18, $live->filter(fn ($c) => $c->liquor)->map(fn ($c) => [$c->observed_at, $c->liquor, in_array($c->liquor, ['M', 'B'], true) ? $red : false])->all());
    $row(__('labour.ax_moulding'), 18, $live->filter(fn ($c) => $c->moulding !== null)->map(fn ($c) => [$c->observed_at, ['0', '+', '++', '+++'][(int) $c->moulding], (int) $c->moulding === 3 ? $red : false])->all());
    $y += 6;

    // 3. the cervix 0–10 cm (X), the head in fifths (O), the alert and action lines
    $top = $y; $h = 220; $cy = fn ($cm) => round($top + (10 - max(0, min(10, $cm))) * $h / 10, 1);
    $out[] = $vgrid($top, $h);
    for ($v = 0; $v <= 10; $v++) {
        $out[] = $hline($cy($v), $v === 4 ? '#98a2b3' : '#eaecf0', $v === 4 ? 1.4 : 1);
        $out[] = $txt($L - 4, $cy($v) + 4, $v, 'font-size="10" text-anchor="end" fill="#475467"');
        if ($v % 2 === 0) {
            $out[] = $txt($L - 22, $cy($v) + 4, $v / 2, 'font-size="9" text-anchor="end" fill="#98a2b3"');
        }
    }
    $out[] = '<text x="6" y="' . ($top + $h / 2 - 6) . '" font-size="11" font-weight="bold" fill="#344054">' . e(__('labour.ax_cervix')) . '</text>';
    $out[] = '<text x="6" y="' . ($top + $h / 2 + 10) . '" font-size="11" font-weight="bold" fill="#344054">' . e(__('labour.ax_descent')) . '</text>';
    $out[] = '<rect x="' . $L . '" y="' . $top . '" width="' . ($H * $ph) . '" height="' . $h . '" fill="none" stroke="#98a2b3"/>';
    $out[] = '<clipPath id="lbclip"><rect x="' . $L . '" y="' . ($top - 2) . '" width="' . ($H * $ph) . '" height="' . ($h + 4) . '"/></clipPath>';
    if ($start) {
        $a1 = $start['at']; $a2 = $P::alertAt($start, 10);
        $out[] = '<g clip-path="url(#lbclip)">';
        $out[] = '<line x1="' . $x($a1) . '" y1="' . $cy($start['cm']) . '" x2="' . $x($a2) . '" y2="' . $cy(10) . '" stroke="' . ($paper ? '#111827' : '#f79009') . '" stroke-width="2"/>';
        $out[] = '<line x1="' . $x($a1->copy()->addHours(4)) . '" y1="' . $cy($start['cm']) . '" x2="' . $x($a2->copy()->addHours(4)) . '" y2="' . $cy(10) . '" stroke="' . ($paper ? '#111827' : '#d92d20') . '" stroke-width="2" stroke-dasharray="' . ($paper ? '6 3' : '0') . '"/>';
        $out[] = '</g>';
        $out[] = $txt(min($x($a2) + 3, $L + $H * $ph - 40), $cy(10) + 12, __('labour.alert_line'), 'font-size="11" font-weight="bold" fill="' . ($paper ? '#111827' : '#b54708') . '"');
        $out[] = $txt(min($x($a2->copy()->addHours(4)) + 3, $L + $H * $ph - 40), $cy(10) + 12, __('labour.action_line'), 'font-size="11" font-weight="bold" fill="' . ($paper ? '#111827' : '#b42318') . '"');
    }
    $ds = $live->filter(fn ($c) => $c->descent !== null)->values();
    if ($ds->count() > 1) {
        $out[] = '<polyline fill="none" stroke="#475467" stroke-width="1" stroke-dasharray="3 2" points="' . $ds->map(fn ($c) => $x($c->observed_at) . ',' . $cy($c->descent * 2))->implode(' ') . '"/>';
    }
    foreach ($ds as $c) {
        $out[] = '<circle cx="' . $x($c->observed_at) . '" cy="' . $cy($c->descent * 2) . '" r="4.5" fill="#fff" stroke="#101828" stroke-width="1.8"/>';
    }
    $cx = $live->filter(fn ($c) => $c->dilatation !== null)->values();
    if ($cx->count() > 1) {
        $out[] = '<polyline fill="none" stroke="#101828" stroke-width="1.2" points="' . $cx->map(fn ($c) => $x($c->observed_at) . ',' . $cy($c->dilatation))->implode(' ') . '"/>';
    }
    foreach ($cx as $c) {
        $pl = $P::place($c, $start);
        $col = in_array($pl, ['alert', 'action'], true) ? $red : '#101828';
        $xx = $x($c->observed_at); $yy = $cy($c->dilatation); $r = 5;
        $out[] = '<path d="M' . ($xx - $r) . ' ' . ($yy - $r) . 'L' . ($xx + $r) . ' ' . ($yy + $r) . 'M' . ($xx + $r) . ' ' . ($yy - $r) . 'L' . ($xx - $r) . ' ' . ($yy + $r) . '" stroke="' . $col . '" stroke-width="2.2"/>';
    }
    $y += $h;

    // 4. the hours
    $out[] = $label($y, 30, __('labour.ax_hours'));
    for ($i = 0; $i <= $H; $i++) {
        $xx = $L + $i * $ph;
        $out[] = $txt($xx, $y + 12, $i, 'font-size="10" text-anchor="middle" fill="#101828" font-weight="bold"');
        if ($i < $H) {
            $out[] = $txt($xx + 2, $y + 25, $t0->copy()->addHours($i)->format('H:i'), 'font-size="9" fill="#475467"');
        }
    }
    $y += 34;

    // 5. contractions in 10 minutes: 5 boxes a half-hour, shaded by how long they last
    $top = $y; $h = 60; $bh = $h / 5;
    [$c1, $c2] = array_pad(explode(' /', __('labour.ax_ctx'), 2), 2, '');
    $out[] = '<text x="6" y="' . ($top + 26) . '" font-size="11" font-weight="bold" fill="#344054">' . e($c1) . '<tspan x="6" dy="14">' . e($c2 !== '' ? '/' . $c2 : '') . '</tspan></text>';
    $out[] = $vgrid($top, $h);
    for ($i = 0; $i <= 5; $i++) {
        $out[] = $hline($top + $i * $bh, '#d0d5dd');
        if ($i < 5) {
            $out[] = $txt($L - 4, $top + $h - $i * $bh - 2, $i + 1, 'font-size="9" text-anchor="end" fill="#475467"');
        }
    }
    foreach ($live->filter(fn ($c) => $c->contractions !== null) as $c) {
        $slot = floor(($c->observed_at->getTimestamp() - $t0->getTimestamp()) / 1800);
        $xx = $L + $slot * $ph / 2;
        $fill = ['1' => 'url(#lbdots)', '2' => 'url(#lbstripes)', '3' => '#344054'][(string) $c->contraction_sec] ?? '#98a2b3';
        for ($i = 0; $i < min(5, (int) $c->contractions); $i++) {
            $out[] = '<rect x="' . ($xx + 1) . '" y="' . ($top + $h - ($i + 1) * $bh + 1) . '" width="' . ($ph / 2 - 2) . '" height="' . ($bh - 2) . '" fill="' . $fill . '" stroke="#344054" stroke-width=".6"/>';
        }
        if ((int) $c->contractions > 5) {
            $out[] = $txt($xx + 3, $top - 2, $c->contractions, 'font-size="10" font-weight="bold" fill="' . $red . '"');
        }
    }
    $y += $h + 4;

    // 6. oxytocin and drugs
    // written when it changes (the same drip every half-hour is one entry)
    $changes = function ($col) use ($live) {
        $o = []; $was = null;
        foreach ($live->filter(fn ($c) => $c->$col) as $c) {
            if ($c->$col !== $was) { $o[] = [$c->observed_at, $c->$col, false]; }
            $was = $c->$col;
        }

        return $o;
    };
    $row(__('labour.ax_oxy'), 18, $changes('oxytocin'));
    $row(__('labour.ax_drugs'), 18, $live->filter(fn ($c) => $c->drugs)->map(fn ($c) => [$c->observed_at, $c->drugs, false])->all());
    $y += 6;

    // 7. pulse • and blood pressure ↕ 60–180
    $top = $y; $h = 150; $py = fn ($v) => round($top + (180 - max(40, min(190, $v))) / 120 * $h, 1);
    $out[] = $vgrid($top, $h);
    for ($v = 60; $v <= 180; $v += 10) {
        $out[] = $hline($py($v), '#eaecf0');
        if ($v % 20 === 0) {
            $out[] = $txt($L - 4, $py($v) + 4, $v, 'font-size="10" text-anchor="end" fill="#475467"');
        }
    }
    $out[] = $label($top, $h, __('labour.ax_pulse')) . '<rect x="' . $L . '" y="' . $top . '" width="' . ($H * $ph) . '" height="' . $h . '" fill="none" stroke="#98a2b3"/>';
    $out[] = '<clipPath id="lbclip2"><rect x="' . $L . '" y="' . $top . '" width="' . ($H * $ph) . '" height="' . $h . '"/></clipPath><g clip-path="url(#lbclip2)">';
    foreach ($live->filter(fn ($c) => $c->bp_systolic && $c->bp_diastolic) as $c) {
        $bad = $c->bp_systolic >= 140 || $c->bp_diastolic >= 90 || $c->bp_systolic < 90;
        $xx = $x($c->observed_at) + 3; $col = $bad ? $red : '#101828';
        $out[] = '<line x1="' . $xx . '" y1="' . $py($c->bp_systolic) . '" x2="' . $xx . '" y2="' . $py($c->bp_diastolic) . '" stroke="' . $col . '" stroke-width="1.6"/>';
        $out[] = '<path d="M' . ($xx - 4) . ' ' . ($py($c->bp_systolic) + 5) . 'L' . $xx . ' ' . $py($c->bp_systolic) . 'L' . ($xx + 4) . ' ' . ($py($c->bp_systolic) + 5) . 'M' . ($xx - 4) . ' ' . ($py($c->bp_diastolic) - 5) . 'L' . $xx . ' ' . $py($c->bp_diastolic) . 'L' . ($xx + 4) . ' ' . ($py($c->bp_diastolic) - 5) . '" fill="none" stroke="' . $col . '" stroke-width="1.6"/>';
    }
    $pp = $live->filter(fn ($c) => $c->pulse)->values();
    if ($pp->count() > 1) {
        $out[] = '<polyline fill="none" stroke="#7a5af8" stroke-width="1.2" points="' . $pp->map(fn ($c) => $x($c->observed_at) . ',' . $py($c->pulse))->implode(' ') . '"/>';
    }
    foreach ($pp as $c) {
        $bad = $c->pulse >= 120 || $c->pulse < 60;
        $out[] = '<circle cx="' . $x($c->observed_at) . '" cy="' . $py($c->pulse) . '" r="3.5" fill="' . ($bad ? $red : '#7a5af8') . '"/>';
    }
    $out[] = '</g>';
    $y += $h + 4;

    // 8. temperature, urine
    $row(__('labour.ax_temp'), 18, $live->filter(fn ($c) => $c->temperature !== null)->map(fn ($c) => [$c->observed_at, $P::cm($c->temperature), ((float) $c->temperature >= 38 || (float) $c->temperature < 35) ? $red : false])->all());
    $row(__('labour.ax_protein'), 18, $live->filter(fn ($c) => $c->urine_protein !== null)->map(fn ($c) => [$c->observed_at, $c->urine_protein, in_array($c->urine_protein, ['++', '+++'], true) ? $red : false])->all());
    $row(__('labour.ax_acetone'), 18, $live->filter(fn ($c) => $c->urine_acetone !== null)->map(fn ($c) => [$c->observed_at, $c->urine_acetone, in_array($c->urine_acetone, ['++', '+++'], true) ? $red : false])->all());
    $row(__('labour.ax_volume'), 18, $live->filter(fn ($c) => $c->urine_ml !== null)->map(fn ($c) => [$c->observed_at, $c->urine_ml, false])->all());
    $y += 6;

    // now
    if ($w->status === 'open' && now()->gte($t0) && now()->lte($t0->copy()->addHours($H))) {
        $out[] = '<line x1="' . $x(now()) . '" y1="4" x2="' . $x(now()) . '" y2="' . $y . '" stroke="#1d4ed8" stroke-width="1" stroke-dasharray="2 3" opacity=".7"/>';
    }
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {{ $W }} {{ $y }}" role="img" aria-label="@lang('labour.chart')" class="lb-svg">
    <defs>
        <pattern id="lbdots" width="4" height="4" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r=".9" fill="#344054"/></pattern>
        <pattern id="lbstripes" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><line x1="0" y1="0" x2="0" y2="5" stroke="#344054" stroke-width="1.6"/></pattern>
    </defs>
    <rect x="0" y="0" width="{{ $W }}" height="{{ $y }}" fill="#fff"/>
    {!! implode('', $out) !!}
</svg>
