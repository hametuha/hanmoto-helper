<?php

namespace Hametuha\HanmotoHelper\Models;


use Hametuha\HanmotoHelper\Pattern\Singleton;

/**
 * 取引種別ごとの設定
 *
 * 請求〆日は取引種別から決まるので、在庫変動に個別に入力しなくて済むようにする。
 *
 * @package hanmoto
 */
class ModelTransactionType extends Singleton {

	const TAXONOMY = 'transaction_type';

	/**
	 * Months from the transaction to the closing date, or SAME_DAY.
	 * Empty string means no closing date.
	 */
	const META_CAPTURE_MONTHS = 'capture_months';

	/**
	 * Paid on the spot: closed and realized on the day of the transaction.
	 */
	const SAME_DAY = 'same_day';

	/**
	 * {@inheritdoc}
	 */
	protected function init() {
		add_action( 'edited_' . self::TAXONOMY, [ $this, 'save_term' ] );
		add_action( self::TAXONOMY . '_edit_form_fields', [ $this, 'term_form' ] );
		add_filter( 'manage_edit-' . self::TAXONOMY . '_columns', [ $this, 'add_column' ] );
		add_filter( 'manage_' . self::TAXONOMY . '_custom_column', [ $this, 'render_column' ], 10, 3 );
	}

	/**
	 * Choices of the closing date.
	 *
	 * @return string[]
	 */
	protected function choices() {
		return [
			''             => __( '自動入力しない', 'hanmoto' ),
			self::SAME_DAY => __( '当日精算（実現日も入力）', 'hanmoto' ),
			'0'            => __( '当月末', 'hanmoto' ),
			'1'            => __( '翌月末', 'hanmoto' ),
			'6'            => __( '6ヶ月後月末', 'hanmoto' ),
			'12'           => __( '1年後月末', 'hanmoto' ),
		];
	}

	/**
	 * Add column to the list of transaction types.
	 *
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public function add_column( $columns ) {
		$columns[ self::META_CAPTURE_MONTHS ] = __( '請求〆日', 'hanmoto' );
		return $columns;
	}

	/**
	 * Render column of the list of transaction types.
	 *
	 * @param string $content Column content.
	 * @param string $column  Column name.
	 * @param int    $term_id Term ID.
	 * @return string
	 */
	public function render_column( $content, $column, $term_id ) {
		if ( self::META_CAPTURE_MONTHS !== $column ) {
			return $content;
		}
		$setting = (string) get_term_meta( $term_id, self::META_CAPTURE_MONTHS, true );
		$choices = $this->choices();
		if ( '' === $setting || ! isset( $choices[ $setting ] ) ) {
			return sprintf( '<span style="color: #646970;">%s</span>', esc_html( $choices[''] ) );
		}
		return esc_html( $choices[ $setting ] );
	}

	/**
	 * Save term meta.
	 *
	 * @param int $term_id Term id.
	 * @return void
	 */
	public function save_term( $term_id ) {
		if ( ! wp_verify_nonce( filter_input( INPUT_POST, '_hanmototransactiontypenonce' ), 'update_transaction_type' ) ) {
			return;
		}
		$months = (string) filter_input( INPUT_POST, self::META_CAPTURE_MONTHS );
		if ( array_key_exists( $months, $this->choices() ) ) {
			update_term_meta( $term_id, self::META_CAPTURE_MONTHS, $months );
		}
	}

	/**
	 * Render form field.
	 *
	 * @param \WP_Term $term Term object.
	 * @return void
	 */
	public function term_form( $term ) {
		$current = (string) get_term_meta( $term->term_id, self::META_CAPTURE_MONTHS, true );
		?>
		<tr class="form-field">
			<th><label for="hanmoto-capture-months"><?php esc_html_e( '請求〆日', 'hanmoto' ); ?></label></th>
			<td>
				<?php wp_nonce_field( 'update_transaction_type', '_hanmototransactiontypenonce', false ); ?>
				<select id="hanmoto-capture-months" name="<?php echo esc_attr( self::META_CAPTURE_MONTHS ); ?>">
					<?php foreach ( $this->choices() as $months => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $months ); ?>" <?php selected( $current, (string) $months ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description">
					<?php esc_html_e( 'この取引種別の在庫変動を保存したとき、受注日を起点に請求〆日を自動で入力します。「当日精算」では、実現日にも受注日が入ります。登録済みの日付は変わりません。', 'hanmoto' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Get the setting for an inventory.
	 *
	 * @param int|\WP_Post $inventory Inventory.
	 * @return string One of the keys of choices.
	 */
	protected function get_setting( $inventory ) {
		$terms = get_the_terms( $inventory, self::TAXONOMY );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		return (string) get_term_meta( $terms[0]->term_id, self::META_CAPTURE_MONTHS, true );
	}

	/**
	 * Calculate the closing date of an inventory from its transaction type.
	 *
	 * @param int|\WP_Post $inventory Inventory.
	 * @return string Y-m-d. Empty if the transaction type has no closing date.
	 */
	public function get_capture_at( $inventory ) {
		$post    = get_post( $inventory );
		$setting = $post ? $this->get_setting( $post ) : '';
		if ( self::SAME_DAY === $setting ) {
			return mysql2date( 'Y-m-d', $post->post_date, false );
		}
		if ( ! is_numeric( $setting ) ) {
			return '';
		}
		// 月末日に月数を足すと翌々月にずれることがある（1/31の1ヶ月後 → 3/3）ので、1日から数える。
		$date = new \DateTimeImmutable( mysql2date( 'Y-m-01', $post->post_date, false ) );
		return $date->modify( sprintf( '+%d months', (int) $setting ) )->format( 'Y-m-t' );
	}

	/**
	 * Fill the closing date if it is empty.
	 *
	 * 当日精算の取引は入金も済んでいるので、実現日も同時に入れる。
	 *
	 * @param int $inventory_id Inventory ID.
	 * @return void
	 */
	public function fill_capture_at( $inventory_id ) {
		if ( get_post_meta( $inventory_id, '_capture_at', true ) ) {
			return;
		}
		$capture_at = $this->get_capture_at( $inventory_id );
		if ( ! $capture_at ) {
			return;
		}
		update_post_meta( $inventory_id, '_capture_at', $capture_at );
		if ( self::SAME_DAY === $this->get_setting( $inventory_id ) && ! get_post_meta( $inventory_id, '_realized_at', true ) ) {
			update_post_meta( $inventory_id, '_realized_at', $capture_at );
		}
	}
}
