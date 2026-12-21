<?php
declare(strict_types=1);

/**
 * Lokalizált formázás: dátum, szám, százalék.
 *
 * Új nyelv felvételekor ide egy sor kerül a nyelv formátumaival
 * (dátum, ezres- és tizedeselválasztó) — ez az egyetlen kódbeli
 * érintési pont a lang/<nyelv>/ fájlok mellett.
 */
final class Format
{
    /** Nyelvenkénti formátumok: [dátum+idő, dátum, tizedesjel, ezresjel] */
    private const FORMATS = [
        'hu' => ['Y.m.d. H:i', 'Y.m.d.', ',', ' '],
        'en' => ['j M Y H:i', 'j M Y', '.', ','],
        'de' => ['d.m.Y H:i', 'd.m.Y', ',', '.'],
        // Koreai rövid alak: 2026. 12. 21. 14:30 (24 órás), szám 1,234.56
        'ko' => ['Y. m. d. H:i', 'Y. m. d.', '.', ','],
    ];

    public function __construct(private string $lang)
    {
    }

    /** hu: 2026.12.21. 14:30 — en: 21 Dec 2026 14:30 — de: 21.12.2026 14:30 — ko: 2026. 12. 21. 14:30 (24 órás) */
    public function dateTime(?string $value): string
    {
        if (!$value) {
            return '—';
        }
        return (new DateTimeImmutable($value))->format($this->formats()[0]);
    }

    public function date(?string $value): string
    {
        if (!$value) {
            return '—';
        }
        return (new DateTimeImmutable($value))->format($this->formats()[1]);
    }

    /** hu: 1 234,5 — en/ko: 1,234.5 — de: 1.234,5 */
    public function number(float|int $value, int $decimals = 0): string
    {
        [, , $decimal, $thousands] = $this->formats();
        return number_format((float)$value, $decimals, $decimal, $thousands);
    }

    /** Pénzösszeg euróban: hu/de 1.234,56 € — en €1,234.56 */
    public function money(float|int $value): string
    {
        $amount = $this->number((float)$value, 2);
        return $this->lang === 'en' ? '€' . $amount : $amount . ' €';
    }

    public function percent(float $value, int $decimals = 1): string
    {
        // Németül a százalékjel elé szóköz kerül: 78,5 %
        return $this->number($value, $decimals) . ($this->lang === 'de' ? ' %' : '%');
    }

    /** @return array{string,string,string,string} */
    private function formats(): array
    {
        return self::FORMATS[$this->lang] ?? self::FORMATS['en'];
    }
}
