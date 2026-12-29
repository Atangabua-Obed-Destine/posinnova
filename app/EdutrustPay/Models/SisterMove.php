<?php

namespace App\EdutrustPay\Models;

use Illuminate\Database\Eloquent\Model;

/** Goods moving between this shop and a sister shop that has its own install (App\EdutrustPay\Trade\Moves). */
class SisterMove extends Model
{
    protected $table = 'sister_moves';

    protected $guarded = ['id'];

    protected $casts = [
        'lines' => 'array',
        'early' => 'array',
        'from_place' => 'array',
        'to_place' => 'array',
        'synced' => 'boolean',
        'asked_at' => 'datetime',
        'sent_at' => 'datetime',
        'received_at' => 'datetime',
        'closed_at' => 'datetime',
        'seen_at' => 'datetime',
        'business_id' => 'integer',
    ];

    public function isOpen(): bool
    {
        return in_array($this->state, ['asked', 'sent'], true);
    }

    /** The place of ours these goods are for, when the message named one that is still open here. */
    public function forPlace(): ?int
    {
        $id = $this->direction === 'in' ? (string) ($this->to_place['id'] ?? '') : '';

        return ctype_digit($id) && \App\BusinessLocation::where('business_id', $this->business_id)->where('is_active', 1)->where('id', $id)->exists() ? (int) $id : null;
    }

    /** The number written on its delivery note. */
    public function number(): string
    {
        return $this->code ?: \App\EdutrustPay\Trade\Moves::codeOf($this);
    }

    /** Its last word was said here, not in the other shop. */
    public function byUs(): bool
    {
        if ($this->origin === 'owner' && $this->state === 'asked') {
            return false;
        }
        $side = ['early' => 'in', 'asked' => 'in', 'received' => 'in', 'sent' => 'out', 'refused' => 'out'][$this->state] ?? ($this->kind === 'ask' ? 'in' : 'out');

        return $side === $this->direction;
    }

    /** When that was. */
    public function lastAt()
    {
        return ['early' => $this->received_at, 'asked' => $this->asked_at, 'sent' => $this->sent_at, 'received' => $this->received_at][$this->state] ?? $this->closed_at ?? $this->updated_at;
    }

    /** What was entered from the delivery note, with the names known here. */
    public function earlyLines(): array
    {
        $names = \App\EdutrustPay\Trade\Moves::products((int) $this->business_id)->whereIn('v.sub_sku', array_map('strval', array_keys((array) $this->early)))->get()->keyBy(fn ($r) => strtolower($r->sub_sku));

        return array_map(fn ($sku, $q) => ['sku' => (string) $sku, 'qty' => $q, 'name' => isset($names[$sku]) ? \App\EdutrustPay\Trade\TradeFigures::name($names[$sku]) : (string) $sku], array_map('strval', array_keys((array) $this->early)), array_values((array) $this->early));
    }

    /** "2 × Canapé Gris, 1 × Table" */
    public function summary(int $max = 3): string
    {
        $l = array_values((array) $this->lines);
        $out = array_map(fn ($x) => \App\EdutrustPay\Trade\Doc::qty($x['qty']).' × '.$x['name'], array_slice($l, 0, $max));

        return implode(', ', $out).(count($l) > $max ? ' +'.(count($l) - $max) : '');
    }

    /** Units sent that did not arrive (once received). */
    public function missing(): float
    {
        return $this->state !== 'received' ? 0.0 : round(array_sum(array_map(fn ($x) => max(0, (float) $x['qty'] - (float) ($x['received_qty'] ?? 0)), (array) $this->lines)), 3);
    }
}
