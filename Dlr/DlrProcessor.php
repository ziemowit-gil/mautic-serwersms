<?php

declare(strict_types=1);

namespace MauticPlugin\MauticSerwerSmsBundle\Dlr;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\DoNotContact as DNC;
use Mautic\LeadBundle\Model\DoNotContact;
use Mautic\SmsBundle\Entity\Stat;
use MauticPlugin\MauticSerwerSmsBundle\Sms\Configuration;
use Psr\Log\LoggerInterface;

/**
 * Zapisuje raport doręczenia SerwerSMS przy statystyce wysyłki SMS w Mauticu.
 *
 * - doręczono → wpis „delivered” w szczegółach statystyki,
 * - niedoręczono / niewysłano → statystyka oznaczona jako nieudana (is_failed) z przyczyną,
 *   opcjonalnie blokada kanału SMS (DNC „odbity”) przy trwałym błędzie numeru,
 * - oczekiwanie → tylko wpis w szczegółach.
 */
class DlrProcessor
{
    public const DELIVERED   = 'delivered';
    public const UNDELIVERED = 'undelivered';
    public const UNSENT      = 'unsent';
    public const PENDING     = 'pending';
    public const UNKNOWN     = 'unknown';

    /** Przyczyny, przy których numer i tak nie przyjmie SMS-a (kody API i polskie opisy z raportów). */
    private const PERMANENT_REASONS = [
        'wrong_number', 'unsupported_number', 'number_is_blacklisted', 'number_not_exists',
        'bledny numer', 'nieprawidlowy numer', 'niepoprawny numer', 'nieobslugiwany numer',
        'numer nie istnieje', 'czarnej liscie', 'czarna lista',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private DoNotContact $doNotContact,
        private Configuration $configuration,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $params smsid, stan, data, przyczyna (jak w dlr_url)
     *
     * @return string krótki opis, co zrobiono (do logu)
     */
    public function process(string $trackingHash, array $params): string
    {
        $status = self::normalizeStatus((string) ($params['stan'] ?? ''));
        $reason = mb_substr(trim(strip_tags((string) ($params['przyczyna'] ?? ''))), 0, 255);
        $date   = mb_substr(trim((string) ($params['data'] ?? '')), 0, 32);
        $smsId  = mb_substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($params['smsid'] ?? '')) ?? '', 0, 50);

        /** @var Stat|null $stat */
        $stat = $this->em->getRepository(Stat::class)->findOneBy(['trackingHash' => $trackingHash]);
        if (null === $stat) {
            // Statystyka mogła zostać usunięta — odpowiadamy OK, żeby SerwerSMS nie ponawiał w nieskończoność.
            $this->logger->notice('SerwerSMS DLR: brak statystyki dla raportu', ['hash' => $trackingHash, 'status' => $status]);

            return 'stat-not-found';
        }

        $entry = array_filter([
            'id'     => $smsId,
            'status' => $status,
            'date'   => $date,
            'reason' => $reason,
        ], static fn ($v) => '' !== $v);

        $details = (array) $stat->getDetails();
        if (in_array($entry, (array) ($details['serwersms_dlr'] ?? []), true)) {
            return 'duplicate'; // ten sam raport przyszedł drugi raz (ponowienie po stronie SerwerSMS)
        }

        $stat->addDetail('serwersms_dlr', $entry);

        $result = $status;
        switch ($status) {
            case self::DELIVERED:
                $stat->addDetail('delivered', trim('SerwerSMS: doręczono '.$date));
                break;

            case self::UNDELIVERED:
            case self::UNSENT:
                $stat->setIsFailed(true);
                $label = self::UNSENT === $status ? 'niewysłano' : 'niedoręczono';
                $stat->addDetail('failed', 'SerwerSMS: '.$label.('' !== $reason ? ' – '.$reason : ''));

                if (self::isPermanent($reason) && $this->configuration->blockUndeliverable() && null !== $stat->getLead()) {
                    $this->doNotContact->addDncForContact(
                        $stat->getLead()->getId(),
                        'sms',
                        DNC::BOUNCED,
                        'SerwerSMS: '.$label.' – '.$reason
                    );
                    $result .= '+dnc';
                }
                break;
        }

        $this->em->persist($stat);
        $this->em->flush();

        return $result;
    }

    public static function normalizeStatus(string $raw): string
    {
        $value = strtr(mb_strtolower(trim($raw)), ['ę' => 'e', 'ó' => 'o', 'ł' => 'l', 'ś' => 's', 'ą' => 'a', 'ż' => 'z', 'ź' => 'z', 'ć' => 'c', 'ń' => 'n']);

        return match ($value) {
            'doreczono', 'delivered'                                       => self::DELIVERED,
            'niedoreczono', 'undelivered'                                  => self::UNDELIVERED,
            'niewyslano', 'unsent'                                         => self::UNSENT,
            'oczekiwanie', 'pending', 'sent', 'in_progress', 'wyslano'     => self::PENDING,
            default                                                        => self::UNKNOWN,
        };
    }

    public static function isPermanent(string $reason): bool
    {
        $value = strtr(mb_strtolower($reason), ['ę' => 'e', 'ó' => 'o', 'ł' => 'l', 'ś' => 's', 'ą' => 'a', 'ż' => 'z', 'ź' => 'z', 'ć' => 'c', 'ń' => 'n']);
        foreach (self::PERMANENT_REASONS as $needle) {
            if (str_contains($value, $needle)) {
                return true;
            }
        }

        return false;
    }
}
