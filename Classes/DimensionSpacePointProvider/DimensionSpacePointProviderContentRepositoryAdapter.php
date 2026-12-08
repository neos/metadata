<?php
declare(strict_types=1);

namespace Neos\MetaData\DimensionSpacePointProvider;

use Neos\ContentRepository\Core\Dimension\ContentDimension;
use Neos\ContentRepository\Core\Dimension\ContentDimensionSourceInterface;
use Neos\ContentRepository\Core\Dimension\ContentDimensionValue;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\InterDimensionalVariationGraph;
use Neos\MetaData\Domain\Dto\MetaDataDimensionSpacePoint;
use Neos\MetaData\Domain\Dto\MetaDataDimensionSpacePoints;

/**
 * Dimension space point provider for the Neos 9 content repository.
 */
final class DimensionSpacePointProviderContentRepositoryAdapter implements DimensionSpacePointProvider
{
    /**
     * @var array<string, array{
     *     default?: string,
     *     presets?: array<string, array{
     *         values?: list<string>
     *     }>
     * }>|null
     */
    private ?array $allPresets = null;

    public function __construct(
        private readonly ContentDimensionSourceInterface $contentDimensionSource,
        private readonly InterDimensionalVariationGraph $variationGraph,
        private readonly DimensionSpacePoint $defaultDimensionSpacePoint,
    ) {
    }

    public function getDimensionSpacePoints(): MetaDataDimensionSpacePoints
    {
        $dimensionSpacePoints = [];
        foreach ($this->variationGraph->getDimensionSpacePoints() as $dimensionSpacePoint) {
            $dimensionSpacePoints[] = MetaDataDimensionSpacePoint::fromCoordinates($dimensionSpacePoint->coordinates);
        }
        return MetaDataDimensionSpacePoints::create(...$dimensionSpacePoints);
    }

    public function getDefaultDimensionSpacePoint(): MetaDataDimensionSpacePoint
    {
        return MetaDataDimensionSpacePoint::fromCoordinates($this->defaultDimensionSpacePoint->coordinates);
    }

    public function getDimensionSpacePointChain(?MetaDataDimensionSpacePoint $dimensionSpacePoint = null): MetaDataDimensionSpacePoints
    {
        if ($dimensionSpacePoint === null) {
            $dimensionSpacePoint = $this->getDefaultDimensionSpacePoint();
        }

        if ($dimensionSpacePoint->coordinates === []) {
            return MetaDataDimensionSpacePoints::create($dimensionSpacePoint);
        }

        // For each coordinate, resolve the ordered fallback chain from the matching preset
        $perDimensionChains = [];
        foreach ($dimensionSpacePoint->coordinates as $dimensionName => $primaryValue) {
            $chain = [$primaryValue]; // safe default: just the value itself
            foreach ($this->getAllPresets()[$dimensionName]['presets'] ?? [] as $preset) {
                $values = $preset['values'] ?? null;
                if ($values !== null && $values[0] === $primaryValue) {
                    $chain = $values;
                    break;
                }
            }
            $perDimensionChains[$dimensionName] = $chain;
        }

        // Build Cartesian product of all per-dimension chains, tracking fallback distance per combo
        $combos = [['coords' => [], 'distance' => 0]];
        foreach ($perDimensionChains as $dimensionName => $chain) {
            $expanded = [];
            foreach ($combos as $combo) {
                foreach ($chain as $index => $value) {
                    $expanded[] = [
                        'coords' => array_merge($combo['coords'], [$dimensionName => $value]),
                        'distance' => $combo['distance'] + $index,
                    ];
                }
            }
            $combos = $expanded;
        }

        // Sort by total fallback distance: most specific (0) first
        usort($combos, static fn ($a, $b) => $a['distance'] <=> $b['distance']);

        $spacePoints = array_map(
            static fn ($combo) => MetaDataDimensionSpacePoint::fromCoordinates($combo['coords']),
            $combos
        );

        return MetaDataDimensionSpacePoints::create(...$spacePoints);
    }

    public function isDimensionSpacePointValid(MetaDataDimensionSpacePoint $dimensionSpacePoint): bool
    {
        return $this->variationGraph->getDimensionSpacePoints()->contains(
            DimensionSpacePoint::fromArray($dimensionSpacePoint->coordinates)
        );
    }

    /**
     * @return array<string, array{
     *     default?: string,
     *     presets?: array<string, array{
     *         values?: list<string>
     *     }>
     * }>
     */
    protected function getAllPresets(): array
    {
        if ($this->allPresets === null) {
            $presets = [];
            foreach ($this->contentDimensionSource->getContentDimensionsOrderedByPriority() as $dimensionName => $dimension) {
                $dimensionLabel = $dimension->getConfigurationValue('label');
                $presets[$dimensionName] = [
                    'label' => is_string($dimensionLabel) ? $dimensionLabel : $dimensionName,
                    'presets' => [],
                ];
                foreach ($dimension->values as $dimensionValue) {
                    $valueLabel = $dimensionValue->getConfigurationValue('label');
                    $presets[$dimensionName]['presets'][$dimensionValue->value] = [
                        'values' => $this->dimensionValueChain($dimension, $dimensionValue),
                        'label' => is_string($valueLabel) ? $valueLabel : $dimensionValue->value,
                    ];
                }
            }
            $this->allPresets = $presets;
        }

        return $this->allPresets;
    }

    /**
     * @return list<string>
     */
    private function dimensionValueChain(ContentDimension $dimension, ContentDimensionValue $dimensionValue): array
    {
        $chain = [$dimensionValue->value];
        while (($generalization = $dimension->getGeneralization($dimensionValue)) !== null) {
            $dimensionValue = $generalization;
            $chain[] = $dimensionValue->value;
        }
        return $chain;
    }
}
