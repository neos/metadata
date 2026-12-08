<?php

declare(strict_types=1);

namespace Neos\MetaData\Tests\Unit\Service;

use Neos\Flow\Tests\UnitTestCase;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Service\AssetService;
use Neos\MetaData\Domain\Dto\MetaDataAssetReference;
use Neos\MetaData\Service\AssetUpdateEmitter;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The emitter is the bridge from a metadata change to the `assetUpdated` signal of Neos.Media. The
 * interesting cases are the ones where it must stay silent: a foreign asset source, an asset that no
 * longer exists and a slot that writes metadata from within the signal.
 */
class AssetUpdateEmitterTest extends UnitTestCase
{
    private AssetService&MockObject $assetService;
    private AssetRepository&MockObject $assetRepository;
    private AssetUpdateEmitter $emitter;
    private MetaDataAssetReference $assetReference;

    public function setUp(): void
    {
        $this->assetService = $this->createMock(AssetService::class);
        $this->assetRepository = $this->createMock(AssetRepository::class);
        $this->emitter = new AssetUpdateEmitter($this->assetService, $this->assetRepository);
        $this->assetReference = MetaDataAssetReference::create('neos', 'some-asset');
    }

    /**
     * @test
     */
    public function emitsAssetUpdatedForALocalAsset(): void
    {
        $asset = $this->createMock(AssetInterface::class);
        $this->assetRepository->method('findByIdentifier')->with('some-asset')->willReturn($asset);
        $this->assetService->expects(self::once())->method('emitAssetUpdated')->with($asset);

        $this->emitter->emitAssetUpdated($this->assetReference);
    }

    /**
     * @test
     */
    public function doesNotEmitForAnAssetOfAnotherSource(): void
    {
        $this->assetRepository->expects(self::never())->method('findByIdentifier');
        $this->assetService->expects(self::never())->method('emitAssetUpdated');

        $this->emitter->emitAssetUpdated(MetaDataAssetReference::create('external', 'some-asset'));
    }

    /**
     * @test
     */
    public function doesNotEmitWhenTheAssetCannotBeResolved(): void
    {
        $this->assetRepository->method('findByIdentifier')->willReturn(null);
        $this->assetService->expects(self::never())->method('emitAssetUpdated');

        $this->emitter->emitAssetUpdated($this->assetReference);
    }

    /**
     * An extractor that still reacts to `assetUpdated` writes metadata from within the signal; that write
     * must not emit the signal again for the same reason.
     *
     * @test
     */
    public function doesNotRecurseWhenASlotWritesMetadata(): void
    {
        $asset = $this->createMock(AssetInterface::class);
        $this->assetRepository->method('findByIdentifier')->willReturn($asset);
        $this->assetService->expects(self::once())
            ->method('emitAssetUpdated')
            ->willReturnCallback(function (): void {
                $this->emitter->emitAssetUpdated($this->assetReference);
            });

        $this->emitter->emitAssetUpdated($this->assetReference);
    }
}
