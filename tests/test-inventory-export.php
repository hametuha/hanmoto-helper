<?php
/**
 * Export of the inventory ledger.
 *
 * @package hanmoto
 */

use Hametuha\HanmotoHelper\Models\ModelInventory;
use Hametuha\HanmotoHelper\Utility\InventoryExporter;

/**
 * Test exporter.
 */
class Test_Inventory_Export extends WP_UnitTestCase {

	/**
	 * Register post type and taxonomy.
	 */
	public function set_up() {
		parent::set_up();
		// Models are initialized only when enabled in settings.
		ModelInventory::get_instance()->register_post_types();
		register_taxonomy( 'supplier', [ 'inventory' ] );
	}

	/**
	 * Create an inventory.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $datetime   Date time.
	 * @param array  $meta       Meta values.
	 * @return int
	 */
	private function create_inventory( $product_id, $datetime, $meta ) {
		$post_id = self::factory()->post->create( [
			'post_type'   => 'inventory',
			'post_parent' => $product_id,
			'post_date'   => $datetime,
		] );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, '_' . $key, $value );
		}
		return $post_id;
	}

	/**
	 * Row has all columns in order, and totals are rounded.
	 */
	public function test_ledger_row() {
		$product_id = self::factory()->post->create( [ 'post_title' => 'A & B' ] );
		update_post_meta( $product_id, 'hanmoto_isbn', '9780000000000' );
		$post_id  = $this->create_inventory( $product_id, '2026-01-15 10:00:00', [
			'amount'     => '-3',
			'unit_price' => '1850',
			'margin'     => '63',
			'vat'        => '',
			'capture_at' => '2026-01-31',
		] );
		$supplier = self::factory()->term->create( [
			'taxonomy' => 'supplier',
			'name'     => '書店A',
		] );
		wp_set_object_terms( $post_id, [ $supplier ], 'supplier' );
		$rows = ( new InventoryExporter() )->get_ledger();
		$this->assertCount( 1, $rows );
		$row = $rows[0];
		$this->assertSame( InventoryExporter::LEDGER_COLUMNS, array_keys( $row ) );
		$this->assertSame( $post_id, $row['id'] );
		$this->assertSame( 'A & B', $row['title'] );
		$this->assertSame( '9780000000000', $row['isbn'] );
		$this->assertSame( '書店A', $row['supplier'] );
		$this->assertSame( '', $row['transaction_type'] );
		$this->assertSame( -3, $row['amount'] );
		$this->assertSame( 10, $row['vat'] );
		// 1850 * 0.63 * 3 = 3496.5.
		$this->assertSame( 3497, $row['total'] );
		$this->assertSame( 3846, $row['total_with_tax'] );
		$this->assertSame( '2026-01-31', $row['capture_at'] );
		$this->assertSame( '', $row['realized_at'] );
	}

	/**
	 * Both ends of the period are included.
	 */
	public function test_period() {
		$expected = [];
		foreach ( [
			'2026-03-31 23:59:59' => false,
			'2026-04-01 00:00:00' => true,
			'2026-04-30 23:59:59' => true,
			'2026-05-01 00:00:00' => false,
		] as $datetime => $included ) {
			$id = $this->create_inventory( 0, $datetime, [ 'amount' => 1 ] );
			if ( $included ) {
				$expected[] = $id;
			}
		}
		$this->assertSame( $expected, wp_list_pluck( ( new InventoryExporter() )->get_ledger( '2026-04-01', '2026-04-30' ), 'id' ) );
	}

	/**
	 * Stock contains changes on the date.
	 */
	public function test_stock() {
		$product_id = self::factory()->post->create();
		$this->create_inventory( $product_id, '2026-03-01 10:00:00', [ 'amount' => 100 ] );
		$this->create_inventory( $product_id, '2026-03-31 23:59:59', [ 'amount' => -30 ] );
		$this->create_inventory( $product_id, '2026-04-01 00:00:00', [ 'amount' => -5 ] );
		$rows = ( new InventoryExporter() )->get_stocks( '2026-03-31' );
		$this->assertCount( 1, $rows );
		$this->assertSame( InventoryExporter::STOCK_COLUMNS, array_keys( $rows[0] ) );
		$this->assertSame( [ 100, 30, 70 ], [ $rows[0]['total_in'], $rows[0]['total_out'], $rows[0]['stock'] ] );
	}

	/**
	 * Products without ISBN are excluded only if specified.
	 */
	public function test_isbn_only() {
		$book  = self::factory()->post->create();
		$goods = self::factory()->post->create();
		$blank = self::factory()->post->create();
		update_post_meta( $book, 'hanmoto_isbn', '9780000000000' );
		update_post_meta( $blank, 'hanmoto_isbn', '' );
		// 0 means that the product is not set.
		foreach ( [ $goods, $book, $blank, 0 ] as $product_id ) {
			$this->create_inventory( $product_id, '2026-03-01 10:00:00', [ 'amount' => 10 ] );
		}
		$exporter = new InventoryExporter();
		$this->assertCount( 4, $exporter->get_ledger() );
		$this->assertCount( 4, $exporter->get_stocks( '2026-03-31' ) );
		$this->assertSame( [ $book ], wp_list_pluck( $exporter->get_ledger( '', '', true ), 'product_id' ) );
		$this->assertSame( [ $book ], wp_list_pluck( $exporter->get_stocks( '2026-03-31', true ), 'product_id' ) );
	}

	/**
	 * Negative numbers are numbers, and formulas are escaped.
	 */
	public function test_write_csv() {
		$handle = fopen( 'php://memory', 'w+' );
		InventoryExporter::write_csv( $handle, [ [ -600, '-45360', '=1+1', 'A "B", C' ] ], [ 'a', 'b', 'c', 'd' ] );
		rewind( $handle );
		$this->assertSame( "a,b,c,d\n-600,-45360,'=1+1,\"A \"\"B\"\", C\"\n", stream_get_contents( $handle ) );
		fclose( $handle );
	}
}
