<?php
/**
 * Person in charge must be saved without honorific.
 *
 * @package hanmoto
 */

use Hametuha\HanmotoHelper\Models\ModelOrder;
use Hametuha\HanmotoHelper\Models\ModelOrderFax;

/**
 * Test normalization of the person in charge.
 */
class Test_Order_In_Charge extends WP_UnitTestCase {

	/**
	 * Register post type and meta.
	 */
	public function set_up() {
		parent::set_up();
		// Models are initialized only when enabled in settings.
		ModelOrder::get_instance()->register_posts();
	}

	/**
	 * Honorific is removed whichever way the meta is saved.
	 *
	 * @dataProvider names
	 * @param string $input   Input value.
	 * @param string $saved   Expected value in database.
	 * @param string $printed Expected value on a slip.
	 */
	public function test_honorific( $input, $saved, $printed ) {
		$order_id = self::factory()->post->create( [ 'post_type' => ModelOrder::post_type() ] );
		update_post_meta( $order_id, '_in_charge_of', $input );
		$value = get_post_meta( $order_id, '_in_charge_of', true );
		$this->assertSame( $saved, $value );
		$this->assertSame( $printed, ModelOrderFax::get_instance()->get_in_charge( [ 'in_charge' => $value ] ) );
	}

	/**
	 * Names to test.
	 *
	 * @return array[]
	 */
	public function names() {
		return [
			'no honorific'     => [ '破滅太郎', '破滅太郎', '破滅太郎様' ],
			'sama'             => [ '破滅太郎様', '破滅太郎', '破滅太郎様' ],
			'half width space' => [ '破滅太郎 様 ', '破滅太郎', '破滅太郎様' ],
			'full width space' => [ '破滅　太郎　様　', '破滅　太郎', '破滅　太郎様' ],
			'hiragana'         => [ '破滅さま', '破滅', '破滅様' ],
			'katakana'         => [ '破滅サマ', '破滅', '破滅様' ],
			'duplicated'       => [ '破滅太郎さま 様', '破滅太郎', '破滅太郎様' ],
			'not at the end'   => [ '様子太郎', '様子太郎', '様子太郎様' ],
			'part of name'     => [ '鵜殿', '鵜殿', '鵜殿' ],
			'san is kept'      => [ '破滅さん', '破滅さん', '破滅さん' ],
			'empty'            => [ '', '', '記載なし' ],
		];
	}

	/**
	 * Same meta key of other post types is not affected.
	 */
	public function test_other_post_type() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_in_charge_of', '破滅太郎様' );
		$this->assertSame( '破滅太郎様', get_post_meta( $post_id, '_in_charge_of', true ) );
	}
}
