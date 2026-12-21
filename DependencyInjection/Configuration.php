<?php

namespace Aldaflux\AldafluxIdsSanteBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;



/**
 * This is the class that validates and merges configuration from your app/config files
 *
 * To learn more see {@link http://symfony.com/doc/current/cookbook/bundles/extension.html#cookbook-bundles-extension-config-class}
 */
class Configuration implements ConfigurationInterface
{
    /**
     * {@inheritdoc}
     */
    public function getConfigTreeBuilder() : TreeBuilder
    {
        $treeBuilder = new TreeBuilder('aldaflux_ids_sante');

        $rootNode = $treeBuilder->getRootNode();
                
        
        $rootNode->children()
                ->scalarNode( 'application_name' )->defaultValue("none")->end()
                ->scalarNode( 'api_root_url' )->defaultValue("https://api-test.idshost.fr:8443/v2/api/")->end()
                ->scalarNode( 'application_key' )->defaultValue("")->end()
                ->scalarNode( 'token' )->defaultValue("")->end()
                ->booleanNode( 'active' )->defaultFalse()->end()
                ->scalarNode( 'prefixe' )->defaultValue("03")->end()
                ->arrayNode( 'user' )->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('class') ->defaultValue('App\Entity\User')->end()
                        ->scalarNode('find_by')->defaultValue('findOneByUsername')->end()
                    ->end()
                ->end()
                ->arrayNode( 'counter_call' )->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('route_name')->defaultValue(null)->end()
                    ->end()
                ->end()
                
                ->arrayNode( 'authenticator' )->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('failure_route')->defaultValue(null)->info("Route de redirection si la session IDS est invalide (doit être hors firewall). Par défaut : réponse 401.")->end()
                    ->end()
                ->end()
                
                ->arrayNode( 'proxy' )->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode( 'enabled' )->defaultValue(false)->end()
                        ->scalarNode( 'ip' )->defaultValue(null)->end()
                    ->end();
        
        
        return $treeBuilder;
    }


}
