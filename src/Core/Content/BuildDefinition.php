<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{EntityDefinition,FieldCollection};
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, FkField, IdField, JsonField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{PrimaryKey,Required,WriteProtected};

final class BuildDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'stpi_bz_build';
    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }
    public function getEntityClass(): string
    {
        return BuildEntity::class;
    }
    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE)),
            (new FkField('feed_id', 'feedId', FeedDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('state', 'state'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new JsonField('report', 'report'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
