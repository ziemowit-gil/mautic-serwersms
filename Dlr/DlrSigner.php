<?php

declare(strict_types=1);

namespace MauticPlugin\MauticSerwerSmsBundle\Dlr;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use MauticPlugin\MauticSerwerSmsBundle\Sms\Configuration;
use MauticPlugin\MauticSerwerSmsBundle\Sms\ConfigurationException;

/**
 * Adres zwrotny raportów doręczeń i jego podpis.
 *
 * Podpis = HMAC-SHA256 z tracking_hash statystyki, kluczem jest token API SerwerSMS
 * (zna go tylko Mautic i SerwerSMS), więc nikt z zewnątrz nie oznaczy cudzego SMS-a.
 */
class DlrSigner
{
    public const PATH = '/serwersms/dlr';

    /** Znaczniki podstawiane przez SerwerSMS (nie mogą być zakodowane w adresie). */
    private const PLACEHOLDERS = 'smsid=#SMSID#&stan=#STAN#&data=#DATA#&przyczyna=#PRZYCZYNA#';

    public function __construct(
        private Configuration $configuration,
        private CoreParametersHelper $coreParameters,
    ) {
    }

    /**
     * @throws ConfigurationException
     */
    public function sign(string $trackingHash): string
    {
        return substr(hash_hmac('sha256', 'dlr:'.$trackingHash, $this->configuration->getToken()), 0, 32);
    }

    /**
     * @throws ConfigurationException
     */
    public function verify(string $trackingHash, string $signature): bool
    {
        return '' !== $trackingHash && hash_equals($this->sign($trackingHash), $signature);
    }

    /**
     * Pełny adres https:// albo null, gdy Mautic nie zna swojego adresu (site_url) lub nie ma hasha.
     *
     * @throws ConfigurationException
     */
    public function buildUrl(string $trackingHash): ?string
    {
        $siteUrl = rtrim((string) $this->coreParameters->get('site_url'), '/');
        if ('' === $trackingHash || !preg_match('#^https?://#i', $siteUrl) || !preg_match('/^[A-Za-z0-9]+$/', $trackingHash)) {
            return null;
        }

        return $siteUrl.self::PATH.'/'.$trackingHash.'/'.$this->sign($trackingHash).'?'.self::PLACEHOLDERS;
    }
}
