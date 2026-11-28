<?php
declare(strict_types=1);

final class PlotCalibrationService
{
    public const SHAPES = __DIR__ . '/../../data/plot-shapes.json';
    public const REVIEW = __DIR__ . '/../../data/plot-calibration.json';
    public const REPORT = __DIR__ . '/../../data/plot-extraction-report.json';

    public static function loadState(): array
    {
        $lock = fopen(dirname(self::SHAPES) . '/.plot-calibration.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_SH)) {
            if ($lock !== false) {
                fclose($lock);
            }
            throw new RuntimeException('Unable to lock plot calibration files for reading.');
        }
        try {
            return ['candidates' => self::loadCandidates(), 'revision' => self::revision()];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function revision(): string
    {
        return hash('sha256', self::readOptional(self::SHAPES) . "\0" . self::readOptional(self::REVIEW));
    }

    public static function loadCandidates(): array
    {
        $review = self::readOptional(self::REVIEW);
        $source = $review !== '' ? $review : self::readOptional(self::REPORT);
        if ($source === '') {
            return [];
        }
        $data = json_decode($source, true, 512, JSON_THROW_ON_ERROR);
        if (!isset($data['candidates']) || !is_array($data['candidates'])) {
            throw new RuntimeException('Plot calibration data is invalid.');
        }
        return $data['candidates'];
    }

    public static function validate(array $candidates, array $numbers): array
    {
        if (count($candidates) > 500) {
            throw new InvalidArgumentException('Too many map regions.');
        }
        $allowed = array_fill_keys($numbers, true);
        $counts = [];
        $validated = [];
        foreach ($candidates as $candidate) {
            if (!is_array($candidate) || !isset($candidate['number'], $candidate['polygon'], $candidate['confidence'])
                || !is_string($candidate['number'])
                || ($candidate['number'] !== '' && !preg_match('/^\d{1,8}$/D', $candidate['number']))
                || !is_array($candidate['polygon'])
                || count($candidate['polygon']) < 3 || count($candidate['polygon']) > 12
                || !is_numeric($candidate['confidence']) || (float) $candidate['confidence'] < 0
                || (float) $candidate['confidence'] > 1
            ) {
                throw new InvalidArgumentException('A map region has invalid data.');
            }
            $points = [];
            foreach ($candidate['polygon'] as $point) {
                if (!is_array($point) || count($point) !== 2 || !isset($point[0], $point[1])
                    || !is_numeric($point[0]) || !is_numeric($point[1])
                    || !is_finite((float) $point[0]) || !is_finite((float) $point[1])
                    || (float) $point[0] < 0 || (float) $point[0] > 5000
                    || (float) $point[1] < 0 || (float) $point[1] > 3537
                ) {
                    throw new InvalidArgumentException('A boundary point is outside the reference image.');
                }
                $points[] = [(float) $point[0], (float) $point[1]];
            }
            $area = 0.0;
            foreach ($points as $index => $point) {
                $next = $points[($index + 1) % count($points)];
                $area += $point[0] * $next[1] - $next[0] * $point[1];
            }
            if (abs($area) < 2) {
                throw new InvalidArgumentException('A boundary must enclose a non-zero area.');
            }
            if (self::hasCrossingEdges($points)) {
                throw new InvalidArgumentException('A boundary must not cross itself.');
            }
            $number = $candidate['number'];
            if ($number !== '') {
                $counts[$number] = ($counts[$number] ?? 0) + 1;
            }
            $bounds = PlotMapLayout::bounds($points);
            $validated[] = [
                'number' => $number,
                'polygon' => $points,
                'centroid' => [$bounds['x'], $bounds['y']],
                'confidence' => (float) $candidate['confidence'],
            ];
        }
        $shapes = [];
        foreach ($validated as $candidate) {
            $number = $candidate['number'];
            if (isset($allowed[$number]) && $counts[$number] === 1) {
                $shapes[$number] = [
                    'polygon' => array_map(static fn(array $point): array => [$point[0] / 5000, $point[1] / 3537], $candidate['polygon']),
                    'centroid' => [$candidate['centroid'][0] / 5000, $candidate['centroid'][1] / 3537],
                    'confidence' => $candidate['confidence'],
                    'coordinate_space' => 'normalized',
                ];
            }
        }
        return ['candidates' => $validated, 'shapes' => $shapes];
    }

    private static function hasCrossingEdges(array $points): bool
    {
        $count = count($points);
        $cross = static fn(array $a, array $b, array $c): float =>
            ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);
        $onSegment = static fn(array $a, array $b, array $p): bool =>
            $p[0] >= min($a[0], $b[0]) && $p[0] <= max($a[0], $b[0])
            && $p[1] >= min($a[1], $b[1]) && $p[1] <= max($a[1], $b[1]);
        for ($i = 0; $i < $count; $i++) {
            $a = $points[$i];
            $b = $points[($i + 1) % $count];
            if ($a === $b) {
                return true;
            }
            for ($j = $i + 1; $j < $count; $j++) {
                if ($j === $i + 1 || ($i === 0 && $j === $count - 1)) {
                    continue;
                }
                $c = $points[$j];
                $d = $points[($j + 1) % $count];
                $abC = $cross($a, $b, $c);
                $abD = $cross($a, $b, $d);
                $cdA = $cross($c, $d, $a);
                $cdB = $cross($c, $d, $b);
                if (((($abC > 0 && $abD < 0) || ($abC < 0 && $abD > 0))
                    && (($cdA > 0 && $cdB < 0) || ($cdA < 0 && $cdB > 0)))
                    || ($abC == 0.0 && $onSegment($a, $b, $c))
                    || ($abD == 0.0 && $onSegment($a, $b, $d))
                    || ($cdA == 0.0 && $onSegment($c, $d, $a))
                    || ($cdB == 0.0 && $onSegment($c, $d, $b))
                ) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function readOptional(string $path): string
    {
        if (!is_file($path)) {
            return '';
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Plot calibration file could not be read.');
        }
        return $contents;
    }
}
