<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Shared markup for item groups in PDF templates.
 *
 * @package WINV\Includes\Templates
 */

namespace WINV\Includes\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Lays out grouped rows and prints group headers and subscription lines.
 *
 * Templates keep their own row loop. With one plain group nothing extra is printed.
 */
final class ItemGroupPartials {

	/**
	 * Rows to print, in group order, and the group that starts at each row index.
	 *
	 * @param array $prepared   Prepared template data.
	 * @param array $items      Paid rows, used when there are no groups.
	 * @param array $free_items $0 rows, used when there are no groups.
	 * @param bool  $show_free  Whether $0 rows are shown.
	 * @return array{0: array, 1: array<int, array>} Rows, then group starts keyed by row index.
	 */
	public static function layout( array $prepared, array $items, array $free_items, $show_free ) {
		$groups = is_array( $prepared['item_groups'] ?? null ) && ! empty( $prepared['item_groups'] )
			? $prepared['item_groups']
			: array(
				array(
					'kind'       => 'plain',
					'items'      => $items,
					'free_items' => $free_items,
				),
			);

		$rows   = array();
		$starts = array();
		foreach ( $groups as $group ) {
			$group_rows = (array) ( $group['items'] ?? array() );
			if ( $show_free ) {
				$group_rows = array_merge( $group_rows, (array) ( $group['free_items'] ?? array() ) );
			}
			if ( empty( $group_rows ) ) {
				continue;
			}
			if ( 'plain' !== ( $group['kind'] ?? 'plain' ) && '' !== (string) ( $group['title'] ?? '' ) ) {
				$starts[ count( $rows ) ] = $group + array( 'is_rtl' => ! empty( $prepared['is_rtl'] ) );
			}
			$rows = array_merge( $rows, array_values( $group_rows ) );
		}

		return array( $rows, $starts );
	}

	/**
	 * Print the header band for the group that starts at a row index, if any.
	 *
	 * The band is a tinted row: the title, then its interval. Templates that do not show the
	 * brand color keep the fixed neutral tint, so a brand color change leaves them alone.
	 *
	 * @param array<int, array> $starts    Group starts from layout().
	 * @param int               $index     Row index.
	 * @param int               $colspan   Number of product columns.
	 * @param string            $padding_x Horizontal padding, matching the template's item cells.
	 * @param string            $tint      Band background.
	 * @return void
	 */
	public static function group_header_row( array $starts, $index, $colspan, $padding_x = '8px', $tint = '#f5f5f5' ) {
		$group = $starts[ $index ] ?? null;
		if ( ! is_array( $group ) ) {
			return;
		}
		$subtitle = (string) ( $group['subtitle'] ?? '' );
		// RTL documents read the title from the right, with its interval to the left. Each part is
		// isolated, or Latin text on both sides would read as one left-to-right run.
		$dir = empty( $group['is_rtl'] ) ? 'ltr' : 'rtl';
		?>
		<tr>
			<td colspan="<?php echo esc_attr( (string) max( 1, (int) $colspan ) ); ?>" dir="<?php echo esc_attr( $dir ); ?>" style="<?php echo esc_attr( 'padding: 7px ' . $padding_x . '; background: ' . $tint . '; vertical-align: middle; color: #2a2a2a; font-weight: bold; direction: ' . $dir . '; text-align: ' . ( 'rtl' === $dir ? 'right' : 'left' ) . ';' ); ?>" class="fs-body-small">
				<bdi><?php echo esc_html( (string) $group['title'] ); ?></bdi>
				<?php if ( '' !== $subtitle ) : ?>
					<span style="font-weight: normal; color: #6f6f6f;">&nbsp;&nbsp;&nbsp;<bdi><?php echo esc_html( $subtitle ); ?></bdi></span>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Print subscription detail lines as one row of a product description table.
	 *
	 * Templates pass their variant block's style and class, so the lines read as one more
	 * detail block. Detail lines are spaced by line height, not padding, so every gap is equal:
	 * between blocks, between lines of one block, and above the first and below the last.
	 *
	 * @param array  $rows  Detail rows, each with `label` and `value`.
	 * @param string $style CSS for the cell.
	 * @param string $class Cell class.
	 * @return void
	 */
	public static function subscription_meta( $rows, $style = 'padding: 0; color: #6f6f6f; line-height: 1.65;', $class = 'fs-body-small' ) {
		$lines = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$value = (string) ( $row['value'] ?? '' );
			if ( '' === $value ) {
				continue;
			}
			$label   = (string) ( $row['label'] ?? '' );
			$lines[] = esc_html( '' !== $label ? $label . ': ' . $value : $value );
		}
		if ( empty( $lines ) ) {
			return;
		}
		?>
		<tr>
			<td style="<?php echo esc_attr( $style ); ?>" class="<?php echo esc_attr( $class ); ?>">
				<?php echo implode( '<br />', $lines ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each line is escaped above. ?>
			</td>
		</tr>
		<?php
	}
}
