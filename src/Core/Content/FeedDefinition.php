<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{EntityDefinition,FieldCollection};
use Shopware\Core\Framework\DataAbstractionLayer\Field\{BoolField, CreatedAtField, FkField, IdField, JsonField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{PrimaryKey,Required,WriteProtected};

final class FeedDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'stpi_bz_feed';
    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }
    public function getEntityClass(): string
    {
        return FeedEntity::class;
    }
    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE)),
            (new FkField('account_id', 'accountId', AccountDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('name', 'name'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new FkField('sales_channel_id', 'salesChannelId', \Shopware\Core\System\SalesChannel\SalesChannelDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new FkField('language_id', 'languageId', \Shopware\Core\System\Language\LanguageDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new FkField('product_stream_id', 'productStreamId', \Shopware\Core\Content\ProductStream\ProductStreamDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE)),
            (new BoolField('enabled', 'enabled'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new JsonField('settings', 'settings'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('token_hash', 'tokenHash'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE)),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
