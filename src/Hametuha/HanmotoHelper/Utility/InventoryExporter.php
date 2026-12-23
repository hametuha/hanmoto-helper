<?php

namespace Hametuha\HanmotoHelper\Utility;


use Hametuha\HanmotoHelper\Models\ModelInventory;

/**
 * Build rows of the inventory ledger for accounting and stocktaking.
 *
 * @package hanmoto
 */
class InventoryExporter {

	/**
	 * Columns of the ledger.
	 */
	const LEDGER_COLUMNS = [
		'id',
		'date',
		'status',
		'product_id',
		'isbn',
		'title',
		'transaction_type',
		'supplier_id',
		'supplier',
		'event_id',
		'event',
		'amount',
		'unit_price',
		'margin',
		'vat',
		'total',
		'total_with_tax',
		'capture_at',
		'applied_at',
		'realized_at',
	];

	/**
	 * Columns of the stock.
	 */
	const STOCK_COLUMNS = [
		'product_id',
		'isbn',
		'title',
		'total_in',
		'total_out',
		'stock',
	];

	/**
	 * Get rows of the ledger. Both dates are included.
	 *
	 * @param string $start     Y-m-d. Empty means no limit.
	 * @param string $end       Y-m-d. Empty means no limit.
	 * @param bool   $isbn_only If true, only products with ISBN.
	 * @return array[]
	 */
	public function get_ledger( $start = '', $end = '', $isbn_only = false ) {
		return array_map( [ $this, 'to_ledger_row' ], $this->get_inventories( $start, $end, $isbn_only ) );
	}

	/**
	 * Get stock of each product at the end of the date.
	 *
	 * @param string $date      Y-m-d.
	 * @param bool   $isbn_only If true, only products with ISBN.
	 * @return array[]
	 */
	public function get_stocks( $date, $isbn_only = false ) {
		$stocks = [];
		foreach ( $this->get_inventories( '', $date, $isbn_only ) as $post ) {
			$product_id = $post->post_parent;
			if ( ! isset( $stocks[ $product_id ] ) ) {
				$stocks[ $product_id ] = array_merge( $this->product_columns( $product_id ), [
					'total_in'  => 0,
					'total_out' => 0,
					'stock'     => 0,
				] );
			}
			$amount = (int) get_post_meta( $post->ID, '_amount', true );
			$stocks[ $product_id ][ 0 < $amount ? 'total_in' : 'total_out' ] += abs( $amount );
			$stocks[ $product_id ]['stock']                                  += $amount;
		}
		ksort( $stocks );
		return array_values( $stocks );
	}

	/**
	 * Write rows as CSV.
	 *
	 * Numbers are kept as is. Other values which spreadsheets take as a formula are escaped.
	 *
	 * @param resource $handle  File handle.
	 * @param array[]  $rows    Rows to write.
	 * @param string[] $columns Header.
	 * @return void
	 */
	public static function write_csv( $handle, $rows, $columns ) {
		fputcsv( $handle, $columns, ',', '"', '' );
		foreach ( $rows as $row ) {
			fputcsv( $handle, array_map( function ( $value ) {
				return ( ! is_numeric( $value ) && preg_match( '/\A[=+\-@\t\r]/', $value ) ) ? "'" . $value : $value;
			}, $row ), ',', '"', '' );
		}
	}

	/**
	 * Get inventories in the period.
	 *
	 * @param string $start     Y-m-d.
	 * @param string $end       Y-m-d.
	 * @param bool   $isbn_only If true, only products with ISBN.
	 * @return \WP_Post[]
	 */
	private function get_inventories( $start, $end, $isbn_only ) {
		$args       = [
			'post_type'      => 'inventory',
			// Scheduled ones are counted as same as ModelInventory::get_stock().
			'post_status'    => [ 'publish', 'future' ],
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'orderby'        => [
				'date' => 'ASC',
				'ID'   => 'ASC',
			],
		];
		$date_query = array_filter( [
			'after'  => $start ? $start . ' 00:00:00' : '',
			'before' => $end ? $end . ' 23:59:59' : '',
		] );
		if ( $date_query ) {
			$args['date_query'] = [ array_merge( $date_query, [ 'inclusive' => true ] ) ];
		}
		$query = new \WP_Query( $args );
		// Load products and events at once, because the query caches only inventories.
		$related = [];
		foreach ( $query->posts as $post ) {
			$related[] = $post->post_parent;
			$related[] = (int) get_post_meta( $post->ID, '_group', true );
		}
		_prime_post_caches( array_unique( array_filter( $related ) ), false, true );
		if ( ! $isbn_only ) {
			return $query->posts;
		}
		return array_values( array_filter( $query->posts, function ( $post ) {
			return '' !== $this->product_columns( $post->post_parent )['isbn'];
		} ) );
	}

	/**
	 * Convert inventory to a row.
	 *
	 * Amount is signed: plus is incoming and minus is outgoing.
	 * Totals are signed in the opposite way: plus is sales and minus is return.
	 *
	 * @param \WP_Post $post Inventory.
	 * @return array
	 */
	private function to_ledger_row( $post ) {
		$model    = ModelInventory::get_instance();
		$event_id = (int) get_post_meta( $post->ID, '_group', true );
		$vat      = get_post_meta( $post->ID, '_vat', true );
		$row      = array_merge( [
			'id'               => $post->ID,
			'date'             => mysql2date( 'Y-m-d', $post->post_date ),
			'status'           => $post->post_status,
			'transaction_type' => $this->term_column( $post, 'transaction_type', 'name' ),
			'supplier_id'      => $this->term_column( $post, 'supplier', 'term_id' ),
			'supplier'         => $this->term_column( $post, 'supplier', 'name' ),
			'event_id'         => $event_id ?: '',
			'event'            => $event_id ? $this->raw_title( $event_id ) : '',
			'amount'           => (int) get_post_meta( $post->ID, '_amount', true ),
			'unit_price'       => get_post_meta( $post->ID, '_unit_price', true ),
			'margin'           => get_post_meta( $post->ID, '_margin', true ),
			// Empty means 10%, see get_tax_total().
			'vat'              => is_numeric( $vat ) ? $vat : 10,
			// Rounded by row, as same as the delivery slip.
			'total'            => (int) round( $model->get_total( $post ) ),
			'total_with_tax'   => (int) round( $model->get_tax_total( $post ) ),
			'capture_at'       => get_post_meta( $post->ID, '_capture_at', true ),
			'applied_at'       => get_post_meta( $post->ID, '_applied_at', true ),
			'realized_at'      => get_post_meta( $post->ID, '_realized_at', true ),
		], $this->product_columns( $post->post_parent ) );
		return array_merge( array_flip( self::LEDGER_COLUMNS ), $row );
	}

	/**
	 * Get columns of the product.
	 *
	 * @param int $product_id Product ID. 0 if not set.
	 * @return array
	 */
	private function product_columns( $product_id ) {
		return [
			'product_id' => $product_id ?: '',
			'isbn'       => $product_id ? get_post_meta( $product_id, 'hanmoto_isbn', true ) : '',
			'title'      => $product_id ? $this->raw_title( $product_id ) : '',
		];
	}

	/**
	 * Get title without HTML entities.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function raw_title( $post_id ) {
		return html_entity_decode( (string) get_post_field( 'post_title', $post_id, 'raw' ), ENT_QUOTES );
	}

	/**
	 * Get term field. Empty if not set.
	 *
	 * @param \WP_Post $post     Inventory.
	 * @param string   $taxonomy Taxonomy name.
	 * @param string   $field    Field of the term.
	 * @return string
	 */
	private function term_column( $post, $taxonomy, $field ) {
		$terms = get_the_terms( $post, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		return html_entity_decode( implode( '|', wp_list_pluck( $terms, $field ) ), ENT_QUOTES );
	}
}
