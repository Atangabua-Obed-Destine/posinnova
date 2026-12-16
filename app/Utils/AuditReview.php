<?php

namespace App\Utils;

use Illuminate\Support\Facades\DB;

/**
 * PosInnova: marks on the lines of Reports > Activity log: "ok" (checked), "follow" (to follow up), "open" (opened
 * again), each with who, when and a note. Every mark is kept; the last one of a line is its state (is_last).
 */
class AuditReview
{
    const STATES = ['ok', 'follow', 'open'];

    const MAX = 500;

    /** @return int lines marked */
    public static function mark(int $bid, array $ids, string $state, ?string $note): int
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, self::MAX);
        $note = trim((string) $note) !== '' ? mb_substr(trim((string) $note), 0, 1000) : null;

        return DB::transaction(function () use ($bid, $ids, $state, $note) {
            // only this business's lines
            $ids = DB::table('activity_log')->where('business_id', $bid)->whereIn('id', $ids)->lockForUpdate()->pluck('id')->all();
            $was = DB::table('activity_reviews')->whereIn('activity_id', $ids)->where('is_last', 1)->pluck('state', 'activity_id')->all();
            if ($state === 'open') {
                $ids = array_values(array_filter($ids, fn ($i) => isset($was[$i]) && $was[$i] !== 'open'));
            }
            if (! $ids) {
                return 0;
            }
            DB::table('activity_reviews')->whereIn('activity_id', $ids)->where('is_last', 1)->update(['is_last' => 0]);
            DB::table('activity_reviews')->insert(array_map(fn ($i) => ['business_id' => $bid, 'activity_id' => $i, 'user_id' => auth()->id(), 'state' => $state, 'note' => $note, 'is_last' => 1, 'created_at' => now()], $ids));

            return count($ids);
        });
    }

    /** The last mark of each line: [activity id => [state, note, who, at]] ; a line opened again has none. */
    public static function last(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 1000) as $some) {
            foreach (self::rows()->whereIn('r.activity_id', $some)->where('r.is_last', 1)->where('r.state', '<>', 'open')->get() as $r) {
                $out[(int) $r->activity_id] = self::row($r);
            }
        }

        return $out;
    }

    /** Every mark of one line, the newest first. */
    public static function history(int $id): array
    {
        return self::rows()->where('r.activity_id', $id)->orderByDesc('r.id')->limit(50)->get()->map(fn ($r) => self::row($r))->all();
    }

    protected static function rows()
    {
        return DB::table('activity_reviews as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->select('r.*', DB::raw("TRIM(CONCAT_WS(' ', u.surname, u.first_name, u.last_name)) as who"));
    }

    protected static function row($r): array
    {
        return ['state' => $r->state, 'note' => (string) $r->note, 'who' => $r->who ?: '#' . $r->user_id, 'uid' => (int) $r->user_id, 'at' => $r->created_at];
    }

    /** "to look at": marked neither checked nor to follow up. For WHERE and SUM(CASE...). */
    public static function sql(string $state): string
    {
        $in = fn ($s) => "EXISTS (SELECT 1 FROM activity_reviews ar WHERE ar.activity_id = activity_log.id AND ar.is_last = 1 AND ar.state IN ($s))";

        return $state === 'todo' ? 'NOT ' . $in("'ok','follow'") : $in($state === 'follow' ? "'follow'" : "'ok'");
    }
}
