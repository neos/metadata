<?php

declare(strict_types=1);

namespace Neos\MetaData\Tests\Unit\DimensionSpacePointProvider;

use Neos\ContentRepository\Core\Dimension\ConfigurationBasedContentDimensionSource;
use Neos\ContentRepository\Core\Dimension\ContentDimensionSourceInterface;
use Neos\ContentRepository\Core\DimensionSpace\ContentDimensionZookeeper;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\InterDimensionalVariationGraph;
use Neos\Flow\Tests\UnitTestCase;
use Neos\MetaData\DimensionSpacePointProvider\DimensionSpacePointProviderContentRepositoryAdapter;
use Neos\MetaData\Domain\Dto\MetaDataDimensionSpacePoint;

/**
 * The fallback chain determines which value wins when reading metadata, so its order is part of the
 * behaviour rather than an implementation detail.
 */
class DimensionSpacePointProviderContentRepositoryAdapterTest extends UnitTestCase
{
    public function setUp(): void
    {
        if (!interface_exists(ContentDimensionSourceInterface::class)) {
            self::markTestSkipped('neos/contentrepository-core is not installed');
        }
    }

    /**
     * @test
     */
    public function theConfiguredDefaultDimensionSpacePointIsReturned(): void
    {
        $adapter = $this->adapter(
            ['language' => ['values' => ['en' => ['label' => 'English'], 'de' => ['label' => 'German']]]],
            ['language' => 'de']
        );

        self::assertSame(['language' => 'de'], $adapter->getDefaultDimensionSpacePoint()->coordinates);
    }

    /**
     * @test
     */
    public function theChainStartsWithTheDimensionSpacePointItself(): void
    {
        $adapter = $this->adapter(
            ['language' => $this->languageWithGermanSpecialization()],
            ['language' => 'en']
        );

        $chain = $adapter->getDimensionSpacePointChain(MetaDataDimensionSpacePoint::fromCoordinates(['language' => 'de']));

        self::assertSame([['language' => 'de'], ['language' => 'en']], self::coordinates($chain));
    }

    /**
     * @test
     */
    public function aDimensionSpacePointWithoutFallbacksIsItsOwnChain(): void
    {
        $adapter = $this->adapter(
            ['language' => $this->languageWithGermanSpecialization()],
            ['language' => 'en']
        );

        $chain = $adapter->getDimensionSpacePointChain(MetaDataDimensionSpacePoint::fromCoordinates(['language' => 'en']));

        self::assertSame([['language' => 'en']], self::coordinates($chain));
    }

    /**
     * @test
     */
    public function chainsOfSeveralDimensionsAreOrderedByTotalFallbackDistance(): void
    {
        $adapter = $this->adapter(
            [
                'language' => $this->languageWithGermanSpecialization(),
                'country' => [
                    'values' => [
                        'us' => [
                            'label' => 'United States',
                            'specializations' => ['at' => ['label' => 'Austria']],
                        ],
                    ],
                ],
            ],
            ['language' => 'en', 'country' => 'us']
        );

        $chain = $adapter->getDimensionSpacePointChain(
            MetaDataDimensionSpacePoint::fromCoordinates(['language' => 'de', 'country' => 'at'])
        );

        self::assertSame([
            ['language' => 'de', 'country' => 'at'],
            ['language' => 'de', 'country' => 'us'],
            ['language' => 'en', 'country' => 'at'],
            ['language' => 'en', 'country' => 'us'],
        ], self::coordinates($chain), 'the most specific combination must come first, the most generic last');
    }

    /**
     * @test
     */
    public function withoutContentDimensionsTheOnlyDimensionSpacePointIsTheEmptyOne(): void
    {
        $adapter = $this->adapter([], []);

        self::assertSame([], $adapter->getDefaultDimensionSpacePoint()->coordinates);
        self::assertTrue($adapter->isDimensionSpacePointValid(MetaDataDimensionSpacePoint::fromCoordinates([])));
        self::assertFalse($adapter->isDimensionSpacePointValid(MetaDataDimensionSpacePoint::fromCoordinates(['language' => 'de'])));
    }

    /**
     * @test
     */
    public function unknownDimensionValuesAreNotValid(): void
    {
        $adapter = $this->adapter(
            ['language' => $this->languageWithGermanSpecialization()],
            ['language' => 'en']
        );

        self::assertTrue($adapter->isDimensionSpacePointValid(MetaDataDimensionSpacePoint::fromCoordinates(['language' => 'de'])));
        self::assertFalse($adapter->isDimensionSpacePointValid(MetaDataDimensionSpacePoint::fromCoordinates(['language' => 'es'])));
        self::assertFalse($adapter->isDimensionSpacePointValid(MetaDataDimensionSpacePoint::fromCoordinates([])), 'a dimension must not be omitted');
    }

    /**
     * @test
     */
    public function dimensionSpacePointsAreEnumeratedFromTheVariationGraph(): void
    {
        $adapter = $this->adapter(
            [
                'language' => $this->languageWithGermanSpecialization(),
                'country' => [
                    'values' => [
                        'us' => [
                            'label' => 'United States',
                            'specializations' => ['at' => ['label' => 'Austria']],
                        ],
                    ],
                ],
            ],
            ['language' => 'en', 'country' => 'us']
        );

        self::assertEqualsCanonicalizing([
            ['language' => 'en', 'country' => 'us'],
            ['language' => 'de', 'country' => 'us'],
            ['language' => 'en', 'country' => 'at'],
            ['language' => 'de', 'country' => 'at'],
        ], self::coordinates($adapter->getDimensionSpacePoints()));
    }

    /**
     * @test
     */
    public function everyEnumeratedDimensionSpacePointIsValid(): void
    {
        $adapter = $this->adapter(
            ['language' => $this->languageWithGermanSpecialization()],
            ['language' => 'en']
        );

        foreach ($adapter->getDimensionSpacePoints() as $dimensionSpacePoint) {
            self::assertTrue(
                $adapter->isDimensionSpacePointValid($dimensionSpacePoint),
                sprintf('%s was enumerated but is not considered valid', $dimensionSpacePoint),
            );
        }
        self::assertTrue(
            $adapter->getDimensionSpacePoints()->include($adapter->getDefaultDimensionSpacePoint()),
            'the default dimension space point must be among the enumerated ones',
        );
    }

    // -----------------------

    /**
     * @return array<string, mixed>
     */
    private function languageWithGermanSpecialization(): array
    {
        return [
            'values' => [
                'en' => [
                    'label' => 'English',
                    'specializations' => [
                        'de' => ['label' => 'German'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $dimensionConfiguration
     * @param array<string, string> $defaultCoordinates
     */
    private function adapter(array $dimensionConfiguration, array $defaultCoordinates): DimensionSpacePointProviderContentRepositoryAdapter
    {
        $contentDimensionSource = new ConfigurationBasedContentDimensionSource($dimensionConfiguration);
        $variationGraph = new InterDimensionalVariationGraph(
            $contentDimensionSource,
            new ContentDimensionZookeeper($contentDimensionSource),
        );

        return new DimensionSpacePointProviderContentRepositoryAdapter(
            $contentDimensionSource,
            $variationGraph,
            DimensionSpacePoint::fromArray($defaultCoordinates),
        );
    }

    /**
     * @param iterable<MetaDataDimensionSpacePoint> $dimensionSpacePoints
     * @return list<array<string, string>>
     */
    private static function coordinates(iterable $dimensionSpacePoints): array
    {
        $coordinates = [];
        foreach ($dimensionSpacePoints as $dimensionSpacePoint) {
            $coordinates[] = $dimensionSpacePoint->coordinates;
        }
        return $coordinates;
    }
}
