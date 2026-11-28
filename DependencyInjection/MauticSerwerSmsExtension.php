<?php

declare(strict_types=1);

namespace MauticPlugin\MauticSerwerSmsBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * Wczytuje Config/services.php (kontroler i obsługa raportów doręczeń).
 * Bez tej klasy Mautic 6 nie widzi usług z services.php.
 */
class MauticSerwerSmsExtension extends Extension
{
    /**
     * @param mixed[] $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__.'/../Config'));
        $loader->load('services.php');
    }
}
