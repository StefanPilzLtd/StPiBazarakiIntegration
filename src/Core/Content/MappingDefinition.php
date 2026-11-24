<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{EntityDefinition,FieldCollection};
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, FkField, IdField, JsonField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{PrimaryKey,Required,WriteProtected};

final class MappingDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'stpi_bz_mapping';
    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }
    public function getEntityClass(): string
    {
        return MappingEntity::class;
    }
    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE)),
            (new FkField('feed_id', 'feedId', FeedDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('shopware_category_id', 'shopwareCategoryId'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('bazaraki_category', 'bazarakiCategory'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new JsonField('attributes', 'attributes'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
