<?php
declare(strict_types=1);

/** Lokalizált formázás: dátum, szám, százalék, pénznem. */
final class Format
{
    public function __construct(private string $lang)
    {
    }

    /** hu: 2026.12.21. 14:30 — en: 21 Dec 2026 14:30 (nemzetközi, 24 órás) */
    public function dateTime(?string $value): string
    {
        if (!$value) {
            return '—';
        }
        $dt = new DateTimeImmutable($value);
        return $this->lang === 'hu'
            ? $dt->format('Y.m.d. H:i')
            : $dt->format('j M Y H:i');
    }

    public function date(?string $value): string
    {
        if (!$value) {
            return '—';
        }
        $dt = new DateTimeImmutable($value);
        return $this->lang === 'hu'
            ? $dt->format('Y.m.d.')
            : $dt->format('j M Y');
    }

    /** hu: 1 234,5 — en: 1,234.5 */
    public function number(float|int $value, int $decimals = 0): string
    {
        return $this->lang === 'hu'
            ? number_format((float)$value, $decimals, ',', ' ')
            : number_format((float)$value, $decimals, '.', ',');
    }

    public function percent(float $value, int $decimals = 1): string
    {
        return $this->number($value, $decimals) . '%';
    }
}
