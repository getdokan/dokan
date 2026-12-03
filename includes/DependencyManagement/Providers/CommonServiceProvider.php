<?php

namespace WeDevs\Dokan\DependencyManagement\Providers;

use WeDevs\Dokan\DependencyManagement\BaseServiceProvider;

class CommonServiceProvider extends BaseServiceProvider {
    /**
     * Tag for services added to the container.
     */
    protected $tags = [ 'common-service' ];

	protected $services = [
        \WeDevs\Dokan\Withdraw\Hooks::class,
        \WeDevs\Dokan\Product\Hooks::class,
        \WeDevs\Dokan\Product\VariableProduct\Hooks::class,
        \WeDevs\Dokan\Product\VariableProduct\Ajax::class,
        \WeDevs\Dokan\ProductCategory\Hooks::class,
        \WeDevs\Dokan\Upgrade\Hooks::class,
        \WeDevs\Dokan\Install\Hooks::class,
        \WeDevs\Dokan\Vendor\Hooks::class,
        \WeDevs\Dokan\Vendor\UserSwitch::class,
        \WeDevs\Dokan\CacheInvalidate::class,
        \WeDevs\Dokan\Shipping\Hooks::class,
        \WeDevs\Dokan\Privacy::class,
        \WeDevs\Dokan\VendorNavMenuChecker::class,
        \WeDevs\Dokan\Commission\RecalculateCommissions::class,
        \WeDevs\Dokan\Order\RefundHandler::class,
        \WeDevs\Dokan\Exceptions\Handler::class,
        \WeDevs\Dokan\Shortcodes\FullWidthVendorLayout::class,
        \WeDevs\Dokan\Vendor\ApiMeta::class,
        \WeDevs\Dokan\Abilities\ProductAbilityScope::class,
        \WeDevs\Dokan\Abilities\OrderAbilityScope::class,
        \WeDevs\Dokan\Abilities\CouponAbilityScope::class,
        \WeDevs\Dokan\Abilities\DokanAbilityRegistrar::class,
        \WeDevs\Dokan\Abilities\Mcp\Gate::class,
        \WeDevs\Dokan\Abilities\Mcp\Server::class,
        \WeDevs\Dokan\Abilities\Mcp\VendorSettings::class,
        \WeDevs\Dokan\Abilities\Mcp\DisplayFields::class,
	];

	/**
     * Register the classes.
     */
	public function register(): void {
        foreach ( $this->services as $service ) {
            $definition = $this->share_with_implements_tags( $service );
            $this->add_tags( $definition, $this->tags );
        }
    }
}
