<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Collection;
use UnexpectedValueException;

class ImportShiftHandoff
{
    public static function bounds(string $date, string $time): array
    {
        [$from, $until] = explode('–', $time);
        $day = Time::parse($date, RosterRules::ZONE);
        $format = 'Y-m-d';
        return [
            $day->format($format).'T'.$from,
            ($from < $until ? $day : $day->addDay())->format($format).'T'.$until,
        ];
    }

    public static function check(string $cell, array $parts, array $bounds, Collection $staff): array
    {
        $parts = array_values($parts);
        foreach ($parts as $part) {
            if (! $staff->has($part['person'])) {
                throw new UnexpectedValueException($cell.' – válassz aktív munkatársat a jelenlegi osztályról.');
            }
            $from = self::parse($part['from'], $cell);
            $until = self::parse($part['until'], $cell);
            if ($part['from'] < $bounds[0] || $part['until'] > $bounds[1] || $from >= $until) {
                throw new UnexpectedValueException($cell.' – az idősávok kezdete és vége legyen a műszakon belül, időrendben.');
            }
        }
        usort($parts, fn ($left, $right) => [$left['from'], $left['until']] <=> [$right['from'], $right['until']]);

        $messages = [];
        $cursor = $bounds[0];
        $display = fn ($value) => self::parse($value, $cell)->format('m.d. H:i');
        foreach ($parts as $index => $part) {
            if ($part['from'] > $cursor) {
                $label = $index === 0 ? 'Fedezetlen műszakkezdés' : 'Rés a váltásnál';
                $messages[] = $label.': '.$display($cursor).'–'.$display($part['from']).'.';
            } elseif ($part['from'] < $cursor) {
                $messages[] = 'Átfedés a váltásnál: '.$display($part['from']).'–'.$display(min($cursor, $part['until'])).'.';
            }
            $cursor = max($cursor, $part['until']);
        }
        if ($cursor < $bounds[1]) {
            $messages[] = 'Fedezetlen műszakvég: '.$display($cursor).'–'.$display($bounds[1]).'.';
        }

        return [$parts, $messages];
    }

    private static function parse(string $value, string $cell): Time
    {
        $time = Time::parse($value, RosterRules::ZONE);
        $format = 'Y-m-d\TH:i';
        if ($time->format($format) !== $value || $time->addRealHour()->format($format) === $value
            || $time->subRealHour()->format($format) === $value) {
            throw new UnexpectedValueException($cell.' – az időpont óraátállítás miatt nem egyértelmű.');
        }
        return $time;
    }
}
