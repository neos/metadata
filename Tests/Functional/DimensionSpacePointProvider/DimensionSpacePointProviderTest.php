<?php

declare(strict_types=1);

namespace Neos\MetaData\Tests\Functional\DimensionSpacePointProvider;

use Neos\Flow\Tests\FunctionalTestCase;
use Neos\MetaData\DimensionSpacePointProvider\DimensionSpacePointProvider;
use Neos\MetaData\DimensionSpacePointProvider\DimensionSpacePointProviderContentRepositoryAdapter;

/**
 * Ensures that the provider selected through Objects.yaml can actually be built. This is what the unit
 * tests of the adapter cannot cover.
 */
class DimensionSpacePointProviderTest extends FunctionalTestCase
{
    /**
     * @test
     */
    public function theProviderCanBeResolvedFromTheObjectManager(): void
    {
        $provider = self::$bootstrap->getObjectManager()->get(DimensionSpacePointProvider::class);

        self::assertInstanceOf(DimensionSpacePointProviderContentRepositoryAdapter::class, $provider);
        self::assertGreaterThanOrEqual(1, iterator_count($provider->getDimensionSpacePoints()));
    }
}
