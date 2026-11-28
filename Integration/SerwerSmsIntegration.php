<?php

declare(strict_types=1);

namespace MauticPlugin\MauticSerwerSmsBundle\Integration;

use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use Mautic\PluginBundle\Integration\AbstractIntegration;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Karta „SerwerSMS.pl” w Ustawienia → Wtyczki.
 *
 * Token API trzymany jest w zaszyfrowanych kluczach integracji,
 * pozostałe ustawienia w „features”.
 */
class SerwerSmsIntegration extends AbstractIntegration
{
    public const NAME = 'SerwerSms';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDisplayName(): string
    {
        return 'SerwerSMS.pl';
    }

    public function getIcon(): string
    {
        return 'plugins/MauticSerwerSmsBundle/Assets/img/serwersms.svg';
    }

    public function getSecretKeys(): array
    {
        return ['token'];
    }

    /**
     * @return array<string, string>
     */
    public function getRequiredKeyFields(): array
    {
        return [
            'token' => 'mautic.serwersms.form.token',
        ];
    }

    public function getAuthenticationType(): string
    {
        return 'none';
    }

    /**
     * @param \Mautic\PluginBundle\Integration\Form|\Symfony\Component\Form\FormBuilderInterface $builder
     * @param array                                                                              $data
     * @param string                                                                             $formArea
     */
    public function appendToForm(&$builder, $data, $formArea): void
    {
        if ('features' !== $formArea) {
            return;
        }

        $builder->add('sender', TextType::class, [
            'label'       => 'mautic.serwersms.form.sender',
            'label_attr'  => ['class' => 'control-label'],
            'required'    => false,
            'help'        => 'mautic.serwersms.form.sender.help',
            'constraints' => [
                new Regex(
                    pattern: '/^([A-Za-z0-9 .\-]{1,11}|\d{4}|\d{9}|2waySMS)$/',
                    message: 'mautic.serwersms.form.sender.invalid',
                ),
            ],
            'attr'        => [
                'class'     => 'form-control',
                'maxlength' => 11,
            ],
        ]);

        $builder->add('utf', YesNoButtonGroupType::class, [
            'label' => 'mautic.serwersms.form.utf',
            'data'  => (bool) ($data['utf'] ?? false),
            'help'  => 'mautic.serwersms.form.utf.help',
        ]);

        $builder->add('transliterate', YesNoButtonGroupType::class, [
            'label' => 'mautic.serwersms.form.transliterate',
            'data'  => (bool) ($data['transliterate'] ?? true),
            'help'  => 'mautic.serwersms.form.transliterate.help',
        ]);

        $builder->add('test_mode', YesNoButtonGroupType::class, [
            'label' => 'mautic.serwersms.form.test_mode',
            'data'  => (bool) ($data['test_mode'] ?? false),
            'help'  => 'mautic.serwersms.form.test_mode.help',
        ]);

        $builder->add('delivery_reports', YesNoButtonGroupType::class, [
            'label' => 'mautic.serwersms.form.delivery_reports',
            'data'  => (bool) ($data['delivery_reports'] ?? true),
            'help'  => 'mautic.serwersms.form.delivery_reports.help',
        ]);

        $builder->add('block_undeliverable', YesNoButtonGroupType::class, [
            'label' => 'mautic.serwersms.form.block_undeliverable',
            'data'  => (bool) ($data['block_undeliverable'] ?? false),
            'help'  => 'mautic.serwersms.form.block_undeliverable.help',
        ]);

        // Te same pola co przy Twilio — Mautic czyta z nich limit częstotliwości SMS.
        $builder->add('frequency_number', NumberType::class, [
            'scale'      => 0,
            'label'      => 'mautic.sms.list.frequency.number',
            'label_attr' => ['class' => 'control-label'],
            'required'   => false,
            'attr'       => ['class' => 'form-control frequency'],
        ]);

        $builder->add('frequency_time', ChoiceType::class, [
            'choices' => [
                'day'   => 'DAY',
                'week'  => 'WEEK',
                'month' => 'MONTH',
            ],
            'label'      => 'mautic.lead.list.frequency.times',
            'label_attr' => ['class' => 'control-label'],
            'required'   => false,
            'multiple'   => false,
            'attr'       => ['class' => 'form-control frequency'],
        ]);
    }
}
