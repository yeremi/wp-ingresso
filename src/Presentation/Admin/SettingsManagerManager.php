<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Admin;

use Yeremi\Ingresso\Domain\Entity\SettingsEntity;

class SettingsManagerManager implements SettingsManagerInterface
{
    /** The option that stores the settings; the one place its name is defined. */
    public const OPTION = 'wp_ingresso_settings';

    public function getAll(): SettingsEntity
    {
        return SettingsEntity::loadFromOptions(get_option(self::OPTION, []));
    }

    /**
     * In admin requests the value goes through SettingsPage::sanitize() (register_setting()),
     * which keeps the stored value of an invalid field.
     */
    public function save(SettingsEntity $settingsEntity): void
    {
        $options = $settingsEntity->toArray();
        update_option(self::OPTION, $options);
    }
}
