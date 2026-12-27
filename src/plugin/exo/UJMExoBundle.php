<?php

namespace UJM\ExoBundle;

use Claroline\KernelBundle\Bundle\DistributionPluginBundle;
use Claroline\TagBundle\ClarolineTagBundle;
use Symfony\AI\AiBundle\AiBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use UJM\ExoBundle\DependencyInjection\Compiler\ItemDefinitionsPass;

class UJMExoBundle extends DistributionPluginBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new ItemDefinitionsPass());
    }

    public function getRequiredBundles(string $environment): array
    {
        return [
            new AiBundle(),
        ];
    }

    public function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $loader->load($this->getPath().'/Resources/config/suggested/ai.yml');
    }

    public function getRequiredPlugins(): array
    {
        return [
            ClarolineTagBundle::class,
        ];
    }
}
