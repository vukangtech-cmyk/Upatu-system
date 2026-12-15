<?php
declare(strict_types=1);

namespace Upatu;

final class Rotation
{
    /**
     * Tengeneza ratiba ya zamu. Kura ni ya uwazi: seed ileile = mpangilio uleule.
     *
     * @param int[]  $memberIds
     * @return array<int, array{slot_no:int, due_date:string, recipient_id:int, payout:int}>
     */
    public static function build(array $memberIds, string $startDate, int $contribution, int $seed): array
    {
        $ids = array_values(array_unique($memberIds));
        $n = count($ids);
        if ($n < 2) {
            throw new \InvalidArgumentException('Angalau wanachama 2 wanahitajika.');
        }
        if ($contribution <= 0) {
            throw new \InvalidArgumentException('Mchango lazima uwe zaidi ya 0.');
        }

        // Fisher-Yates yenye seed (inaweza kuthibitishwa baadaye)
        mt_srand($seed);
        for ($i = $n - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }

        $start = new \DateTimeImmutable($startDate);
        $payout = $contribution * $n;
        $slots = [];
        foreach ($ids as $k => $memberId) {
            $slots[] = [
                'slot_no'      => $k + 1,
                'due_date'     => self::addMonthsClamped($start, $k)->format('Y-m-d'),
                'recipient_id' => $memberId,
                'payout'       => $payout,
            ];
        }
        return $slots;
    }

    /** Ongeza miezi bila kuruka mwezi (mf. 31 Jan + 1 mwezi = 28/29 Feb). */
    private static function addMonthsClamped(\DateTimeImmutable $d, int $months): \DateTimeImmutable
    {
        $day = (int)$d->format('j');
        $first = $d->modify('first day of this month')->modify("+{$months} months");
        $last = (int)$first->format('t');
        return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), min($day, $last));
    }
}
