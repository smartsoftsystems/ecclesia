<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Computes the General Roman Calendar skeleton for a civil year: seasons,
 * liturgical colours, Sunday (A/B/C) and weekday (I/II) cycles, moveable
 * feasts derived from Easter, and the principal fixed solemnities.
 *
 * Readings are included for the principal solemnities; all other days get
 * their references from the parish office (editable in the Pastoral module)
 * or from a CSV lectionary import.
 */
class LiturgicalCalendar
{
    public function __construct(private bool $epiphanyOnSunday = true, private bool $ascensionOnSunday = true) {}

    public static function easter(int $year): CarbonImmutable
    {
        // Anonymous Gregorian algorithm (Meeus/Jones/Butcher)
        $a = $year % 19; $b = intdiv($year, 100); $c = $year % 100;
        $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day);
    }

    public static function firstAdvent(int $year): CarbonImmutable
    {
        // Sunday falling between Nov 27 and Dec 3
        $christmas = CarbonImmutable::create($year, 12, 25);

        return $christmas->subDays($christmas->dayOfWeek === 0 ? 7 : $christmas->dayOfWeek)->subWeeks(3);
    }

    /** Sunday cycle for the liturgical year that ENDS in $liturgicalYear. */
    public static function sundayCycle(int $liturgicalYear): string
    {
        return ['C', 'A', 'B'][$liturgicalYear % 3];
    }

    public function generate(int $year): array
    {
        $days = [];
        $date = CarbonImmutable::create($year, 1, 1);
        while ($date->year === $year) {
            $days[$date->toDateString()] = $this->describe($date);
            $date = $date->addDay();
        }

        return $days;
    }

    public function describe(CarbonImmutable $date): array
    {
        $date = $date->startOfDay();
        $y = $date->year;
        $advent = self::firstAdvent($y);
        $litYear = $date->gte($advent) ? $y + 1 : $y;
        $cycleYear = $litYear;

        $k = $this->keyDates($date->gte($advent) ? $y + 1 : $y);
        $base = [
            'date' => $date->toDateString(),
            'sunday_cycle' => self::sundayCycle($cycleYear),
            'weekday_cycle' => $cycleYear % 2 === 1 ? 'I' : 'II',
        ];

        [$season, $celebration, $rank, $color] = $this->seasonal($date, $k);

        if ($fixed = $this->solemnity($date, $k)) {
            [$celebration, $rank, $color] = $fixed;
        }

        return $base + compact('season', 'celebration', 'rank', 'color') + ($this->readings($celebration, $base['sunday_cycle']) ?? []);
    }

    private function keyDates(int $litYear): array
    {
        $prevYear = $litYear - 1;
        $easter = self::easter($litYear);
        $christmas = CarbonImmutable::create($prevYear, 12, 25);
        $jan6 = CarbonImmutable::create($litYear, 1, 6);
        $epiphany = $jan6;
        if ($this->epiphanyOnSunday) { // transferred to the Sunday between Jan 2 and Jan 8
            $jan2 = CarbonImmutable::create($litYear, 1, 2);
            $epiphany = $jan2->dayOfWeek === 0 ? $jan2 : $jan2->next(CarbonImmutable::SUNDAY);
        }
        // Baptism of the Lord: Sunday after Epiphany, or Monday if Epiphany falls on Jan 7/8
        $baptism = $epiphany->day >= 7 ? $epiphany->addDay() : $epiphany->next(CarbonImmutable::SUNDAY);

        return [
            'advent_prev' => self::firstAdvent($prevYear),
            'christmas' => $christmas,
            'epiphany' => $epiphany,
            'baptism' => $baptism,
            'ash_wednesday' => $easter->subDays(46),
            'palm_sunday' => $easter->subWeek(),
            'holy_thursday' => $easter->subDays(3),
            'good_friday' => $easter->subDays(2),
            'holy_saturday' => $easter->subDay(),
            'easter' => $easter,
            'divine_mercy' => $easter->addWeek(),
            'ascension' => $this->ascensionOnSunday ? $easter->addDays(42) : $easter->addDays(39),
            'pentecost' => $easter->addDays(49),
            'trinity' => $easter->addDays(56),
            'corpus_christi' => $this->ascensionOnSunday ? $easter->addDays(63) : $easter->addDays(60),
            'sacred_heart' => $easter->addDays(68),
            'advent' => self::firstAdvent($litYear),
            'christ_king' => self::firstAdvent($litYear)->subWeek(),
            'holy_family' => $this->holyFamily($prevYear),
        ];
    }

    private function holyFamily(int $year): CarbonImmutable
    {
        $christmas = CarbonImmutable::create($year, 12, 25);

        return $christmas->dayOfWeek === 0 ? CarbonImmutable::create($year, 12, 30) : $christmas->next(CarbonImmutable::SUNDAY);
    }

    private function ordinal(int $n): string
    {
        $words = [1 => 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh'];
        if (isset($words[$n])) {
            return $words[$n];
        }
        $suffix = ($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n.$suffix;
    }

    /** @return array{0:string,1:string,2:string,3:string} season, celebration, rank, colour */
    private function seasonal(CarbonImmutable $d, array $k): array
    {
        $dow = $d->dayOfWeek;
        $isSunday = $dow === 0;
        $dayName = $d->format('l');

        if ($d->gte($k['advent'])) { // Advent of the next liturgical year (Dec)
            return $this->advent($d, $k['advent']);
        }
        if ($d->lte($k['baptism']) && $d->gte($k['christmas'])) {
            return ['christmas', $isSunday ? 'Sunday in the Christmas season' : "$dayName of Christmas Time", $isSunday ? 'sunday' : 'weekday', 'white'];
        }
        if ($d->lt($k['christmas']) && $d->gte($k['advent_prev'])) {
            return $this->advent($d, $k['advent_prev']);
        }
        if ($d->gte($k['ash_wednesday']) && $d->lt($k['holy_thursday'])) {
            if ($d->lt($k['ash_wednesday']->addDays(4))) {
                return ['lent', $d->eq($k['ash_wednesday']) ? 'Ash Wednesday' : "$dayName after Ash Wednesday", 'weekday', 'violet'];
            }
            $week = intdiv((int) $k['ash_wednesday']->addDays(4)->diffInDays($d), 7) + 1;
            if ($d->gte($k['palm_sunday'])) {
                return ['lent', $isSunday ? 'Palm Sunday of the Passion of the Lord' : "$dayName of Holy Week", $isSunday ? 'sunday' : 'weekday', $isSunday ? 'red' : 'violet'];
            }

            return ['lent', $isSunday ? $this->ordinal($week).' Sunday of Lent' : "$dayName of the ".$this->ordinal($week).' Week of Lent',
                $isSunday ? 'sunday' : 'weekday', ($isSunday && $week === 4) ? 'rose' : 'violet'];
        }
        if ($d->gte($k['holy_thursday']) && $d->lt($k['easter'])) {
            return ['triduum', match (true) {
                $d->eq($k['holy_thursday']) => 'Holy Thursday - Mass of the Lord\'s Supper',
                $d->eq($k['good_friday']) => 'Good Friday of the Passion of the Lord',
                default => 'Holy Saturday',
            }, 'solemnity', $d->eq($k['good_friday']) ? 'red' : ($d->eq($k['holy_thursday']) ? 'white' : 'violet')];
        }
        if ($d->gte($k['easter']) && $d->lte($k['pentecost'])) {
            $week = intdiv((int) $k['easter']->diffInDays($d), 7) + 1;
            if ($week === 1) {
                return ['easter', $isSunday ? 'Easter Sunday of the Resurrection of the Lord' : "$dayName within the Octave of Easter", 'solemnity', 'white'];
            }

            return ['easter', $isSunday ? $this->ordinal($week).' Sunday of Easter' : "$dayName of the ".$this->ordinal($week).' Week of Easter',
                $isSunday ? 'sunday' : 'weekday', 'white'];
        }

        // Ordinary Time
        if ($d->lt($k['ash_wednesday'])) {
            $week = intdiv((int) $k['baptism']->startOfWeek(CarbonImmutable::SUNDAY)->diffInDays($d), 7) + 1;
            if ($k['baptism']->dayOfWeek === 1) { // Monday Baptism: that week is week 1
                $week = intdiv((int) $k['baptism']->subDay()->diffInDays($d), 7) + 1;
            }
        } else {
            // Count back from Christ the King (34th Sunday)
            $weeksBefore = intdiv((int) $d->startOfWeek(CarbonImmutable::SUNDAY)->diffInDays($k['christ_king']), 7);
            $week = 34 - $weeksBefore;
        }

        return ['ordinary', $isSunday ? $this->ordinal($week).' Sunday in Ordinary Time' : "$dayName of the ".$this->ordinal($week).' Week in Ordinary Time',
            $isSunday ? 'sunday' : 'weekday', 'green'];
    }

    private function advent(CarbonImmutable $d, CarbonImmutable $start): array
    {
        $week = intdiv((int) $start->diffInDays($d), 7) + 1;
        $isSunday = $d->dayOfWeek === 0;

        return ['advent', $isSunday ? $this->ordinal($week).' Sunday of Advent' : $d->format('l').' of the '.$this->ordinal($week).' Week of Advent',
            $isSunday ? 'sunday' : 'weekday', ($isSunday && $week === 3) ? 'rose' : 'violet'];
    }

    /** Principal solemnities and feasts that override the seasonal day. */
    private function solemnity(CarbonImmutable $d, array $k): ?array
    {
        $md = $d->format('m-d');
        $moveable = [
            'epiphany' => ['The Epiphany of the Lord', 'solemnity', 'white'],
            'baptism' => ['The Baptism of the Lord', 'feast', 'white'],
            'holy_family' => ['The Holy Family of Jesus, Mary and Joseph', 'feast', 'white'],
            'divine_mercy' => ['Second Sunday of Easter (Divine Mercy Sunday)', 'solemnity', 'white'],
            'ascension' => ['The Ascension of the Lord', 'solemnity', 'white'],
            'pentecost' => ['Pentecost Sunday', 'solemnity', 'red'],
            'trinity' => ['The Most Holy Trinity', 'solemnity', 'white'],
            'corpus_christi' => ['The Most Holy Body and Blood of Christ', 'solemnity', 'white'],
            'sacred_heart' => ['The Most Sacred Heart of Jesus', 'solemnity', 'white'],
            'christ_king' => ['Our Lord Jesus Christ, King of the Universe', 'solemnity', 'white'],
        ];
        foreach ($moveable as $key => $info) {
            if (isset($k[$key]) && $d->eq($k[$key])) {
                return $info;
            }
        }
        $fixed = [
            '01-01' => ['Mary, the Holy Mother of God', 'solemnity', 'white'],
            '02-02' => ['The Presentation of the Lord', 'feast', 'white'],
            '03-19' => ['Saint Joseph, Spouse of the Blessed Virgin Mary', 'solemnity', 'white'],
            '03-25' => ['The Annunciation of the Lord', 'solemnity', 'white'],
            '06-03' => ['Saints Charles Lwanga and Companions, Martyrs', 'memorial', 'red'],
            '06-24' => ['The Nativity of Saint John the Baptist', 'solemnity', 'white'],
            '06-29' => ['Saints Peter and Paul, Apostles', 'solemnity', 'red'],
            '08-06' => ['The Transfiguration of the Lord', 'feast', 'white'],
            '08-15' => ['The Assumption of the Blessed Virgin Mary', 'solemnity', 'white'],
            '09-14' => ['The Exaltation of the Holy Cross', 'feast', 'red'],
            '11-01' => ['All Saints', 'solemnity', 'white'],
            '11-02' => ['The Commemoration of All the Faithful Departed (All Souls)', 'feast', 'violet'],
            '12-08' => ['The Immaculate Conception of the Blessed Virgin Mary', 'solemnity', 'white'],
            '12-25' => ['The Nativity of the Lord (Christmas)', 'solemnity', 'white'],
            '12-26' => ['Saint Stephen, the First Martyr', 'feast', 'red'],
        ];
        // Solemnities do not displace Sundays of Advent/Lent/Easter or Holy Week; keep it simple:
        if (isset($fixed[$md])) {
            $inProtected = $d->dayOfWeek === 0 && ! in_array($md, ['12-25', '01-01', '11-01', '08-15', '06-29'], true);
            $inHolyWeek = $d->gte($k['palm_sunday']) && $d->lte($k['divine_mercy']);
            if (! $inProtected && ! $inHolyWeek) {
                return $fixed[$md];
            }
        }

        return null;
    }

    /** Lectionary references for the principal celebrations. */
    private function readings(?string $celebration, string $cycle): ?array
    {
        $palmGospel = ['A' => 'Mt 26:14-27:66', 'B' => 'Mk 14:1-15:47', 'C' => 'Lk 22:14-23:56'][$cycle];
        $map = [
            'Mary, the Holy Mother of God' => ['Nm 6:22-27', 'Ps 67:2-3, 5, 6, 8', 'Gal 4:4-7', 'Lk 2:16-21'],
            'The Epiphany of the Lord' => ['Is 60:1-6', 'Ps 72:1-2, 7-8, 10-11, 12-13', 'Eph 3:2-3a, 5-6', 'Mt 2:1-12'],
            'Ash Wednesday' => ['Jl 2:12-18', 'Ps 51:3-4, 5-6ab, 12-13, 14 and 17', '2 Cor 5:20-6:2', 'Mt 6:1-6, 16-18'],
            'The Annunciation of the Lord' => ['Is 7:10-14; 8:10', 'Ps 40:7-8a, 8b-9, 10, 11', 'Heb 10:4-10', 'Lk 1:26-38'],
            'Palm Sunday of the Passion of the Lord' => ['Is 50:4-7', 'Ps 22:8-9, 17-18, 19-20, 23-24', 'Phil 2:6-11', $palmGospel],
            'Holy Thursday - Mass of the Lord\'s Supper' => ['Ex 12:1-8, 11-14', 'Ps 116:12-13, 15-16bc, 17-18', '1 Cor 11:23-26', 'Jn 13:1-15'],
            'Good Friday of the Passion of the Lord' => ['Is 52:13-53:12', 'Ps 31:2, 6, 12-13, 15-16, 17, 25', 'Heb 4:14-16; 5:7-9', 'Jn 18:1-19:42'],
            'Easter Sunday of the Resurrection of the Lord' => ['Acts 10:34a, 37-43', 'Ps 118:1-2, 16-17, 22-23', 'Col 3:1-4 or 1 Cor 5:6b-8', 'Jn 20:1-9'],
            'Pentecost Sunday' => ['Acts 2:1-11', 'Ps 104:1, 24, 29-30, 31, 34', '1 Cor 12:3b-7, 12-13', 'Jn 20:19-23'],
            'Saints Peter and Paul, Apostles' => ['Acts 12:1-11', 'Ps 34:2-3, 4-5, 6-7, 8-9', '2 Tm 4:6-8, 17-18', 'Mt 16:13-19'],
            'The Assumption of the Blessed Virgin Mary' => ['Rv 11:19a; 12:1-6a, 10ab', 'Ps 45:10, 11, 12, 16', '1 Cor 15:20-27', 'Lk 1:39-56'],
            'All Saints' => ['Rv 7:2-4, 9-14', 'Ps 24:1bc-2, 3-4ab, 5-6', '1 Jn 3:1-3', 'Mt 5:1-12a'],
            'The Immaculate Conception of the Blessed Virgin Mary' => ['Gn 3:9-15, 20', 'Ps 98:1, 2-3ab, 3cd-4', 'Eph 1:3-6, 11-12', 'Lk 1:26-38'],
            'The Nativity of the Lord (Christmas)' => ['Is 52:7-10', 'Ps 98:1, 2-3, 3-4, 5-6', 'Heb 1:1-6', 'Jn 1:1-18'],
        ];
        if (! $celebration || ! isset($map[$celebration])) {
            return null;
        }
        [$first, $psalm, $second, $gospel] = $map[$celebration];

        return ['first_reading' => $first, 'responsorial_psalm' => $psalm, 'second_reading' => $second, 'gospel' => $gospel];
    }
}
