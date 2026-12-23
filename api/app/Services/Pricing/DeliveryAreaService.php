<?php

namespace App\Services\Pricing;

use App\Exceptions\ServiceAreasUnavailableException;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;
use JsonException;

class DeliveryAreaService
{
    public const SETTING_KEY = 'service_areas';

    /**
     * @return array{status: string, message: ?string, areas: list<array{name: string, coordinates: list<array{0: float, 1: float}>}>}
     */
    public function adminOverview(): array
    {
        try {
            $areas = $this->configuredAreas();
        } catch (ServiceAreasUnavailableException $exception) {
            return [
                'status' => 'invalid',
                'message' => $exception->getMessage(),
                'areas' => [],
            ];
        }

        return [
            'status' => $areas === [] ? 'not_configured' : 'configured',
            'message' => null,
            'areas' => $areas,
        ];
    }

    /**
     * @return list<array{name: string, coordinates: list<array{0: float, 1: float}>}>
     */
    public function configuredAreas(): array
    {
        $storedAreas = Setting::get(self::SETTING_KEY);

        if ($storedAreas === null || trim((string) $storedAreas) === '') {
            return [];
        }

        try {
            $areas = json_decode((string) $storedAreas, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ServiceAreasUnavailableException(
                'Delivery service-area configuration is invalid. Contact support.',
                previous: $exception,
            );
        }

        if (! is_array($areas) || ! array_is_list($areas)) {
            throw new ServiceAreasUnavailableException(
                'Delivery service-area configuration is invalid. Contact support.',
            );
        }

        try {
            return $this->normalizeAreas($areas);
        } catch (ValidationException $exception) {
            throw new ServiceAreasUnavailableException(
                'Delivery service-area configuration is invalid. Contact support.',
                previous: $exception,
            );
        }
    }

    /**
     * @param  array<mixed>  $areas
     * @return list<array{name: string, coordinates: list<array{0: float, 1: float}>}>
     *
     * @throws ValidationException
     */
    public function normalizeAreas(array $areas): array
    {
        $normalized = [];

        foreach ($areas as $index => $area) {
            if (! is_array($area)
                || ! is_string($area['name'] ?? null)
                || trim($area['name']) === ''
                || ! is_array($area['coordinates'] ?? null)
                || ! array_is_list($area['coordinates'])) {
                throw ValidationException::withMessages([
                    "areas.$index" => ['Each service area needs a name and a polygon boundary.'],
                ]);
            }

            $coordinates = [];

            foreach ($area['coordinates'] as $pointIndex => $point) {
                if (! is_array($point)
                    || ! array_is_list($point)
                    || count($point) !== 2
                    || ! is_numeric($point[0] ?? null)
                    || ! is_numeric($point[1] ?? null)) {
                    throw ValidationException::withMessages([
                        "areas.$index.coordinates.$pointIndex" => ['Each polygon point must contain a latitude and longitude.'],
                    ]);
                }

                $latitude = (float) $point[0];
                $longitude = (float) $point[1];

                if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                    throw ValidationException::withMessages([
                        "areas.$index.coordinates.$pointIndex" => ['Polygon points must be valid latitude and longitude values.'],
                    ]);
                }

                $coordinates[] = [$latitude, $longitude];
            }

            if (count($coordinates) > 3 && $coordinates[0] === $coordinates[array_key_last($coordinates)]) {
                array_pop($coordinates);
            }

            $distinctPoints = array_unique(array_map(
                fn (array $point): string => number_format($point[0], 7, '.', '').','.number_format($point[1], 7, '.', ''),
                $coordinates,
            ));

            if (count($distinctPoints) < 3) {
                throw ValidationException::withMessages([
                    "areas.$index.coordinates" => ['A service-area boundary needs at least three distinct points.'],
                ]);
            }

            $twiceArea = 0.0;
            for ($pointIndex = 0, $pointCount = count($coordinates); $pointIndex < $pointCount; $pointIndex++) {
                $nextPoint = ($pointIndex + 1) % $pointCount;
                $twiceArea += $coordinates[$pointIndex][1] * $coordinates[$nextPoint][0]
                    - $coordinates[$nextPoint][1] * $coordinates[$pointIndex][0];
            }

            if (abs($twiceArea) <= 1.0e-12) {
                throw ValidationException::withMessages([
                    "areas.$index.coordinates" => ['The service-area points must enclose a boundary.'],
                ]);
            }

            if ($this->polygonHasSelfIntersection($coordinates)) {
                throw ValidationException::withMessages([
                    "areas.$index.coordinates" => ['The service-area boundary cannot cross itself.'],
                ]);
            }

            $normalized[] = [
                'name' => trim($area['name']),
                'coordinates' => $coordinates,
            ];
        }

        return $normalized;
    }

    public function assertDestinationSupported(float $latitude, float $longitude): void
    {
        $areas = $this->configuredAreas();

        if ($areas === []) {
            throw new ServiceAreasUnavailableException(
                'Delivery service areas have not been configured yet. Please try again later.',
            );
        }

        foreach ($areas as $area) {
            if ($this->polygonContains($area['coordinates'], $latitude, $longitude)) {
                return;
            }
        }

        throw ValidationException::withMessages([
            'dropoff_location' => ["This delivery point is outside Pikit's current service area. Choose another location."],
        ]);
    }

    /**
     * @param  list<array{0: float, 1: float}>  $coordinates
     */
    private function polygonHasSelfIntersection(array $coordinates): bool
    {
        $pointCount = count($coordinates);

        for ($first = 0; $first < $pointCount; $first++) {
            $firstNext = ($first + 1) % $pointCount;

            for ($second = $first + 1; $second < $pointCount; $second++) {
                $secondNext = ($second + 1) % $pointCount;

                if ($firstNext === $second || $secondNext === $first) {
                    continue;
                }

                if ($this->segmentsIntersect(
                    $coordinates[$first],
                    $coordinates[$firstNext],
                    $coordinates[$second],
                    $coordinates[$secondNext],
                )) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array{0: float, 1: float}  $startOne
     * @param  array{0: float, 1: float}  $endOne
     * @param  array{0: float, 1: float}  $startTwo
     * @param  array{0: float, 1: float}  $endTwo
     */
    private function segmentsIntersect(
        array $startOne,
        array $endOne,
        array $startTwo,
        array $endTwo,
    ): bool {
        $orientationOne = $this->orientation($startOne, $endOne, $startTwo);
        $orientationTwo = $this->orientation($startOne, $endOne, $endTwo);
        $orientationThree = $this->orientation($startTwo, $endTwo, $startOne);
        $orientationFour = $this->orientation($startTwo, $endTwo, $endOne);

        if ((($orientationOne > 1.0e-10 && $orientationTwo < -1.0e-10)
                || ($orientationOne < -1.0e-10 && $orientationTwo > 1.0e-10))
            && (($orientationThree > 1.0e-10 && $orientationFour < -1.0e-10)
                || ($orientationThree < -1.0e-10 && $orientationFour > 1.0e-10))) {
            return true;
        }

        return (abs($orientationOne) <= 1.0e-10 && $this->pointOnSegment(
            $startTwo[0], $startTwo[1], $startOne[0], $startOne[1], $endOne[0], $endOne[1],
        ))
            || (abs($orientationTwo) <= 1.0e-10 && $this->pointOnSegment(
                $endTwo[0], $endTwo[1], $startOne[0], $startOne[1], $endOne[0], $endOne[1],
            ))
            || (abs($orientationThree) <= 1.0e-10 && $this->pointOnSegment(
                $startOne[0], $startOne[1], $startTwo[0], $startTwo[1], $endTwo[0], $endTwo[1],
            ))
            || (abs($orientationFour) <= 1.0e-10 && $this->pointOnSegment(
                $endOne[0], $endOne[1], $startTwo[0], $startTwo[1], $endTwo[0], $endTwo[1],
            ));
    }

    /**
     * @param  array{0: float, 1: float}  $start
     * @param  array{0: float, 1: float}  $end
     * @param  array{0: float, 1: float}  $point
     */
    private function orientation(array $start, array $end, array $point): float
    {
        return ($end[1] - $start[1]) * ($point[0] - $start[0])
            - ($end[0] - $start[0]) * ($point[1] - $start[1]);
    }

    /**
     * @param  list<array{0: float, 1: float}>  $coordinates
     */
    private function polygonContains(array $coordinates, float $latitude, float $longitude): bool
    {
        $inside = false;
        $pointCount = count($coordinates);

        for ($current = 0, $previous = $pointCount - 1; $current < $pointCount; $previous = $current++) {
            [$currentLatitude, $currentLongitude] = $coordinates[$current];
            [$previousLatitude, $previousLongitude] = $coordinates[$previous];

            if ($this->pointOnSegment(
                $latitude,
                $longitude,
                $currentLatitude,
                $currentLongitude,
                $previousLatitude,
                $previousLongitude,
            )) {
                return true;
            }

            $crossesLatitude = ($currentLatitude > $latitude) !== ($previousLatitude > $latitude);
            if ($crossesLatitude) {
                $intersectionLongitude = ($previousLongitude - $currentLongitude)
                    * ($latitude - $currentLatitude)
                    / ($previousLatitude - $currentLatitude)
                    + $currentLongitude;

                if ($longitude < $intersectionLongitude) {
                    $inside = ! $inside;
                }
            }
        }

        return $inside;
    }

    private function pointOnSegment(
        float $latitude,
        float $longitude,
        float $startLatitude,
        float $startLongitude,
        float $endLatitude,
        float $endLongitude,
    ): bool {
        $crossProduct = ($longitude - $startLongitude) * ($endLatitude - $startLatitude)
            - ($latitude - $startLatitude) * ($endLongitude - $startLongitude);

        return abs($crossProduct) <= 1.0e-10
            && $latitude >= min($startLatitude, $endLatitude) - 1.0e-10
            && $latitude <= max($startLatitude, $endLatitude) + 1.0e-10
            && $longitude >= min($startLongitude, $endLongitude) - 1.0e-10
            && $longitude <= max($startLongitude, $endLongitude) + 1.0e-10;
    }
}
