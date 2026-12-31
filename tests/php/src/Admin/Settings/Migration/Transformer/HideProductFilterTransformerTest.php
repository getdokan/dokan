<?php

namespace WeDevs\Dokan\Test\Admin\Settings\Migration\Transformer;

use WeDevs\Dokan\Admin\Settings\Migration\Transformer\HideProductFilterTransformer;
use WP_UnitTestCase;

/**
 * @covers \WeDevs\Dokan\Admin\Settings\Migration\Transformer\HideProductFilterTransformer
 */
class HideProductFilterTransformerTest extends WP_UnitTestCase {

    /**
     * @dataProvider legacy_values
     */
    public function test_to_new_reads_any_non_empty_value_as_hidden( $legacy, string $expected ): void {
        $this->assertSame( $expected, ( new HideProductFilterTransformer() )->to_new( $legacy ) );
    }

    public function legacy_values(): array {
        return [
            'customizer ticked'   => [ 'hide_product_filter', 'on' ],
            'customizer unticked' => [ '', 'off' ],
            'never saved'         => [ null, 'off' ],
        ];
    }

    public function test_to_legacy_writes_the_customizer_value(): void {
        $transformer = new HideProductFilterTransformer();

        $this->assertSame( 'hide_product_filter', $transformer->to_legacy( 'on' ) );
        $this->assertSame( '', $transformer->to_legacy( 'off' ) );
    }
}
