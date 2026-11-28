<?php

declare(strict_types=1);

return [
    'name'        => 'SerwerSMS.pl',
    'description' => 'Wysyłka SMS z Mautica przez bramkę SerwerSMS.pl (HTTPS API v2).',
    'version'     => '1.1.0',
    'author'      => 'Fundacja FEER',

    'routes' => [
        'public' => [
            // Raporty doręczeń od SerwerSMS (adres podawany w dlr_url przy każdej wysyłce).
            'mautic_serwersms_dlr' => [
                'path'         => '/serwersms/dlr/{hash}/{sig}',
                'controller'   => 'MauticPlugin\MauticSerwerSmsBundle\Controller\DlrController::dlrAction',
                'requirements' => [
                    'hash' => '[A-Za-z0-9]{8,64}',
                    'sig'  => '[a-f0-9]{32}',
                ],
            ],
        ],
    ],

    'services' => [
        'other' => [
            'mautic.serwersms.configuration' => [
                'class'     => MauticPlugin\MauticSerwerSmsBundle\Sms\Configuration::class,
                'arguments' => [
                    'mautic.helper.integration',
                ],
            ],
            'mautic.serwersms.transport' => [
                'class'     => MauticPlugin\MauticSerwerSmsBundle\Sms\SerwerSmsTransport::class,
                'arguments' => [
                    'mautic.serwersms.configuration',
                    'monolog.logger.mautic',
                    MauticPlugin\MauticSerwerSmsBundle\Dlr\DlrSigner::class,
                ],
                'tag'          => 'mautic.sms_transport',
                'tagArguments' => [
                    'integrationAlias' => 'SerwerSms',
                    'alias'            => 'mautic.serwersms.transport',
                ],
            ],
        ],
        'integrations' => [
            'mautic.integration.serwersms' => [
                'class'     => MauticPlugin\MauticSerwerSmsBundle\Integration\SerwerSmsIntegration::class,
                'arguments' => [
                    'event_dispatcher',
                    'mautic.helper.cache_storage',
                    'doctrine.orm.entity_manager',
                    'request_stack',
                    'router',
                    'translator',
                    'monolog.logger.mautic',
                    'mautic.helper.encryption',
                    'mautic.lead.model.lead',
                    'mautic.lead.model.company',
                    'mautic.helper.paths',
                    'mautic.core.model.notification',
                    'mautic.lead.model.field',
                    'mautic.plugin.model.integration_entity',
                    'mautic.lead.model.dnc',
                    'mautic.lead.field.fields_with_unique_identifier',
                ],
            ],
        ],
    ],

    // Wbudowana pozycja „Wiadomości SMS” pokazuje się tylko przy włączonym Twilio,
    // więc przy SerwerSMS dodajemy własną, prowadzącą do tej samej listy.
    'menu' => [
        'main' => [
            'mautic.serwersms.menu.smses' => [
                'route'    => 'mautic_sms_index',
                'access'   => ['sms:smses:viewown', 'sms:smses:viewother'],
                'parent'   => 'mautic.core.channels',
                'checks'   => [
                    'integration' => [
                        'SerwerSms' => [
                            'enabled' => true,
                        ],
                    ],
                ],
                'priority' => 70,
            ],
        ],
    ],
];
