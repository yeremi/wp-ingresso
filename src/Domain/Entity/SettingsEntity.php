<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Domain\Entity;

class SettingsEntity
{
    private string $authBaseUrl = '';

    private string $cityId = '';

    private string $theaterId = '';

    private string $partnership = '';

    /**
     * Reported by {@see self::getInvalidOptions()} when the stored option isn't an array at all.
     * A neutral marker: the storage (and its option name) is the infrastructure's business.
     */
    public const WHOLE_OPTION = '*';

    /**
     * Keys whose stored value was ignored because it wasn't a string or an integer.
     *
     * @var list<string>
     */
    private array $invalidOptions = [];

    /**
     * Builds the settings from the stored option. Values can come from anywhere
     * (`wp option update --format=json`, a migration, another plugin), so anything but
     * a string or an integer falls back to the default and is listed in
     * {@see self::getInvalidOptions()} instead of throwing a TypeError on every request.
     * A stored option that isn't an array is reported as {@see self::WHOLE_OPTION}.
     */
    public static function loadFromOptions(mixed $options): self
    {
        $instance = new self();
        if (!is_array($options)) {
            $instance->invalidOptions[] = self::WHOLE_OPTION;
            return $instance;
        }

        $instance->setCityId($instance->readString($options, 'cityId'));
        $instance->setTheaterId($instance->readString($options, 'theaterId'));
        $instance->setPartnership($instance->readString($options, 'partnership'));

        return $instance;
    }

    /**
     * @return list<string>
     */
    public function getInvalidOptions(): array
    {
        return $this->invalidOptions;
    }

    private function readString(array $options, string $key): string
    {
        if (!isset($options[$key])) {
            return '';
        }

        if (is_string($options[$key])) {
            return $options[$key];
        }

        if (is_int($options[$key])) {
            return (string) $options[$key];
        }

        $this->invalidOptions[] = $key;
        return '';
    }

    public function toArray(): array
    {
        return [
            'cityId' => $this->cityId,
            'theaterId' => $this->theaterId,
            'partnership' => $this->partnership,
        ];
    }

    public function getAuthBaseUrl(): string
    {
        return $this->authBaseUrl;
    }

    public function setAuthBaseUrl(string $authBaseUrl): void
    {
        $this->authBaseUrl = $authBaseUrl;
    }

    public function getCityId(): string
    {
        return $this->cityId;
    }

    public function setCityId(string $cityId): void
    {
        $this->cityId = $cityId;
    }

    public function getTheaterId(): string
    {
        return $this->theaterId;
    }

    public function setTheaterId(string $theaterId): void
    {
        $this->theaterId = $theaterId;
    }

    public function getPartnership(): string
    {
        return $this->partnership;
    }

    public function setPartnership(string $partnership): void
    {
        $this->partnership = $partnership;
    }
}
