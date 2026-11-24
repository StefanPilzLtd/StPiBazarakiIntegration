<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Core\Content;

use Shopware\Core\Framework\DataAbstractionLayer\{EntityDefinition,FieldCollection};
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, FkField, IdField, JsonField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{PrimaryKey,Required,WriteProtected};

final class LocationDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'stpi_bz_location';
    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }
    public function getEntityClass(): string
    {
        return LocationEntity::class;
    }
    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE)),
            (new FkField('account_id', 'accountId', AccountDefinition::class))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('name', 'name'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new StringField('district', 'district'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            (new JsonField('settings', 'settings'))->addFlags(new WriteProtected(\Shopware\Core\Framework\Context::SYSTEM_SCOPE), new Required()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
