<?php

declare(strict_types=1);

namespace Neos\MetaData\Service;

use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Service\AssetService;
use Neos\MetaData\Domain\Dto\MetaDataAssetReference;

/**
 * Turns a metadata change into the `assetUpdated` signal of Neos.Media, so that listeners which react to
 * asset changes, like the content cache flusher, also see metadata updates.
 */
#[Flow\Scope('singleton')]
class AssetUpdateEmitter
{
    /**
     * Metadata of an external asset source is keyed by the source-specific identifier, which is not the
     * identifier of a local `Asset` entity. Resolving those needs the asset source proxy and is not
     * supported yet; content cache flushing only concerns local assets anyway.
     */
    private const string LOCAL_ASSET_SOURCE_IDENTIFIER = 'neos';

    private bool $emitting = false;

    public function __construct(
        private readonly AssetService $assetService,
        private readonly AssetRepository $assetRepository,
    ) {
    }

    public function emitAssetUpdated(MetaDataAssetReference $assetReference): void
    {
        // A slot of `assetUpdated` may write metadata itself (an older extractor reacting to any asset
        // change, for example). Without this guard it would recurse into the signal it was called from.
        if ($this->emitting) {
            return;
        }
        if ($assetReference->assetSourceId !== self::LOCAL_ASSET_SOURCE_IDENTIFIER) {
            return;
        }
        $asset = $this->assetRepository->findByIdentifier($assetReference->assetId);
        if (!$asset instanceof AssetInterface) {
            return;
        }
        $this->emitting = true;
        try {
            $this->assetService->emitAssetUpdated($asset);
        } finally {
            $this->emitting = false;
        }
    }
}
