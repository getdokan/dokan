/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from '@wordpress/element';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import UpgradeModal from '../UpgradeModal';
import WhySettle from '../../../../../ProFeatures/components/WhySettle';
import PricingSection from '../../../../../ProFeatures/components/PricingSection';

jest.mock( '../../../../../components', () => ( {
    DokanModal: ( { dialogContent }: any ) => dialogContent,
} ) );
jest.mock( '../../../../../ProFeatures/Images', () => ( {
    products: 'products.png',
} ) );

const renderHtml = ( element: JSX.Element ): string => {
    const container = document.createElement( 'div' );
    const root = createRoot( container );
    act( () => root.render( element ) );
    const html = container.innerHTML;
    act( () => root.unmount() );

    return html;
};

const upgradeModal = <UpgradeModal isOpen onClose={ () => {} } />;

describe( 'Pro upgrade copy', () => {
    beforeEach( () => {
        ( global as any ).IS_REACT_ACT_ENVIRONMENT = true;
        ( global as any ).dokanAdminDashboardSettings = {
            'pro-modules': {
                upgrade_url: '',
                modules: Array.from( { length: 7 }, () => ( {} ) ),
            },
        };
    } );

    afterEach( () => {
        delete ( global as any ).dokanAdminDashboardSettings;
        resetLocaleData( {}, 'dokan-lite' );
    } );

    it( 'shows the shipped module count on every screen', () => {
        expect( renderHtml( upgradeModal ) ).toContain( '7 Premium Modules' );
        expect( renderHtml( <WhySettle /> ) ).toContain( '7 Modules' );
        expect(
            renderHtml( <PricingSection /> ).match( />7 Premium Modules</g )
        ).toHaveLength( 2 );
    } );

    it( 'translates the discount line and the plan names', () => {
        setLocaleData(
            {
                'Enjoy %1$sFlat %2$s%3$s OFF': [
                    '%1$s%2$s Rabatt%3$s sichern',
                ],
                Starter: [ 'Einsteiger' ],
            },
            'dokan-lite'
        );

        expect( renderHtml( upgradeModal ) ).toContain(
            '<span class="text-yellow-400">20% Rabatt</span> sichern'
        );
        expect( renderHtml( <PricingSection /> ) ).toContain( 'Einsteiger' );
    } );
} );
