<?php
declare(strict_types=1);

namespace Neos\MetaData\DimensionSpacePointProvider;

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\InterDimensionalVariationGraph;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;

/**
 * Builds the dimension space point provider from the configured content repository.
 */
final class DimensionSpacePointProviderFactory
{
    public function __construct(
        private readonly ContentRepositoryRegistry $contentRepositoryRegistry,
    ) {
    }

    public function create(string $contentRepositoryId = 'default'): DimensionSpacePointProviderContentRepositoryAdapter
    {
        $contentRepository = $this->contentRepositoryRegistry->get($this->resolveContentRepositoryId($contentRepositoryId));
        $variationGraph = $contentRepository->getVariationGraph();

        return new DimensionSpacePointProviderContentRepositoryAdapter(
            $contentRepository->getContentDimensionSource(),
            $variationGraph,
            $this->firstRootGeneralization($variationGraph),
        );
    }

    private function resolveContentRepositoryId(string $contentRepositoryId): ContentRepositoryId
    {
        $configuredContentRepositoryId = $contentRepositoryId !== ''
            ? ContentRepositoryId::fromString($contentRepositoryId)
            : null;

        foreach ($this->contentRepositoryRegistry->getContentRepositoryIds() as $contentRepositoryId) {
            if ($configuredContentRepositoryId === null || $contentRepositoryId->equals($configuredContentRepositoryId)) {
                return $contentRepositoryId;
            }
        }

        if ($configuredContentRepositoryId !== null) {
            return $configuredContentRepositoryId;
        }

        throw new \RuntimeException(
            'No content repository is configured for content dimension aware metadata.',
            1796737489
        );
    }

    private function firstRootGeneralization(InterDimensionalVariationGraph $variationGraph): DimensionSpacePoint
    {
        return array_values($variationGraph->getRootGeneralizations())[0];
    }
}
