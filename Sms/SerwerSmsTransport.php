<?php

declare(strict_types=1);

namespace MauticPlugin\MauticSerwerSmsBundle\Sms;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\SmsBundle\Entity\Stat;
use Mautic\SmsBundle\Sms\TransportInterface;
use MauticPlugin\MauticSerwerSmsBundle\Dlr\DlrSigner;
use Psr\Log\LoggerInterface;

/**
 * Transport SMS Mautica dla SerwerSMS.pl (HTTPS API v2, messages/send_sms).
 *
 * Zwraca true po przyjęciu wiadomości do kolejki SerwerSMS albo tekst błędu,
 * który Mautic zapisuje przy statystyce wysyłki.
 *
 * Gdy Mautic poda statystykę wysyłki (Stat), do żądania dochodzi dlr_url z jej
 * tracking_hash i podpisem — SerwerSMS odeśle tam raport doręczenia (DlrController).
 */
class SerwerSmsTransport implements TransportInterface
{
    public const API_URL = 'https://api2.serwersms.pl/messages/send_sms.json';

    private const CONNECT_TIMEOUT = 10;
    private const TIMEOUT         = 30;

    private const PL_MAP = [
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
        'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z',
        '„' => '"', '”' => '"', '“' => '"', '‘' => "'", '’' => "'", '–' => '-', '—' => '-', '…' => '...', "\u{00A0}" => ' ',
    ];

    public function __construct(
        private Configuration $configuration,
        private LoggerInterface $logger,
        private DlrSigner $dlrSigner,
    ) {
    }

    /**
     * @param string    $content
     * @param Stat|null $stat    statystyka wysyłki — TransportChain przekazuje ją jako trzeci argument
     *
     * @return bool|string
     */
    public function sendSms(Lead $lead, $content, ?Stat $stat = null)
    {
        $number = $lead->getLeadPhoneNumber();
        if (null === $number || '' === trim((string) $number)) {
            return false;
        }

        try {
            $phone = $this->sanitizeNumber((string) $number);
            $token = $this->configuration->getToken();

            $text = (string) $content;
            if (!$this->configuration->useUtf() && $this->configuration->transliterate()) {
                $text = strtr($text, self::PL_MAP);
            }

            $payload = [
                'phone'   => $phone,
                'text'    => $text,
                'details' => 'true',
            ];

            $sender = $this->configuration->getSender();
            if ('' !== $sender) {
                $payload['sender'] = $sender;
            }
            if ($this->configuration->useUtf()) {
                $payload['utf'] = 'true';
            }
            if ($this->configuration->isTestMode()) {
                $payload['test'] = 'true';
            }

            $dlrUrl = null;
            if (null !== $stat && $this->configuration->deliveryReports()) {
                $dlrUrl = $this->dlrSigner->buildUrl((string) $stat->getTrackingHash());
                if (null !== $dlrUrl) {
                    $payload['dlr_url'] = $dlrUrl;
                }
            }

            $data   = $this->post($token, $payload);
            $result = $this->interpret($data, $phone);

            if (true === $result && null !== $stat && isset($data['items'][0]['id'])) {
                // Identyfikator SerwerSMS przy statystyce — przydaje się przy szukaniu w panelu SerwerSMS.
                $stat->addDetail('serwersms_id', (string) $data['items'][0]['id']);
            }

            return $result;
        } catch (NumberParseException $e) {
            $this->logger->warning('SerwerSMS: niepoprawny numer telefonu', ['exception' => $e, 'lead' => $lead->getId()]);

            return 'SerwerSMS: niepoprawny numer telefonu ('.$e->getMessage().')';
        } catch (ConfigurationException $e) {
            $this->logger->warning('SerwerSMS: integracja nieskonfigurowana', ['reason' => $e->getMessage()]);

            return $e->getMessage();
        } catch (\RuntimeException $e) {
            $this->logger->error('SerwerSMS: błąd połączenia z API', ['exception' => $e, 'lead' => $lead->getId()]);

            return 'SerwerSMS: '.$e->getMessage();
        }
    }

    /**
     * Numer w formacie E.164; numery bez kierunkowego traktujemy jak polskie.
     *
     * @throws NumberParseException
     */
    private function sanitizeNumber(string $number): string
    {
        $util   = PhoneNumberUtil::getInstance();
        $parsed = $util->parse($number, 'PL');

        return $util->format($parsed, PhoneNumberFormat::E164);
    }

    /**
     * @param array<string, string> $payload
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException
     */
    private function post(string $token, array $payload): array
    {
        $ch = curl_init(self::API_URL);
        if (false === $ch) {
            throw new \RuntimeException('nie udało się zainicjować cURL');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer '.$token,
                'Accept: application/json',
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_USERAGENT      => 'Mautic-SerwerSMS-plugin/1.0',
        ]);

        $body   = curl_exec($ch);
        $errno  = curl_errno($ch);
        $error  = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if (false === $body || 0 !== $errno) {
            throw new \RuntimeException('brak odpowiedzi API ('.$error.')');
        }

        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            throw new \RuntimeException('nieczytelna odpowiedź API (HTTP '.$status.')');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function interpret(array $data, string $phone): bool|string
    {
        if (isset($data['error']) && is_array($data['error'])) {
            $code    = $data['error']['code'] ?? '?';
            $message = (string) ($data['error']['message'] ?? 'nieznany błąd');
            $this->logger->warning('SerwerSMS: API odrzuciło żądanie', ['code' => $code, 'message' => $message]);

            return sprintf('SerwerSMS %s: %s', $code, $message);
        }

        if (!empty($data['success']) && (int) ($data['queued'] ?? 0) > 0) {
            return true;
        }

        $item = $data['items'][0] ?? [];
        $code = $item['error_code'] ?? '?';
        $msg  = (string) ($item['error_message'] ?? 'wiadomość nie została przyjęta');
        $this->logger->warning('SerwerSMS: wiadomość niewysłana', ['code' => $code, 'message' => $msg]);

        return sprintf('SerwerSMS %s: %s', $code, $msg);
    }
}
