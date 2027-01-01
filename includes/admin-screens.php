<?php
/**
 * wp-admin: Screens editor and list.
 */

defined( 'ABSPATH' ) || exit;

function cmb_enqueue_admin_media() {
	wp_enqueue_media();
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'cmb-admin', CMB_URL . 'assets/admin.js', array( 'jquery', 'wp-color-picker' ), CMB_VERSION, true );
}

add_action(
	'admin_enqueue_scripts',
	function () {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		if ( in_array( $screen->post_type, array( 'cmb_screen', 'cmb_item' ), true ) && 'post' === $screen->base
			|| false !== strpos( $screen->id, 'cmb-settings' ) ) {
			cmb_enqueue_admin_media();
		}
	}
);

add_action(
	'add_meta_boxes_cmb_screen',
	function () {
		add_meta_box( 'cmb_screen_box', __( 'What this screen shows', 'concession-menu-board' ), 'cmb_render_screen_box', 'cmb_screen', 'normal', 'high' );
	}
);

// Give screens a short, typeable address by default.
add_filter(
	'enter_title_here',
	function ( $text, $post ) {
		return 'cmb_screen' === $post->post_type ? __( 'Screen name, e.g. Football Menu', 'concession-menu-board' ) : $text;
	},
	10,
	2
);

function cmb_render_screen_box( $post ) {
	wp_nonce_field( 'cmb_save_screen', 'cmb_screen_nonce' );
	$c        = cmb_get_screen_config( $post );
	$sections = cmb_get_categories();
	?>
	<?php if ( 'publish' === $post->post_status ) : ?>
		<p style="font-size:14px">
			<strong><?php esc_html_e( 'Address for the TV:', 'concession-menu-board' ); ?></strong>
			<a href="<?php echo esc_url( cmb_screen_url( $post ) ); ?>" target="_blank"><code><?php echo esc_html( cmb_screen_url( $post ) ); ?></code></a>
			<br /><span class="description"><?php esc_html_e( 'Point the Raspberry Pi at this address once. Changes you make here show on the TV within a few seconds.', 'concession-menu-board' ); ?></span>
		</p>
	<?php endif; ?>
	<table class="form-table" role="presentation">
		<tr>
			<th><?php esc_html_e( 'Type', 'concession-menu-board' ); ?></th>
			<td>
				<label><input type="radio" name="cmb_screen_type" value="menu" <?php checked( $c['type'], 'menu' ); ?> /> <?php esc_html_e( 'Menu and prices', 'concession-menu-board' ); ?></label><br />
				<label><input type="radio" name="cmb_screen_type" value="media" <?php checked( $c['type'], 'media' ); ?> /> <?php esc_html_e( 'Photos and videos', 'concession-menu-board' ); ?></label>
			</td>
		</tr>
		<tr class="cmb-for-menu">
			<th><label for="cmb_headline"><?php esc_html_e( 'Headline', 'concession-menu-board' ); ?></label></th>
			<td><input type="text" class="regular-text" id="cmb_headline" name="cmb_headline" value="<?php echo esc_attr( $c['headline'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Concessions', 'concession-menu-board' ); ?>" />
			<p class="description"><?php esc_html_e( 'Shown next to the logo. Leave blank for none. Not used on screens with pictures, which have a footer instead.', 'concession-menu-board' ); ?></p></td>
		</tr>
		<tr class="cmb-for-menu">
			<th><?php esc_html_e( 'Pictures', 'concession-menu-board' ); ?></th>
			<td>
				<?php foreach ( cmb_menu_photo_layouts() as $key => $label ) : ?>
					<label><input type="radio" name="cmb_menu_photos" value="<?php echo esc_attr( $key ); ?>" <?php checked( $c['menu_photos'], $key ); ?> /> <?php echo esc_html( $label ); ?></label><br />
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Uses the item photos. Sold-out items and items with no photo are left out of the pictures.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<tr class="cmb-for-menu">
			<th><?php esc_html_e( 'Footer', 'concession-menu-board' ); ?></th>
			<td>
				<?php foreach ( cmb_screen_footers() as $key => $label ) : ?>
					<label><input type="radio" name="cmb_footer" value="<?php echo esc_attr( $key ); ?>" <?php checked( $c['footer'], $key ); ?> /> <?php echo esc_html( $label ); ?></label><br />
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Only for screens with pictures.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Sections', 'concession-menu-board' ); ?></th>
			<td>
				<?php foreach ( $sections as $s ) : ?>
					<label style="display:inline-block;min-width:12em"><input type="checkbox" name="cmb_section_ids[]" value="<?php echo esc_attr( $s['id'] ); ?>" <?php checked( in_array( $s['id'], $c['section_ids'], true ) ); ?> /> <?php echo esc_html( $s['name'] ); ?></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'None ticked = all sections. Use this to split the menu across two screens. For a photo screen, this limits which item photos appear.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Sold-out items', 'concession-menu-board' ); ?></th>
			<td>
				<label><input type="radio" name="cmb_sold_out_mode" value="mark" <?php checked( $c['sold_out_mode'], 'mark' ); ?> /> <?php esc_html_e( 'Show crossed out with a SOLD OUT label', 'concession-menu-board' ); ?></label><br />
				<label><input type="radio" name="cmb_sold_out_mode" value="hide" <?php checked( $c['sold_out_mode'], 'hide' ); ?> /> <?php esc_html_e( 'Hide them', 'concession-menu-board' ); ?></label>
			</td>
		</tr>
		<tr class="cmb-for-media">
			<th><?php esc_html_e( 'Photos and videos', 'concession-menu-board' ); ?></th>
			<td>
				<div class="cmb-media-field" data-multiple="1" data-library="">
					<input type="hidden" name="cmb_media_ids" class="cmb-media-ids" value="<?php echo esc_attr( implode( ',', $c['media_ids'] ) ); ?>" />
					<div class="cmb-media-preview" style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">
						<?php foreach ( $c['media_ids'] as $att_id ) : ?>
							<?php echo cmb_media_thumb_html( $att_id ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button cmb-media-pick"><?php esc_html_e( 'Choose photos and videos', 'concession-menu-board' ); ?></button>
					<button type="button" class="button-link cmb-media-clear"><?php esc_html_e( 'Clear', 'concession-menu-board' ); ?></button>
				</div>
				<p class="description"><?php esc_html_e( 'Plays in this order. Videos play to the end (muted); photos stay up for the time below. MP4 (H.264) videos work best on a Raspberry Pi.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<tr class="cmb-for-media">
			<th><?php esc_html_e( 'Item photos', 'concession-menu-board' ); ?></th>
			<td class="cmb-switches">
				<label class="cmb-switch"><input type="checkbox" name="cmb_item_photos" value="1" <?php checked( $c['item_photos'] ); ?> /><span></span> <?php esc_html_e( 'Item photos', 'concession-menu-board' ); ?></label>
				<label class="cmb-switch"><input type="checkbox" name="cmb_photo_captions" value="1" <?php checked( $c['photo_captions'] ); ?> /><span></span> <?php esc_html_e( 'Name', 'concession-menu-board' ); ?></label>
				<label class="cmb-switch"><input type="checkbox" name="cmb_photo_prices" value="1" <?php checked( $c['photo_prices'] ); ?> /><span></span> <?php esc_html_e( 'Show price with name', 'concession-menu-board' ); ?></label>
				<p class="description"><?php esc_html_e( 'Item photos: mix menu item photos in with the photos and videos above (sold-out items are skipped).', 'concession-menu-board' ); ?></p>
				<style>
					.cmb-switches .cmb-switch{display:flex;align-items:center;gap:10px;margin:0 0 10px;font-size:14px;cursor:pointer}
					.cmb-switch input{position:absolute;opacity:0;width:1px;height:1px}
					.cmb-switch span{position:relative;width:40px;height:22px;border-radius:11px;background:#c3c4c7;transition:background .15s;flex:0 0 auto}
					.cmb-switch span:after{content:"";position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:transform .15s}
					.cmb-switch input:checked+span{background:#2a5335}
					.cmb-switch input:checked+span:after{transform:translateX(18px)}
					.cmb-switch input:focus-visible+span{box-shadow:0 0 0 2px #2271b1}
				</style>
			</td>
		</tr>
		<tr class="cmb-for-media">
			<th><?php esc_html_e( 'Motion', 'concession-menu-board' ); ?></th>
			<td><label><input type="checkbox" name="cmb_photo_zoom" value="1" <?php checked( $c['photo_zoom'] ); ?> /> <?php esc_html_e( 'Slowly zoom in on each photo while it is shown', 'concession-menu-board' ); ?></label></td>
		</tr>
		<tr class="cmb-for-media">
			<th><label for="cmb_transition"><?php esc_html_e( 'Transition', 'concession-menu-board' ); ?></label></th>
			<td><select id="cmb_transition" name="cmb_transition">
				<?php foreach ( cmb_transitions() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $c['transition'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description"><?php esc_html_e( 'How one photo changes to the next. Random mix uses fades, slides, zooms and wipes in a random order.', 'concession-menu-board' ); ?></p></td>
		</tr>
		<tr class="cmb-for-media">
			<th><label for="cmb_slide_seconds"><?php esc_html_e( 'Seconds per photo', 'concession-menu-board' ); ?></label></th>
			<td><input type="number" min="2" max="600" id="cmb_slide_seconds" name="cmb_slide_seconds" value="<?php echo esc_attr( $c['slide_seconds'] ); ?>" class="small-text" /></td>
		</tr>
	</table>
	<?php
}

function cmb_media_thumb_html( $att_id ) {
	$mime = (string) get_post_mime_type( $att_id );
	if ( 0 === strpos( $mime, 'video/' ) ) {
		return '<span style="width:80px;height:80px;display:flex;align-items:center;justify-content:center;background:#222;color:#fff;font-size:11px;text-align:center;overflow:hidden">▶ ' . esc_html( get_the_title( $att_id ) ) . '</span>';
	}
	$src = wp_get_attachment_image_url( $att_id, 'thumbnail' );
	return $src ? '<img src="' . esc_url( $src ) . '" width="80" height="80" style="object-fit:cover" alt="" />' : '';
}

add_action(
	'save_post_cmb_screen',
	function ( $post_id ) {
		if ( ! isset( $_POST['cmb_screen_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['cmb_screen_nonce'] ), 'cmb_save_screen' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( CMB_CAP_EDIT ) ) {
			return;
		}
		$type = isset( $_POST['cmb_screen_type'] ) && 'media' === $_POST['cmb_screen_type'] ? 'media' : 'menu';
		update_post_meta( $post_id, '_cmb_screen_type', $type );
		update_post_meta( $post_id, '_cmb_headline', isset( $_POST['cmb_headline'] ) ? sanitize_text_field( wp_unslash( $_POST['cmb_headline'] ) ) : '' );
		update_post_meta( $post_id, '_cmb_section_ids', isset( $_POST['cmb_section_ids'] ) ? array_map( 'absint', (array) $_POST['cmb_section_ids'] ) : array() );
		update_post_meta( $post_id, '_cmb_sold_out_mode', isset( $_POST['cmb_sold_out_mode'] ) && 'hide' === $_POST['cmb_sold_out_mode'] ? 'hide' : 'mark' );
		update_post_meta( $post_id, '_cmb_menu_photos', cmb_menu_photos( isset( $_POST['cmb_menu_photos'] ) ? sanitize_key( wp_unslash( $_POST['cmb_menu_photos'] ) ) : '' ) );
		update_post_meta( $post_id, '_cmb_footer', cmb_screen_footer( isset( $_POST['cmb_footer'] ) ? sanitize_key( wp_unslash( $_POST['cmb_footer'] ) ) : '' ) );
		$media = isset( $_POST['cmb_media_ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['cmb_media_ids'] ) ) ) ) ) : array();
		update_post_meta( $post_id, '_cmb_media_ids', array_values( $media ) );
		update_post_meta( $post_id, '_cmb_item_photos', empty( $_POST['cmb_item_photos'] ) ? 0 : 1 );
		update_post_meta( $post_id, '_cmb_photo_captions', empty( $_POST['cmb_photo_captions'] ) ? '0' : '1' );
		update_post_meta( $post_id, '_cmb_photo_prices', empty( $_POST['cmb_photo_prices'] ) ? '0' : '1' );
		update_post_meta( $post_id, '_cmb_transition', cmb_screen_transition( isset( $_POST['cmb_transition'] ) ? sanitize_key( wp_unslash( $_POST['cmb_transition'] ) ) : 'random' ) );
		update_post_meta( $post_id, '_cmb_photo_zoom', empty( $_POST['cmb_photo_zoom'] ) ? '0' : '1' );
		$secs = isset( $_POST['cmb_slide_seconds'] ) ? (int) $_POST['cmb_slide_seconds'] : 8;
		update_post_meta( $post_id, '_cmb_slide_seconds', min( 600, max( 2, $secs ) ) );
	},
	20
);

add_filter(
	'manage_cmb_screen_posts_columns',
	function ( $cols ) {
		unset( $cols['date'] );
		$cols['cmb_type'] = __( 'Shows', 'concession-menu-board' );
		$cols['cmb_url']  = __( 'Address for the TV', 'concession-menu-board' );
		return $cols;
	}
);

add_action(
	'manage_cmb_screen_posts_custom_column',
	function ( $col, $post_id ) {
		$post = get_post( $post_id );
		if ( 'cmb_type' === $col ) {
			$c = cmb_get_screen_config( $post );
			echo esc_html( 'media' === $c['type'] ? __( 'Photos and videos', 'concession-menu-board' ) : __( 'Menu', 'concession-menu-board' ) );
		}
		if ( 'cmb_url' === $col && 'publish' === $post->post_status ) {
			$url = cmb_screen_url( $post );
			echo '<a href="' . esc_url( $url ) . '" target="_blank"><code>' . esc_html( $url ) . '</code></a>';
		}
	},
	10,
	2
);
