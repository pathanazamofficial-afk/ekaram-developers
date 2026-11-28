<?php
declare(strict_types=1);

final class PlotMapLayout
{
    public const WIDTH = 6650;
    public const HEIGHT = 3537;

    public static function statusLabel(string $status, bool $agreementCompleted = false): string
    {
        if ($status === 'recent_agreement' || ($status === 'booked' && $agreementCompleted)) {
            return 'Agreement Completed';
        }
        if ($status === 'booked') {
            return 'Booked';
        }
        if ($status === 'reserved') {
            return 'Booking Pending';
        }
        if ($status === 'blocked') {
            return 'Blocked';
        }

        return PlotStatus::isValid($status) ? PlotStatus::LABELS[$status] : 'Status unavailable';
    }

    public static function colorClass(string $status, bool $agreementCompleted = false): string
    {
        if ($status === 'recent_agreement' || $status === 'sold'
            || ($status === 'booked' && $agreementCompleted)
        ) {
            return 'agreement-completed';
        }

        return PlotStatus::isValid($status) ? $status : 'blocked';
    }

    public static function assign(array $plots, bool $useSourcePlanCandidates = true): array
    {
        $positionsByNumber = $useSourcePlanCandidates ? self::candidatePositions() : [];
        $extractedShapes = $useSourcePlanCandidates ? self::extractedShapes() : [];
        $temporaryIndex = 0;

        foreach ($plots as &$plot) {
            $isMarker = false;
            $geometry = self::decodeGeometry($plot['map_geometry'] ?? null);
            if ($geometry !== null) {
                $points = $geometry['points'];
                $positionState = $geometry['position'];
                $positionSource = 'Saved map geometry';
            } else {
                $plotNumber = trim((string) $plot['plot_number']);
                $positionKey = ctype_digit($plotNumber) ? (string) (int) $plotNumber : $plotNumber;
                if (is_numeric($plot['map_x'] ?? null) && is_numeric($plot['map_y'] ?? null)) {
                    $centerX = (float) $plot['map_x'];
                    $centerY = (float) $plot['map_y'];
                    $positionSource = 'Saved map position — boundary pending';
                } elseif (isset($extractedShapes[$positionKey])) {
                    $points = $extractedShapes[$positionKey];
                    $positionSource = 'Extracted PDF boundary — pending review';
                } elseif (isset($positionsByNumber[$positionKey])) {
                    $centerX = (float) $positionsByNumber[$positionKey]['x'];
                    $centerY = (float) $positionsByNumber[$positionKey]['y'];
                    $positionSource = $positionsByNumber[$positionKey]['source'];
                } else {
                    $column = $temporaryIndex % 10;
                    $row = intdiv($temporaryIndex, 10);
                    $centerX = 5120 + ($column * 145) + 60;
                    $centerY = 110 + ($row * 130) + 30;
                    $temporaryIndex++;
                    $positionSource = 'Temporary placement';
                }

                if ($positionSource !== 'Extracted PDF boundary — pending review') {
                    $radius = 28.0;
                    $centerX = max($radius, min(self::WIDTH - $radius, $centerX));
                    $centerY = max($radius, min(self::HEIGHT - $radius, $centerY));
                    $points = [];
                    for ($index = 0; $index < 12; $index++) {
                        $angle = 2 * M_PI * $index / 12;
                        $points[] = [$centerX + $radius * cos($angle), $centerY + $radius * sin($angle)];
                    }
                    $isMarker = true;
                }
                $positionState = 'pending';
            }

            $bounds = self::bounds($points);
            $plot['map_display'] = [
                'points' => $points,
                'x' => $bounds['x'],
                'y' => $bounds['y'],
                'width' => $bounds['width'],
                'height' => $bounds['height'],
                'position' => $positionState,
                'source' => $positionSource ?? 'Saved map geometry',
                'is_marker' => $isMarker,
            ];
        }
        unset($plot);

        return $plots;
    }

    private static function extractedShapes(): array
    {
        $path = __DIR__ . '/../../data/plot-shapes.json';
        if (!is_file($path)) {
            return [];
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Extracted plot boundaries could not be read.');
        }
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new RuntimeException('Extracted plot boundaries have an invalid structure.');
        }
        $shapes = [];
        foreach ($data as $number => $shape) {
            if (!is_array($shape) || !isset($shape['polygon'], $shape['confidence'])
                || !is_numeric($shape['confidence']) || (float) $shape['confidence'] < 0
                || (float) $shape['confidence'] > 1
            ) {
                throw new RuntimeException('Extracted plot boundary has invalid data.');
            }
            $points = $shape['polygon'];
            if (($shape['coordinate_space'] ?? null) === 'normalized') {
                if (!is_array($points)) {
                    throw new RuntimeException('Normalized plot boundary has invalid data.');
                }
                $points = array_map(static function ($point): array {
                    if (!is_array($point) || count($point) !== 2 || !is_numeric($point[0] ?? null)
                        || !is_numeric($point[1] ?? null) || (float) $point[0] < 0 || (float) $point[0] > 1
                        || (float) $point[1] < 0 || (float) $point[1] > 1
                    ) {
                        throw new RuntimeException('Normalized plot boundary point is invalid.');
                    }
                    return [(float) $point[0] * 5000, (float) $point[1] * 3537];
                }, $points);
            } elseif (isset($shape['coordinate_space'])) {
                throw new RuntimeException('Unsupported plot boundary coordinate space.');
            }
            $geometry = self::decodeGeometry(json_encode([
                'position' => 'pending',
                'points' => $points,
            ], JSON_THROW_ON_ERROR));
            if ($geometry === null) {
                throw new RuntimeException('Extracted plot boundary has invalid geometry.');
            }
            $shapes[(string) $number] = $geometry['points'];
        }
        return $shapes;
    }

    public static function rectangle(float $centerX, float $centerY, float $width, float $height): array
    {
        $left = $centerX - ($width / 2);
        $top = $centerY - ($height / 2);
        return [
            [$left, $top],
            [$left + $width, $top],
            [$left + $width, $top + $height],
            [$left, $top + $height],
        ];
    }

    public static function bounds(array $points): array
    {
        $xValues = array_column($points, 0);
        $yValues = array_column($points, 1);
        $left = min($xValues);
        $top = min($yValues);
        $right = max($xValues);
        $bottom = max($yValues);

        return [
            'x' => ($left + $right) / 2,
            'y' => ($top + $bottom) / 2,
            'width' => $right - $left,
            'height' => $bottom - $top,
        ];
    }

    private static function candidatePositions(): array
    {
        $path = __DIR__ . '/../data/quantum-city-layout-draft.json';
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('The local map candidate data could not be read.');
        }
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!isset($data['positions']) || !is_array($data['positions'])) {
            throw new RuntimeException('The local map candidate data has an invalid structure.');
        }

        $positions = [];
        foreach ($data['positions'] as $candidate) {
            if (!isset($candidate['plot'], $candidate['x'], $candidate['y'])
                || !is_numeric($candidate['x'])
                || !is_numeric($candidate['y'])
            ) {
                continue;
            }
            $number = trim((string) $candidate['plot']);
            $key = ctype_digit($number) ? (string) (int) $number : $number;
            $positions[$key] = [
                'x' => (float) $candidate['x'],
                'y' => (float) $candidate['y'],
                'source' => ($candidate['source'] ?? '') === 'provided-crop-estimate'
                    ? 'Provided crop estimate'
                    : 'Approximate source-plan position',
            ];
        }

        return $positions;
    }

    private static function decodeGeometry(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new RuntimeException('Stored plot map geometry must be JSON text.');
        }

        $geometry = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
        $points = $geometry['points'] ?? null;
        $position = $geometry['position'] ?? null;
        if (!is_array($points) || count($points) < 3 || count($points) > 12
            || !in_array($position, ['pending', 'verified'], true)
        ) {
            throw new RuntimeException('Stored plot map geometry has an invalid structure.');
        }
        foreach ($points as $point) {
            if (!is_array($point) || count($point) !== 2
                || !is_numeric($point[0]) || !is_numeric($point[1])
                || (float) $point[0] < 0 || (float) $point[0] > self::WIDTH
                || (float) $point[1] < 0 || (float) $point[1] > self::HEIGHT
            ) {
                throw new RuntimeException('Stored plot map geometry contains invalid coordinates.');
            }
        }

        return [
            'points' => array_map(
                static fn(array $point): array => [(float) $point[0], (float) $point[1]],
                $points
            ),
            'position' => $position,
        ];
    }

}
