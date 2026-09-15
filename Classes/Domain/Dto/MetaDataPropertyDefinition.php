<?php

declare(strict_types=1);

namespace Neos\MetaData\Domain\Dto;

/**
 * Definition of a custom asset metadata property {@see MetaDataPropertyDefinitions}
 */
final class MetaDataPropertyDefinition
{
    /**
     * @param bool $globalScope TRUE = equivalent to Node Property Scope "nodeAggregate", FALSE = equivalent to Node Property Scope "node"
     */
    public function __construct(
        public readonly MetaDataPropertyName $name,
        public readonly MetaDataPropertyType $type,
        public readonly bool $globalScope,
        public readonly ?MetaDataPropertyUiDefinition $ui = null,
    ) {
    }
}
