<?php

declare(strict_types=1);

namespace MauticPlugin\MauticSerwerSmsBundle\Controller;

use MauticPlugin\MauticSerwerSmsBundle\Dlr\DlrProcessor;
use MauticPlugin\MauticSerwerSmsBundle\Dlr\DlrSigner;
use MauticPlugin\MauticSerwerSmsBundle\Sms\ConfigurationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Publiczny adres raportów doręczeń: GET /serwersms/dlr/{hash}/{sig}?smsid=…&stan=…&data=…&przyczyna=…
 *
 * SerwerSMS uznaje raport za odebrany tylko po odpowiedzi „OK”; inaczej ponawia po 5, 15, 60 min i 24 h.
 */
class DlrController
{
    public function __construct(
        private DlrSigner $signer,
        private DlrProcessor $processor,
        private LoggerInterface $logger,
    ) {
    }

    public function dlrAction(Request $request, string $hash, string $sig): Response
    {
        try {
            if (!$this->signer->verify($hash, $sig)) {
                return $this->text('Invalid signature', Response::HTTP_FORBIDDEN);
            }
        } catch (ConfigurationException) {
            return $this->text('Not configured', Response::HTTP_NOT_FOUND);
        }

        $params = array_merge($request->request->all(), $request->query->all());

        try {
            $result = $this->processor->process($hash, $params);
        } catch (\Throwable $e) {
            $this->logger->error('SerwerSMS DLR: nie udało się zapisać raportu', ['exception' => $e, 'hash' => $hash]);

            return $this->text('Error', Response::HTTP_INTERNAL_SERVER_ERROR); // SerwerSMS ponowi raport
        }

        $this->logger->info('SerwerSMS DLR: '.$result, ['hash' => $hash]);

        return $this->text('OK');
    }

    private function text(string $body, int $status = Response::HTTP_OK): Response
    {
        return new Response($body, $status, [
            'Content-Type'  => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag'  => 'noindex',
        ]);
    }
}
