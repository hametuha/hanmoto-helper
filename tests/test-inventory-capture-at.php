<?php
/**
 * Closing date of inventory must be decided by its transaction type.
 *
 * @package hanmoto
 */

use Hametuha\HanmotoHelper\Models\ModelInventory;
use Hametuha\HanmotoHelper\Models\ModelTransactionType;

/**
 * Test closing date.
 */
class Test_Inventory_Capture_At extends WP_UnitTestCase {

	/**
	 * Register post type and taxonomy.
	 */
	public function set_up() {
		parent::set_up();
		// Models are initialized only when enabled in settings.
		ModelInventory::get_instance()->register_post_types();
	}

	/**
	 * Create an inventory.
	 *
	 * @param string $date   Transaction date.
	 * @param string $months Setting of the transaction type.
	 * @return int
	 */
	private function create_inventory( $date, $months ) {
		$term_id = self::factory()->term->create( [ 'taxonomy' => ModelTransactionType::TAXONOMY ] );
		update_term_meta( $term_id, ModelTransactionType::META_CAPTURE_MONTHS, $months );
		$post_id = self::factory()->post->create( [
			'post_type' => 'inventory',
			'post_date' => $date . ' 10:00:00',
		] );
		wp_set_object_terms( $post_id, [ $term_id ], ModelTransactionType::TAXONOMY );
		return $post_id;
	}

	/**
	 * Closing date is the end of month.
	 *
	 * @dataProvider dates
	 * @param string $date     Transaction date.
	 * @param string $months   Setting of the transaction type.
	 * @param string $expected Closing date.
	 */
	public function test_fill( $date, $months, $expected ) {
		$post_id = $this->create_inventory( $date, $months );
		ModelTransactionType::get_instance()->fill_capture_at( $post_id );
		$this->assertSame( $expected, get_post_meta( $post_id, '_capture_at', true ) );
	}

	/**
	 * Dates to test.
	 *
	 * @return array[]
	 */
	public function dates() {
		return [
			'not set'            => [ '2026-01-15', '', '' ],
			'this month'         => [ '2026-01-15', '0', '2026-01-31' ],
			'next month'         => [ '2026-01-15', '1', '2026-02-28' ],
			'from the 31st'      => [ '2026-01-31', '1', '2026-02-28' ],
			'leap year'          => [ '2028-01-31', '1', '2028-02-29' ],
			'6 months over year' => [ '2026-08-31', '6', '2027-02-28' ],
			'1 year'             => [ '2026-01-15', '12', '2027-01-31' ],
		];
	}

	/**
	 * Same day payment is also realized.
	 */
	public function test_same_day() {
		$post_id = $this->create_inventory( '2026-01-15', ModelTransactionType::SAME_DAY );
		ModelTransactionType::get_instance()->fill_capture_at( $post_id );
		$this->assertSame( '2026-01-15', get_post_meta( $post_id, '_capture_at', true ) );
		$this->assertSame( '2026-01-15', get_post_meta( $post_id, '_realized_at', true ) );
	}

	/**
	 * Deferred payment is not realized yet.
	 */
	public function test_month_end_is_not_realized() {
		$post_id = $this->create_inventory( '2026-01-15', '0' );
		ModelTransactionType::get_instance()->fill_capture_at( $post_id );
		$this->assertSame( '', get_post_meta( $post_id, '_realized_at', true ) );
	}

	/**
	 * Existing date is kept.
	 */
	public function test_keep_existing_date() {
		$post_id = $this->create_inventory( '2026-01-15', '6' );
		update_post_meta( $post_id, '_capture_at', '2026-03-31' );
		ModelTransactionType::get_instance()->fill_capture_at( $post_id );
		$this->assertSame( '2026-03-31', get_post_meta( $post_id, '_capture_at', true ) );
	}

	/**
	 * Inventory without transaction type has no closing date.
	 */
	public function test_without_transaction_type() {
		$post_id = self::factory()->post->create( [ 'post_type' => 'inventory' ] );
		$this->assertSame( '', ModelTransactionType::get_instance()->get_capture_at( $post_id ) );
	}
}
