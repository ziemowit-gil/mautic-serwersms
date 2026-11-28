<?php

declare(strict_types=1);

namespace MauticPlugin\MauticSerwerSmsBundle\Sms;

use Mautic\PluginBundle\Helper\IntegrationHelper;
use MauticPlugin\MauticSerwerSmsBundle\Integration\SerwerSmsIntegration;

/**
 * Ustawienia integracji SerwerSMS czytane leniwie (dopiero przy wysyłce).
 */
class Configuration
{
    private ?string $token = null;

    /**
     * @var array<string, mixed>
     */
    private array $features = [];

    public function __construct(
        private IntegrationHelper $integrationHelper,
    ) {
    }

    /**
     * @throws ConfigurationException
     */
    public function getToken(): string
    {
        $this->load();

        return (string) $this->token;
    }

    /**
     * @throws ConfigurationException
     */
    public function getSender(): string
    {
        $this->load();

        return trim((string) ($this->features['sender'] ?? ''));
    }

    /**
     * Polskie znaki (SMS FULL, 70 znaków na część). Bez nadawcy SerwerSMS wysyła ECO, które ich nie obsługuje.
     *
     * @throws ConfigurationException
     */
    public function useUtf(): bool
    {
        $this->load();

        return !empty($this->features['utf']) && '' !== $this->getSender();
    }

    /**
     * @throws ConfigurationException
     */
    public function transliterate(): bool
    {
        $this->load();

        return !array_key_exists('transliterate', $this->features) || !empty($this->features['transliterate']);
    }

    /**
     * Czy prosić SerwerSMS o raporty doręczeń (domyślnie tak).
     *
     * @throws ConfigurationException
     */
    public function deliveryReports(): bool
    {
        $this->load();

        return !array_key_exists('delivery_reports', $this->features) || !empty($this->features['delivery_reports']);
    }

    /**
     * Czy blokować kanał SMS (DNC „odbity”) przy trwałym błędzie numeru z raportu doręczenia.
     *
     * @throws ConfigurationException
     */
    public function blockUndeliverable(): bool
    {
        $this->load();

        return !empty($this->features['block_undeliverable']);
    }

    /**
     * @throws ConfigurationException
     */
    public function isTestMode(): bool
    {
        $this->load();

        return !empty($this->features['test_mode']);
    }

    /**
     * @throws ConfigurationException
     */
    private function load(): void
    {
        if (null !== $this->token) {
            return;
        }

        $integration = $this->integrationHelper->getIntegrationObject(SerwerSmsIntegration::NAME);

        if (!$integration || !$integration->getIntegrationSettings()->getIsPublished()) {
            throw new ConfigurationException('SerwerSMS: integracja SerwerSMS.pl jest wyłączona (Ustawienia → Wtyczki)');
        }

        $keys = $integration->getDecryptedApiKeys();
        if (empty($keys['token'])) {
            throw new ConfigurationException('SerwerSMS: brak tokenu API w ustawieniach wtyczki');
        }

        $this->features = (array) $integration->getIntegrationSettings()->getFeatureSettings();
        $this->token    = (string) $keys['token'];
    }
}
