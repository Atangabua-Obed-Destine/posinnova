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

    /** Its last word was said here, not in the other shop. */
    public function byUs(): bool
    {
        $side = ['asked' => 'in', 'received' => 'in', 'sent' => 'out', 'refused' => 'out'][$this->state] ?? ($this->kind === 'ask' ? 'in' : 'out');

        return $side === $this->direction;
    }

    /** When that was. */
    public function lastAt()
    {
        return ['asked' => $this->asked_at, 'sent' => $this->sent_at, 'received' => $this->received_at][$this->state] ?? $this->closed_at ?? $this->updated_at;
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
