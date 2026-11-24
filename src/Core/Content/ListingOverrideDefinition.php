<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{EntityDefinition,FieldCollection};
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, FkField, IdField, JsonField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{PrimaryKey,Required,WriteProtected};

final class ListingOverrideDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'stpi_bz_listing_override';
    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }
    public function getEntityClass(): string
    {
        return ListingOverrideEntity::class;
    }
    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE)),
            (new FkField('feed_id', 'feedId', FeedDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('product_id', 'productId'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new JsonField('settings', 'settings'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
