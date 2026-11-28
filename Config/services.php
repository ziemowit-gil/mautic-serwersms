<?php

declare(strict_types=1);

use MauticPlugin\MauticSerwerSmsBundle\Controller\DlrController;
use MauticPlugin\MauticSerwerSmsBundle\Dlr\DlrProcessor;
use MauticPlugin\MauticSerwerSmsBundle\Dlr\DlrSigner;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

// Transport i integracja są w Config/config.php (jak Twilio w Mauticu). Tu tylko raporty doręczeń,
// z jawnie wskazanymi usługami Mautica, żeby nie zależeć od autowiringu ich klas.
return function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->public();

    $services->set(DlrSigner::class)
        ->args([
            service('mautic.serwersms.configuration'),
            service('mautic.helper.core_parameters'),
        ]);

    $services->set(DlrProcessor::class)
        ->args([
            service('doctrine.orm.entity_manager'),
            service('mautic.lead.model.dnc'),
            service('mautic.serwersms.configuration'),
            service('monolog.logger.mautic'),
        ]);

    $services->set(DlrController::class)
        ->args([
            service(DlrSigner::class),
            service(DlrProcessor::class),
            service('monolog.logger.mautic'),
        ])
        ->tag('controller.service_arguments');
};
