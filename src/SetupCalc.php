<?php
declare(strict_types=1);

/**
 * Beállítási segéd — saját, átlátható T1 (első lövés) számítási logika.
 *
 * Koncepció-ihlet: AICraft Studio (MIT, github.com/aicraft-industrial/
 * aicraft-injection-molding-studio) — kanónikus hibakódok, beállítási lap,
 * helyi mentés. Kódot és számítási motort NEM vettünk át: az ő motorjuk
 * zárt külső API, itt minden képlet saját és dokumentált.
 *
 * Minden eredmény tájékoztató jellegű kiindulási érték (T1), nem helyettesíti
 * a szerszámpróbát és a gépgyártói ajánlást.
 */
final class SetupCalc
{
    /**
     * Anyagkatalógus (tipikus feldolgozási értékek, saját összeállítás).
     * melt/mold: ajánlott tartomány °C; density: szilárd g/cm³;
     * meltDensity: olvadék g/cm³ (közelítés); shrink: zsugorodás %;
     * alpha: hődiffúzió mm²/s; cavityPressure: becsült üregnyomás MPa;
     * eject: kidobási hőmérséklet °C.
     */
    public const MATERIALS = [
        'ABS'   => ['melt' => [220, 260], 'mold' => [40, 80],   'density' => 1.05, 'meltDensity' => 0.95, 'shrink' => 0.5, 'alpha' => 0.080, 'cavityPressure' => 35, 'eject' => 90],
        'PP'    => ['melt' => [200, 280], 'mold' => [20, 60],   'density' => 0.90, 'meltDensity' => 0.75, 'shrink' => 1.5, 'alpha' => 0.070, 'cavityPressure' => 25, 'eject' => 80],
        'PE-HD' => ['melt' => [200, 280], 'mold' => [20, 60],   'density' => 0.95, 'meltDensity' => 0.78, 'shrink' => 2.0, 'alpha' => 0.130, 'cavityPressure' => 25, 'eject' => 80],
        'PS'    => ['melt' => [200, 280], 'mold' => [20, 60],   'density' => 1.05, 'meltDensity' => 0.95, 'shrink' => 0.4, 'alpha' => 0.080, 'cavityPressure' => 30, 'eject' => 85],
        'PA6'   => ['melt' => [240, 280], 'mold' => [60, 100],  'density' => 1.14, 'meltDensity' => 1.02, 'shrink' => 1.2, 'alpha' => 0.090, 'cavityPressure' => 40, 'eject' => 120],
        'PA66'  => ['melt' => [260, 300], 'mold' => [60, 110],  'density' => 1.15, 'meltDensity' => 1.03, 'shrink' => 1.4, 'alpha' => 0.090, 'cavityPressure' => 45, 'eject' => 140],
        'PC'    => ['melt' => [280, 320], 'mold' => [80, 120],  'density' => 1.20, 'meltDensity' => 1.08, 'shrink' => 0.6, 'alpha' => 0.110, 'cavityPressure' => 50, 'eject' => 130],
        'POM'   => ['melt' => [190, 230], 'mold' => [60, 100],  'density' => 1.41, 'meltDensity' => 1.25, 'shrink' => 2.0, 'alpha' => 0.100, 'cavityPressure' => 40, 'eject' => 110],
    ];

    /** Kanónikus hibakódok (nyelvfüggetlen azonosítók, honosított felirattal). */
    public const DEFECTS = [
        'SHORTSHOT', 'FLASH', 'SHRINKAGE', 'SINKMARK', 'AIRTRAP', 'WELDLINE',
        'BURN', 'WARPING', 'JETTING', 'GATEMARK', 'SILVERSTREAK', 'DIMENSION',
    ];

    public const SEVERITIES = ['low', 'medium', 'high'];

    /** Mintapélda (saját számok): ABS szenzorfedél. */
    public const SAMPLE = [
        'material' => 'ABS', 'shot_weight' => 44.0, 'part_weight' => 0.0,
        'cavities' => 1, 'runner_weight' => 0.0, 'wall' => 1.8,
        'flow_length' => 165.0, 'screw' => 36.0, 'clamp' => 140.0,
        'projected_area' => 260.0, 'defect' => 'AIRTRAP', 'severity' => 'medium',
    ];

    /**
     * T1 számítás. Bemenetek validált számok; hibás bemenetnél
     * ['errors' => [kulcsok]] tér vissza.
     *
     * Képletek:
     * - lövéstömeg = megadott, vagy darabtömeg × fészekszám + csatorna
     * - lövéstérfogat V = m / olvadéksűrűség  [cm³]
     * - csiga-keresztmetszet A = π·(d/10)²/4  [cm², d mm-ben]
     * - adagolási út s = V/A·10  [mm]
     * - párna = clamp(0,08·s; 3; 8) mm; adagolási pozíció = s + párna
     * - V/P átkapcsolás a lövés 95%-ánál: pozíció = párna + 0,05·s
     * - töltési idő közelítés a folyáshossz/falvastagság arányból:
     *   t = clamp((L/w)/120; 0,4; 4) s; csigasebesség = 0,95·s/t
     * - hűtési idő (egydimenziós hővezetés, sík fal):
     *   t = w²/(π²·α) · ln( 8/π² · (Tolv−Tsz)/(Tkid−Tsz) )
     * - utónyomási idő közelítés: clamp(1,5·w; 2; 15) s
     * - szükséges záróerő: F[t] = p[MPa]·A[cm²]·100/9807 · 1,15 biztonsági
     * - ciklusidő = töltés + utónyomás + hűtés + 6 s gépmozgás
     */
    public static function calculate(array $in): array
    {
        $material = (string)($in['material'] ?? '');
        if (!isset(self::MATERIALS[$material])) {
            return ['errors' => ['setup.error.material']];
        }
        $mat = self::MATERIALS[$material];

        $shotWeight = (float)($in['shot_weight'] ?? 0);
        if ($shotWeight <= 0) {
            $shotWeight = (float)($in['part_weight'] ?? 0) * max(1, (int)($in['cavities'] ?? 1))
                + (float)($in['runner_weight'] ?? 0);
        }
        $wall = (float)($in['wall'] ?? 0);
        $flow = (float)($in['flow_length'] ?? 0);
        $screw = (float)($in['screw'] ?? 0);
        $clamp = (float)($in['clamp'] ?? 0);
        $area = (float)($in['projected_area'] ?? 0);

        $errors = [];
        if ($shotWeight <= 0) {
            $errors[] = 'setup.error.shot_weight';
        }
        if ($wall <= 0 || $wall > 20) {
            $errors[] = 'setup.error.wall';
        }
        if ($flow <= 0) {
            $errors[] = 'setup.error.flow_length';
        }
        if ($screw <= 0 || $screw > 200) {
            $errors[] = 'setup.error.screw';
        }
        if ($clamp <= 0) {
            $errors[] = 'setup.error.clamp';
        }
        if ($errors) {
            return ['errors' => $errors];
        }

        $volume = $shotWeight / $mat['meltDensity'];
        $screwArea = M_PI * ($screw / 10) ** 2 / 4;
        $stroke = $volume / $screwArea * 10;
        $cushion = max(3.0, min(8.0, 0.08 * $stroke));
        $dosePosition = $stroke + $cushion;
        $vpPosition = $cushion + 0.05 * $stroke;

        $flowRatio = $flow / $wall;
        $fillTime = max(0.4, min(4.0, $flowRatio / 120));
        $screwSpeed = 0.95 * $stroke / $fillTime;

        $meltMid = ($mat['melt'][0] + $mat['melt'][1]) / 2;
        $moldMid = ($mat['mold'][0] + $mat['mold'][1]) / 2;
        $temps = [
            'nozzle' => $meltMid,
            'front' => $meltMid - 5,
            'middle' => $meltMid - 15,
            'rear' => $meltMid - 30,
            'feed' => 40,
            'mold' => $moldMid,
        ];

        $cooling = ($wall ** 2 / (M_PI ** 2 * $mat['alpha']))
            * log(8 / M_PI ** 2 * ($meltMid - $moldMid) / max(1.0, $mat['eject'] - $moldMid));
        $cooling = max(1.0, $cooling);
        $packTime = max(2.0, min(15.0, 1.5 * $wall));
        $cycle = $fillTime + $packTime + $cooling + 6.0;

        $requiredClamp = null;
        $utilization = null;
        if ($area > 0) {
            $requiredClamp = $mat['cavityPressure'] * $area * 100 / 9807 * 1.15;
            $utilization = $requiredClamp / $clamp * 100;
        }

        // Ablak-stabilitás: egyszerű pontozás folyásarány, záróerő és
        // adagolási út / csigaátmérő arány alapján.
        $score = 0;
        if ($flowRatio > 150) {
            $score += 2;
        } elseif ($flowRatio > 100) {
            $score += 1;
        }
        if ($utilization !== null) {
            if ($utilization > 90) {
                $score += 2;
            } elseif ($utilization > 80) {
                $score += 1;
            }
        }
        $strokeRatio = $stroke / $screw;
        if ($strokeRatio < 0.5 || $strokeRatio > 4) {
            $score += 2;
        } elseif ($strokeRatio < 0.8 || $strokeRatio > 3) {
            $score += 1;
        }
        $window = $score >= 3 ? 'narrow' : ($score >= 1 ? 'medium' : 'wide');

        $warnings = [];
        if ($utilization !== null && $utilization > 90) {
            $warnings[] = 'setup.warn.clamp_tight';
        }
        if ($utilization !== null && $utilization < 30) {
            $warnings[] = 'setup.warn.clamp_oversized';
        }
        if ($strokeRatio > 4) {
            $warnings[] = 'setup.warn.stroke_long';
        }
        if ($strokeRatio < 0.5) {
            $warnings[] = 'setup.warn.stroke_short';
        }
        if ($flowRatio > 150) {
            $warnings[] = 'setup.warn.flow_ratio';
        }

        return [
            'errors' => [],
            'material' => $material,
            'mat' => $mat,
            'shot_weight' => $shotWeight,
            'volume' => $volume,
            'stroke' => $stroke,
            'cushion' => $cushion,
            'dose_position' => $dosePosition,
            'vp_position' => $vpPosition,
            'flow_ratio' => $flowRatio,
            'fill_time' => $fillTime,
            'screw_speed' => $screwSpeed,
            'speed_profile' => [0.4 * $screwSpeed, $screwSpeed, 0.6 * $screwSpeed],
            'temps' => $temps,
            'cooling' => $cooling,
            'pack_time' => $packTime,
            'cycle' => $cycle,
            'required_clamp' => $requiredClamp,
            'utilization' => $utilization,
            'window' => $window,
            'warnings' => $warnings,
        ];
    }

    /**
     * Biztonságos eszkaláció: magas záróerő-kihasználtság mellett súlyos
     * sorja/levegőbezáródás esetén nem paraméterállítást javaslunk, hanem
     * megállást és szerszám/gép ellenőrzést.
     */
    public static function needsEscalation(?float $utilization, string $defect, string $severity): bool
    {
        return $utilization !== null
            && $utilization >= 85
            && $severity === 'high'
            && in_array($defect, ['FLASH', 'AIRTRAP'], true);
    }
}
