<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Configures the bundle.
 *
 * @author Web ex Machina <https://www.webexmachina.fr>
 */
class ContaoIsotopePaytweakBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $configurator
            ->services()
            ->load(__NAMESPACE__.'\\', '../src/')
            ->exclude('../src/{ContaoManager,ContaoIsotopePaytweakBundle.php,Paytweak/Credentials.php,Paytweak/PaytweakException.php}')
            ->autoconfigure()
            ->autowire()
        ;
    }
}
