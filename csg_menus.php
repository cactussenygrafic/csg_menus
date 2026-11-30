<?php
/**
 * Plugin Name: Menus & Popups
 * Description: Megamenús y paneles offcanvas con layouts editables en la Biblioteca Divi.
 * Version: 0.4.29
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Cactus Seny Gràfic
 */

defined( 'ABSPATH' ) || exit;

final class CSG_Menus {
	const TYPE = 'csg_menu';
	private const PANEL_TYPES = array( 'mega' => 'Megamenú', 'drawer' => 'Offcanvas', 'modal' => 'Modal' );
	const LEGACY_TYPE = 'csg_divi_panel';
	const META = '_csg_divi_panel';
	const LIBRARY = 'et_pb_layout';
	const VERSION = '0.4.29';

	private static $panels = array();
	private static $layouts = array();

	public static function boot() {
		add_filter( 'get_user_option_screen_layout_' . self::TYPE, static function () { return 1; } );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'list_columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'list_cell' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'migrate_post_type' ), 11 );
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_list' ) );
		add_action( 'edit_form_advanced', array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_csg_divi_menu_layout', array( __CLASS__, 'create_layout' ) );
		add_action( 'admin_menu', array( __CLASS__, 'settings_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'wp_ajax_csg_menus_search', array( __CLASS__, 'search_content' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'wp', array( __CLASS__, 'discover' ), -1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'prepare' ), 30 );
		add_action( 'wp_footer', array( __CLASS__, 'output' ), 5 );
	}

	public static function migrate_post_type() {
		if ( get_option( 'csg_menus_post_type_migrated' ) ) {
			return;
		}

		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", self::LEGACY_TYPE ) );
		if ( $wpdb->last_error ) {
			return;
		}

		// Keep IDs, statuses, dates and post meta without running editor save hooks.
		$updated = $wpdb->update( $wpdb->posts, array( 'post_type' => self::TYPE ), array( 'post_type' => self::LEGACY_TYPE ), array( '%s' ), array( '%s' ) );
		if ( false === $updated ) {
			return;
		}

		foreach ( $ids as $id ) {
			clean_post_cache( (int) $id );
		}
		update_option( 'csg_menus_post_type_migrated', 1 );
	}

	public static function redirect_legacy_list() {
		global $pagenow;
		if ( 'edit.php' === $pagenow && self::LEGACY_TYPE === ( $_GET['post_type'] ?? '' ) ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::TYPE ) );
			exit;
		}
	}

	public static function register() {
		register_post_type( self::TYPE, array(
			'labels' => array( 'name' => 'Menus & Popups', 'singular_name' => 'Panel de menú', 'add_new_item' => 'Añadir panel de menú', 'edit_item' => 'Editar panel de menú' ),
			'show_ui' => true,
			'public' => false,
			'supports' => array( 'title' ),
			'menu_icon' => 'dashicons-menu-alt3',
			'capability_type' => 'page',
			'map_meta_cap' => true,
		) );
	}

	public static function list_columns( $columns ) {
		$columns = array_diff_key( $columns, array( 'date' => true ) )
			+ array( 'csg_type' => 'Tipo', 'csg_trigger' => 'Activador', 'csg_layout' => 'Layout Divi' )
			+ array_intersect_key( $columns, array( 'date' => true ) );
		return $columns;
	}

	public static function list_cell( $column, $id ) {
		if ( ! in_array( $column, array( 'csg_type', 'csg_trigger', 'csg_layout' ), true ) ) {
			return;
		}
		$config = self::config( $id );

		if ( 'csg_type' === $column ) {
			echo esc_html( self::PANEL_TYPES[ $config['type'] ] ?? '—' );
			return;
		}

		if ( 'csg_layout' === $column ) {
			$layout = get_post( $config['layout'] ?: -1 );
			if ( ! $layout || self::LIBRARY !== $layout->post_type || 'trash' === $layout->post_status ) {
				echo 'Sin layout';
				return;
			}
			$url = get_edit_post_link( $layout->ID, 'raw' );
			if ( $url ) {
				printf( '<a class="button" href="%s" aria-label="%s">Abrir layout</a>', esc_url( $url ), esc_attr( 'Abrir layout Divi: ' . get_the_title( $layout ) ) );
			} else {
				echo esc_html( get_the_title( $layout ) );
			}
			return;
		}

		if ( 'modal' === $config['type'] && 'scroll' === $config['activation'] ) {
			echo esc_html( 'Al bajar ' . number_format_i18n( $config['scroll_offset'] ) . ' px' );
			return;
		}
		if ( 'modal' === $config['type'] && 'time' === $config['activation'] ) {
			echo esc_html( 'Tras ' . number_format_i18n( $config['auto_delay'] / 1000, $config['auto_delay'] % 1000 ? 2 : 0 ) . ' s' );
			return;
		}

		$triggers = array_filter( array( $config['trigger'], $config['selector'] ) );
		if ( ! $triggers ) {
			echo 'Sin activador';
			return;
		}
		echo esc_html( 'mega' === $config['type'] && 'hover' === $config['mode'] ? 'Hover' : 'Click' );
		foreach ( $triggers as $trigger ) {
			printf( ' <code>%s</code>', esc_html( $trigger ) );
		}
	}

	private static function defaults() {
		return array( 'layout' => 0, 'modal_overlay' => null, 'overlay_color' => '#000000', 'overlay_alpha' => 53, 'type' => 'mega', 'trigger' => '', 'activation' => 'link', 'scroll_offset' => 400, 'auto_delay' => 3000, 'selector' => '', 'mode' => 'hover', 'side' => 'right', 'size' => 'custom', 'page' => 0, 'limit_content' => 0, 'include_content' => array(), 'exclude_enabled' => 0, 'exclude_content' => array(), 'animation' => 'default', 'duration' => 0, 'motion_delay' => 0, 'ease' => 'default', 'distance' => 0, 'clip_edge' => 'auto', 'zoom_scale' => 94, 'close_outside' => 1, 'close_inside' => 1, 'close_exterior' => 0, 'close_id' => '', 'close_method' => '', 'close_position' => '', 'close_selector' => '', 'close_icon' => 'cross', 'close_color' => '', 'close_media' => 0 );
	}

	public static function settings( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'enabled' => empty( $input['enabled'] ) ? 0 : 1,
			'breakpoint' => min( 1600, max( 320, absint( $input['breakpoint'] ?? 980 ) ) ),
			'delay' => self::time_value( $input, 'delay', 180, 0, 1000 ),
			'animation' => self::animation( $input['animation'] ?? 'default' ),
			'duration' => self::time_value( $input, 'duration', 240, 120, 2000 ),
			'header_mode' => self::choice( $input['header_mode'] ?? '', array( 'theme', 'fixed', 'absolute_fixed' ), 'theme' ),
			'header_offset' => min( 3000, absint( $input['header_offset'] ?? 120 ) ),
			'header_offset_mobile' => min( 3000, absint( $input['header_offset_mobile'] ?? 80 ) ),
			'burger' => self::media_id( $input['burger'] ?? 0, true ),
			'ease' => self::choice( $input['ease'] ?? '', array_keys( self::eases() ), 'smooth' ),
			'backdrop' => empty( $input['backdrop'] ) ? 0 : 1,
		);
	}

	private static function time_value( $input, $key, $default, $min, $max ) {
		$seconds = $input[ $key . '_seconds' ] ?? null;
		$value = is_numeric( $seconds ) ? (int) round( (float) $seconds * 1000 ) : absint( $input[ $key ] ?? $default );
		return min( $max, max( $min, $value ) );
	}

	private static function time_range( $group, $key, $id, $value, $min, $max, $inherit = false ) {
		?>
		<div class="csg-dm-time">
			<input type="range" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $group . '[' . $key . '_seconds]' ); ?>"
				min="<?php echo esc_attr( $min / 1000 ); ?>" max="<?php echo esc_attr( $max / 1000 ); ?>" step="0.01" value="<?php echo esc_attr( $value / 1000 ); ?>"
				data-csg-time <?php echo $inherit ? 'data-inherit' : ''; ?>>
			<output for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $inherit && ! $value ? 'Ajuste general' : number_format_i18n( $value / 1000, $value % 100 ? 2 : 1 ) . ' s' ); ?></output>
		</div>
		<?php
	}

	private static function options() {
		return self::settings( get_option( 'csg_divi_menu_settings', array( 'enabled' => 1, 'backdrop' => 1 ) ) );
	}

	public static function admin_assets() {
		$screen = get_current_screen();
		if ( ! $screen || ( ! ( 'post' === $screen->base && self::TYPE === $screen->post_type ) && false === strpos( $screen->id, 'csg-divi-menu-settings' ) ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'csg-divi-menus-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), self::VERSION );
		wp_enqueue_style( 'csg-divi-menus-preview', plugins_url( 'assets/menus.css', __FILE__ ), array(), self::VERSION );
		$dependencies = array();
		if ( 'post' === $screen->base && self::TYPE === $screen->post_type ) {
			wp_enqueue_style( 'csg-menus-select2', plugins_url( 'assets/select2/select2.min.css', __FILE__ ), array(), '4.1.0' );
			wp_enqueue_script( 'csg-menus-select2', plugins_url( 'assets/select2/select2.min.js', __FILE__ ), array( 'jquery' ), '4.1.0', true );
			$dependencies[] = 'csg-menus-select2';
		}
		wp_enqueue_script( 'csg-divi-menus-admin', plugins_url( 'assets/admin.js', __FILE__ ), $dependencies, self::VERSION, true );
	}

	private static function choice( $value, $allowed, $default ) {
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	private static function media_id( $id, $burger = false ) {
		$id = absint( $id );
		$allowed = $burger ? array( 'image/png', 'image/svg+xml' ) : array( 'image/png', 'image/svg+xml', 'image/webp', 'image/jpeg', 'image/gif' );
		return 'attachment' === get_post_type( $id ) && in_array( get_post_mime_type( $id ), $allowed, true ) ? $id : 0;
	}

	private static function media_field( $name, $id, $burger = false ) {
		$url = $id ? wp_get_attachment_url( $id ) : '';
		?>
		<div class="csg-dm-media" data-burger="<?php echo $burger ? '1' : '0'; ?>">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $id ); ?>">
			<img alt="" <?php if ( $url ) : ?>src="<?php echo esc_url( $url ); ?>"<?php else : ?>hidden<?php endif; ?>>
			<button type="button" class="button" data-media-pick>Elegir imagen</button>
			<button type="button" class="button" data-media-clear <?php echo $url ? '' : 'hidden'; ?>>Quitar</button>
			<span role="status"></span>
		</div>
		<?php
	}

	private static function eases() {
		return array( 'smooth' => 'Suave', 'ease-out' => 'Desaceleración', 'ease-in-out' => 'Acelera y desacelera', 'linear' => 'Lineal', 'spring' => 'Rebote leve' );
	}

	private static function ease_css( $ease ) {
		return array( 'smooth' => 'cubic-bezier(.2,.75,.25,1)', 'spring' => 'cubic-bezier(.25,1.45,.5,1)' )[ $ease ] ?? $ease;
	}

	private static function ease_field( $name, $value, $inherit = false ) {
		$choices = $inherit ? array( 'default' => 'Usar ajuste general' ) + self::eases() : self::eases();
		echo '<select id="csg-ease" name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" data-css="' . esc_attr( self::ease_css( $key ) ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	private static function animations() {
		return array( 'default' => 'Automática', 'none' => 'Sin animación', 'fade' => 'Fundido', 'slide' => 'Deslizamiento', 'reveal' => 'Aparición suave', 'clip' => 'Revelado por recorte', 'zoom' => 'Escala con fundido' );
	}

	private static function animation( $value ) {
		return is_string( $value ) && isset( self::animations()[ $value ] ) ? $value : 'default';
	}

	private static function animation_field( $name, $selected, $show_stage = true ) {
		$options = self::options();
		?>
		<div class="csg-dm-animation-field" data-default-animation="<?php echo esc_attr( $options['animation'] ); ?>" style="--csg-dm-duration:<?php echo esc_attr( $options['duration'] ); ?>ms">
			<select id="csg-animation" name="<?php echo esc_attr( $name ); ?>" data-csg-animation-choice>
				<?php foreach ( self::animations() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>><?php echo esc_html( 'default' === $value && 'csg_panel[animation]' === $name ? 'Usar ajuste general' : $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php if ( $show_stage ) : ?><button type="button" class="button button-secondary" data-csg-preview>Reproducir animación</button>
			<?php self::preview_stage(); endif; ?>
		</div>
		<?php
	}

	private static function preview_stage() {
		?>
		<div class="csg-dm-preview-stage">
			<div class="csg-dm-preview-nav"><button type="button" data-preview-trigger aria-expanded="false" aria-controls="csg-dm-preview-panel">Abrir menú</button></div>
			<div class="csg-dm-preview-page" aria-hidden="true"><i></i><i></i><i></i></div>
			<div class="csg-dm-preview-panel" id="csg-dm-preview-panel" data-type="mega" tabindex="-1" hidden>
				<button type="button" class="csg-dm-preview-close csg-dm-preview-close-out" aria-label="Cerrar desde fuera" hidden>×</button>
				<button type="button" class="csg-dm-preview-close csg-dm-preview-close-in" aria-label="Cerrar desde dentro" hidden>×</button>
				<p class="csg-dm-preview-title">Panel de ejemplo</p>
				<div class="csg-dm-preview-lines" aria-hidden="true"><i></i><i></i></div>
			</div>
		</div>
		<?php
	}

	public static function register_settings() {
		register_setting( 'csg_divi_menus', 'csg_divi_menu_settings', array( 'sanitize_callback' => array( __CLASS__, 'settings' ) ) );
	}

	public static function settings_menu() {
		add_submenu_page( 'edit.php?post_type=' . self::TYPE, 'Ajustes de Menus & Popups', 'Ajustes', 'manage_options', 'csg-divi-menu-settings', array( __CLASS__, 'settings_page' ) );
	}

	public static function settings_page() {
		$options = self::options();
		?>
		<div class="wrap csg-dm-settings"><h1>Ajustes de Menus &amp; Popups</h1><p>Configura el comportamiento que se aplica a los paneles del sitio.</p>
		<form method="post" action="options.php">
		<?php settings_fields( 'csg_divi_menus' ); ?>
		<table class="form-table"><tbody>
		<?php foreach ( array( 'enabled' => 'Activar los paneles', 'breakpoint' => 'Ancho máximo de móvil (px)', 'header_offset' => 'Umbral de cabecera en escritorio (px)', 'header_offset_mobile' => 'Umbral de cabecera en móvil (px)', 'duration' => 'Duración de la animación (s)', 'delay' => 'Espera antes de cerrar al salir (s)', 'backdrop' => 'Oscurecer el fondo del offcanvas' ) as $key => $label ) : ?>
			<tr data-csg-condition="<?php echo esc_attr( in_array( $key, array( 'header_offset', 'header_offset_mobile' ), true ) ? 'header-offset' : ( 'duration' === $key ? 'motion' : 'always' ) ); ?>"><th scope="row"><label for="csg-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td>
			<?php if ( in_array( $key, array( 'enabled', 'backdrop' ), true ) ) : ?>
				<input type="checkbox" id="csg-<?php echo esc_attr( $key ); ?>" name="csg_divi_menu_settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $options[ $key ], 1 ); ?>>
			<?php elseif ( in_array( $key, array( 'duration', 'delay' ), true ) ) : ?>
				<?php self::time_range( 'csg_divi_menu_settings', $key, 'csg-' . $key, $options[ $key ], 'duration' === $key ? 120 : 0, 'duration' === $key ? 2000 : 1000 ); ?>
			<?php else : ?>
				<input type="number" id="csg-<?php echo esc_attr( $key ); ?>" name="csg_divi_menu_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $options[ $key ] ); ?>" min="0" required>
			<?php endif; ?>
			</td></tr>
		<?php endforeach; ?>
		<tr><th scope="row"><label for="csg-animation">Animación general</label></th><td>
		<?php self::animation_field( 'csg_divi_menu_settings[animation]', $options['animation'] ); ?>
		</td></tr>
		<tr data-csg-condition="motion"><th scope="row"><label for="csg-ease">Curva de animación</label></th><td><?php self::ease_field( 'csg_divi_menu_settings[ease]', $options['ease'] ); ?></td></tr>
		<tr><th scope="row"><label for="csg-header-mode">Posición de la cabecera Divi</label></th><td><select id="csg-header-mode" name="csg_divi_menu_settings[header_mode]">
			<?php foreach ( array( 'theme' => 'Usar la configuración de Divi', 'fixed' => 'Siempre fija', 'absolute_fixed' => 'Absoluta y luego fija con animación' ) as $mode => $label ) : ?>
				<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $options['header_mode'], $mode ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></td></tr>
		<tr><th scope="row">Icono de menú móvil</th><td><?php self::media_field( 'csg_divi_menu_settings[burger]', $options['burger'], true ); ?><p class="description">Elige un PNG o un SVG admitido por tu Biblioteca de medios.</p></td></tr>
		</tbody></table>
		<?php submit_button(); ?>
		</form></div>
		<?php
	}

	private static function config( $id ) {
		$stored = get_post_meta( $id, self::META, true );
		$config = wp_parse_args( $stored, self::defaults() );
		unset( $config['visibility'] );
		$config['modal_overlay'] = $config['modal_overlay'] ?? self::options()['backdrop'];
		if ( $config['page'] && ! isset( $stored['limit_content'] ) ) {
			$config['limit_content'] = 1;
			$config['include_content'] = array( (int) $config['page'] );
		}
		return $config;
	}

	private static function content_label( $post ) {
		$type = get_post_type_object( $post->post_type );
		$title = wp_strip_all_tags( get_the_title( $post ) );
		return ( $title ?: 'Sin título (#' . $post->ID . ')' ) . ( $type ? ' · ' . $type->labels->singular_name : '' );
	}

	public static function search_content() {
		check_ajax_referer( 'csg_menus_search', 'nonce' );
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_send_json_error( null, 403 );
		}
		$types = array_diff( get_post_types( array( 'public' => true, 'publicly_queryable' => true ) ), array( 'attachment' ) );
		// WordPress pages are public even though their publicly_queryable flag differs.
		$types[] = 'page';
		$query = new WP_Query( array(
			'post_type' => array_values( $types ),
			'post_status' => 'publish',
			's' => sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ),
			'posts_per_page' => 20,
			'paged' => max( 1, absint( $_GET['page'] ?? 1 ) ),
			'orderby' => array( 'title' => 'ASC', 'ID' => 'ASC' ),
			'ignore_sticky_posts' => true,
		) );
		$results = array();
		foreach ( $query->posts as $post ) {
			$results[] = array( 'id' => (string) $post->ID, 'text' => self::content_label( $post ) );
		}
		wp_send_json( array( 'results' => $results, 'pagination' => array( 'more' => $query->max_num_pages > max( 1, absint( $_GET['page'] ?? 1 ) ) ) ) );
	}

	private static function content_picker( $key, $label, $ids ) {
		?>
		<p><label for="csg-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
		<select id="csg-<?php echo esc_attr( $key ); ?>" name="csg_panel[<?php echo esc_attr( $key ); ?>][]" multiple data-csg-content="<?php echo esc_attr( wp_create_nonce( 'csg_menus_search' ) ); ?>">
			<?php foreach ( $ids as $id ) : $post = get_post( $id ); ?>
				<?php if ( $post ) : ?><option value="<?php echo esc_attr( $id ); ?>" selected><?php echo esc_html( self::content_label( $post ) ); ?></option><?php endif; ?>
			<?php endforeach; ?>
		</select></p>
		<?php
	}

	private static function field_help( $id, $label, $description ) {
		?>
		<span class="csg-dm-field-help">
			<button type="button" aria-label="<?php echo esc_attr( 'Información sobre ' . $label ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>"><span aria-hidden="true">i</span></button>
			<span class="csg-dm-tooltip" id="<?php echo esc_attr( $id ); ?>" role="tooltip"><?php echo esc_html( $description ); ?></span>
		</span>
		<?php
	}

	public static function box( $post ) {
		if ( self::TYPE !== $post->post_type ) {
			return;
		}
		$config = self::config( $post->ID );
		wp_nonce_field( 'csg_divi_menu_save', 'csg_divi_menu_nonce' );
		if ( ! post_type_exists( self::LIBRARY ) || ! has_filter( 'et_builder_render_layout' ) ) {
			echo '<p>Activa Divi 5 para crear y mostrar los layouts de menú.</p>';
		}
		$layouts = get_posts( array( 'post_type' => self::LIBRARY, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		?>
		<div class="csg-dm-editor"><div class="csg-dm-config"><details open><summary>Contenido</summary><div class="csg-dm-content-fields"><p><label for="csg-panel-layout">Layout de la Biblioteca Divi</label><br>
		<select id="csg-panel-layout" name="csg_panel[layout]">
			<option value="0">Seleccionar layout</option>
			<?php foreach ( $layouts as $layout ) : ?>
				<option value="<?php echo esc_attr( $layout->ID ); ?>" <?php selected( $config['layout'], $layout->ID ); ?>><?php echo esc_html( $layout->post_title ); ?></option>
			<?php endforeach; ?>
		</select></p>
		<?php if ( $config['layout'] && current_user_can( 'edit_post', $config['layout'] ) && get_post_type( $config['layout'] ) === self::LIBRARY ) : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( get_edit_post_link( $config['layout'], 'raw' ) ); ?>">Abrir layout en la Biblioteca Divi</a></p>
		<?php elseif ( 'auto-draft' !== $post->post_status && post_type_exists( self::LIBRARY ) ) : ?>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=csg_divi_menu_layout&panel=' . $post->ID ), 'csg_divi_menu_layout_' . $post->ID ) ); ?>">Crear layout inicial y asignarlo</a></p>
		<?php else : ?>
			<p>Guarda el panel para poder crear su layout inicial.</p>
		<?php endif; ?>
		</div>
		<?php
		echo '</details><details><summary>Comportamiento</summary>';
		$choices = array(
			'type' => array( 'Tipo de panel', self::PANEL_TYPES ),
			'mode' => array( 'Apertura del megamenú', array( 'hover' => 'Hover', 'click' => 'Click' ) ),
			'size' => array( 'Tamaño del offcanvas', array( 'custom' => 'Según el layout Divi', 'full' => 'Pantalla completa' ) ),
			'side' => array( 'Entrada del offcanvas', array( 'right' => 'Derecha', 'left' => 'Izquierda', 'top' => 'Arriba', 'bottom' => 'Abajo', 'fade' => 'Fundido' ) ),
		);
		foreach ( $choices as $key => list( $label, $values ) ) :
			?>
			<p data-csg-condition="<?php echo esc_attr( array( 'mode' => 'mega', 'size' => 'drawer', 'side' => 'drawer' )[ $key ] ?? 'always' ); ?>"><label for="csg-panel-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<select id="csg-panel-<?php echo esc_attr( $key ); ?>" name="csg_panel[<?php echo esc_attr( $key ); ?>]">
			<?php foreach ( $values as $value => $name ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $config[ $key ], $value ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
			</select></p>
		<?php endforeach; ?>
		</details><details><summary>Activador</summary>
		<p data-csg-condition="modal"><label for="csg-activation">Abrir el modal</label><br>
		<select id="csg-activation" name="csg_panel[activation]">
			<?php foreach ( array( 'link' => 'Al pulsar un elemento', 'scroll' => 'Al bajar en la página', 'time' => 'Tras un tiempo' ) as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $config['activation'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></p>
		<div class="csg-dm-trigger-fields" data-csg-condition="activation-link">
			<div>
				<div class="csg-dm-field-label">
					<label for="csg-panel-trigger">Activador por enlace</label>
					<?php self::field_help( 'csg-trigger-help', 'Activador por enlace', 'Usa este enlace en un menú de WordPress o en un botón de Divi.' ); ?>
				</div>
				<input id="csg-panel-trigger" name="csg_panel[trigger]" value="<?php echo esc_attr( $config['trigger'] ); ?>" placeholder="#sitemap" aria-describedby="csg-trigger-help">
			</div>
			<div>
				<div class="csg-dm-field-label">
					<label for="csg-panel-selector">Selector CSS (opcional)</label>
					<?php self::field_help( 'csg-selector-help', 'Selector CSS', 'Elige Clase o ID y escribe el nombre que has asignado al elemento. Puedes omitir el punto o la almohadilla.' ); ?>
				</div>
				<?php
				$selector_value = $config['selector'];
				$selector_type = 'class';
				if ( preg_match( '/^([.#])(-?[a-zA-Z_][a-zA-Z0-9_-]*)$/D', $selector_value, $parts ) ) {
					$selector_type = '#' === $parts[1] ? 'id' : 'class';
					$selector_value = $parts[2];
				} elseif ( '' !== $selector_value ) {
					$selector_type = 'custom';
				}
				?>
				<div class="csg-dm-selector-group">
					<select name="csg_panel[selector_type]" aria-label="Tipo de selector CSS">
						<option value="class" <?php selected( $selector_type, 'class' ); ?>>Clase</option>
						<option value="id" <?php selected( $selector_type, 'id' ); ?>>ID</option>
						<?php if ( 'custom' === $selector_type ) : ?>
							<option value="custom" selected>CSS</option>
						<?php endif; ?>
					</select>
					<input id="csg-panel-selector" name="csg_panel[selector]" value="<?php echo esc_attr( $selector_value ); ?>" placeholder="mi-activador" aria-describedby="csg-selector-help">
				</div>
			</div>
		</div>
		<p data-csg-condition="activation-scroll"><label for="csg-scroll-offset">Distancia desde el inicio de la página (px)</label><br>
		<input id="csg-scroll-offset" type="number" min="1" max="100000" name="csg_panel[scroll_offset]" value="<?php echo esc_attr( $config['scroll_offset'] ); ?>"></p>
		<div data-csg-condition="activation-time"><p><label for="csg-auto-delay">Tiempo desde que se abre la página (s)</label></p>
		<?php self::time_range( 'csg_panel', 'auto_delay', 'csg-auto-delay', $config['auto_delay'], 100, 60000 ); ?></div>
		<p class="description" data-csg-condition="activation-auto">El modal se abre una vez por carga de página.</p>
		</details><details><summary>Presentación</summary>
		<p data-csg-condition="modal"><label><input type="checkbox" id="csg-modal-overlay" name="csg_panel[modal_overlay]" value="1" <?php checked( $config['modal_overlay'], 1 ); ?>> Mostrar fondo detrás del modal</label></p>
		<div class="csg-dm-overlay-fields" data-csg-condition="modal-overlay">
			<div><p><label for="csg-overlay-color">Color de fondo</label></p>
			<input id="csg-overlay-color" name="csg_panel[overlay_color]" type="color" value="<?php echo esc_attr( $config['overlay_color'] ); ?>"></div>
			<div><p><label for="csg-overlay-alpha">Opacidad</label></p><div class="csg-dm-time">
			<input id="csg-overlay-alpha" name="csg_panel[overlay_alpha]" type="range" min="0" max="100" value="<?php echo esc_attr( $config['overlay_alpha'] ); ?>">
			<output for="csg-overlay-alpha"><?php echo esc_html( $config['overlay_alpha'] ); ?> %</output>
			</div></div>
		</div>
		<p><label><input type="checkbox" id="csg-limit-content" name="csg_panel[limit_content]" value="1" <?php checked( $config['limit_content'], 1 ); ?>> Limitar a páginas o contenidos concretos</label></p>
		<div data-csg-condition="include-content"><?php self::content_picker( 'include_content', 'Mostrar en', $config['include_content'] ); ?></div>
		<p><label><input type="checkbox" id="csg-exclude-content" name="csg_panel[exclude_enabled]" value="1" <?php checked( $config['exclude_enabled'], 1 ); ?>> Mostrar en todos excepto en ciertos contenidos</label></p>
		<div data-csg-condition="exclude-content"><?php self::content_picker( 'exclude_content', 'Excluir', $config['exclude_content'] ); ?></div>
		</details><details><summary>Animación</summary><div class="csg-dm-animation-grid">
		<div data-csg-condition="animation-choice"><p><label for="csg-animation">Animación de entrada</label></p>
		<?php self::animation_field( 'csg_panel[animation]', $config['animation'], false ); ?></div>
		<p data-csg-condition="motion"><label for="csg-ease">Curva de animación</label><br><?php self::ease_field( 'csg_panel[ease]', $config['ease'], true ); ?></p>
		<?php foreach ( array( 'duration' => array( 'Duración (s)', 2000 ), 'motion_delay' => array( 'Retardo de entrada (s)', 1500 ), 'distance' => array( 'Distancia del desplazamiento (px, 0 usa la distancia automática)', 400 ) ) as $key => list( $label, $max ) ) : ?>
			<div data-csg-condition="<?php echo 'distance' === $key ? 'slide' : 'motion'; ?>">
			<p><label for="csg-panel-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></p>
			<?php if ( 'distance' === $key ) : ?>
			<input type="number" min="0" max="<?php echo esc_attr( $max ); ?>" id="csg-panel-<?php echo esc_attr( $key ); ?>" name="csg_panel[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $config[ $key ] ); ?>">
			<?php else : ?>
				<?php self::time_range( 'csg_panel', $key, 'csg-panel-' . $key, $config[ $key ], 0, $max, 'duration' === $key ); ?>
			<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<div data-csg-condition="clip">
			<p><label for="csg-panel-clip_edge">Borde de inicio</label></p>
			<select id="csg-panel-clip_edge" name="csg_panel[clip_edge]">
			<?php foreach ( array( 'auto' => 'Automático', 'top' => 'Arriba', 'bottom' => 'Abajo', 'left' => 'Izquierda', 'right' => 'Derecha' ) as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $config['clip_edge'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			</select>
		</div>
		<div data-csg-condition="zoom">
			<p><label for="csg-panel-zoom_scale">Escala inicial (%)</label></p>
			<div class="csg-dm-time">
				<input id="csg-panel-zoom_scale" name="csg_panel[zoom_scale]" type="range" min="75" max="115" value="<?php echo esc_attr( $config['zoom_scale'] ); ?>">
				<output for="csg-panel-zoom_scale"><?php echo esc_html( $config['zoom_scale'] ); ?> %</output>
			</div>
		</div>
		</div>
		</details><details data-csg-condition="dialog" <?php echo 'mega' === $config['type'] ? 'hidden' : ''; ?>><summary>Cierre</summary>
		<?php
		$close_selector = $config['close_selector'] ?: ( $config['close_id'] ? '#' . $config['close_id'] : '' );
		$close_method = $config['close_method'] ?: ( $close_selector && ! $config['close_inside'] && ! $config['close_exterior'] ? 'selector' : 'icon' );
		$close_position = $config['close_position'] ?: ( $config['close_exterior'] ? 'exterior' : 'inside' );
		?>
		<p><label><input type="checkbox" name="csg_panel[close_outside]" value="1" <?php checked( $config['close_outside'], 1 ); ?>> Al pulsar fuera</label></p>
		<p><label for="csg-close-method">Tipo de cierre</label><br>
		<select id="csg-close-method" name="csg_panel[close_method]">
			<option value="icon" <?php selected( $close_method, 'icon' ); ?>>Icono</option>
			<option value="selector" <?php selected( $close_method, 'selector' ); ?>>Clase / ID de cierre</option>
		</select></p>
		<div data-csg-condition="close-icon">
			<fieldset class="csg-dm-close-position">
				<legend>Posición del icono</legend>
				<label><input type="radio" name="csg_panel[close_position]" value="exterior" <?php checked( $close_position, 'exterior' ); ?>> Exterior</label>
				<label><input type="radio" name="csg_panel[close_position]" value="inside" <?php checked( $close_position, 'inside' ); ?>> Interior</label>
			</fieldset>
			<fieldset class="csg-dm-icon-grid" style="--csg-dm-close-color:<?php echo esc_attr( $config['close_color'] ?: '#16161f' ); ?>">
				<legend>Icono de cierre</legend>
				<?php foreach ( array_diff_key( self::close_icons(), array( 'custom' => true ) ) as $key => list( $symbol, $label ) ) : ?>
					<label title="<?php echo esc_attr( $label ); ?>">
						<input type="radio" name="csg_panel[close_icon]" value="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" <?php checked( $config['close_icon'], $key ); ?>>
						<span aria-hidden="true"><?php self::close_icon_mark( $key, $symbol ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<p><label for="csg-close-color">Color del icono</label><br>
			<input id="csg-close-color" name="csg_panel[close_color]" type="color" value="<?php echo esc_attr( $config['close_color'] ?: '#16161f' ); ?>"></p>
			<div class="csg-dm-close-image">
				<input type="radio" name="csg_panel[close_icon]" value="custom" hidden <?php checked( $config['close_icon'], 'custom' ); ?>>
				<?php self::media_field( 'csg_panel[close_media]', $config['close_media'] ); ?>
			</div>
		</div>
		<div data-csg-condition="close-selector">
			<div class="csg-dm-field-label">
				<label for="csg-close-selector">Selector CSS de cierre</label>
				<?php self::field_help( 'csg-close-selector-help', 'Selector CSS de cierre', 'Asigna la clase o el ID a un botón o enlace dentro del layout. Escribe el nombre sin punto ni almohadilla.' ); ?>
			</div>
			<div class="csg-dm-selector-group">
				<select name="csg_panel[close_selector_type]" aria-label="Tipo de selector CSS de cierre">
					<option value="class" <?php selected( substr( $close_selector, 0, 1 ), '.' ); ?>>Clase</option>
					<option value="id" <?php selected( substr( $close_selector, 0, 1 ), '#' ); ?>>ID</option>
				</select>
				<input id="csg-close-selector" name="csg_panel[close_selector]" value="<?php echo esc_attr( ltrim( $close_selector, '.#' ) ); ?>" placeholder="cerrar-menu" aria-describedby="csg-close-selector-help">
			</div>
		</div>
		<p class="description">Escape también cierra el panel.</p>
		<p class="description" data-csg-condition="full-exterior">A pantalla completa, el icono exterior queda en el borde superior.</p>
		</details></div>
		<section class="csg-dm-admin-preview" data-hover-delay="<?php echo esc_attr( self::options()['delay'] ); ?>" data-duration="<?php echo esc_attr( self::options()['duration'] ); ?>" data-ease="<?php echo esc_attr( self::ease_css( self::options()['ease'] ) ); ?>">
			<div class="csg-dm-preview-heading"><h3>Vista previa</h3><button type="button" class="button" data-csg-preview>Reproducir animación</button></div>
			<?php self::preview_stage(); ?>
		</section></div>
		<?php
	}

	public static function save( $id ) {
		$nonce = sanitize_text_field( wp_unslash( $_POST['csg_divi_menu_nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'csg_divi_menu_save' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) ) {
			return;
		}

		$input = wp_unslash( $_POST['csg_panel'] ?? array() );
		$input = is_array( $input ) ? $input : array();
		$config = self::defaults();
		$config['modal_overlay'] = empty( $input['modal_overlay'] ) ? 0 : 1;
		$config['overlay_color'] = sanitize_hex_color( $input['overlay_color'] ?? '' ) ?: '#000000';
		$config['overlay_alpha'] = min( 100, absint( $input['overlay_alpha'] ?? 53 ) );
		$config['layout'] = absint( $input['layout'] ?? 0 );
		$config['trigger'] = sanitize_text_field( $input['trigger'] ?? '' );
		if ( ! preg_match( '/^#[a-zA-Z0-9_-]+$/D', $config['trigger'] ) ) {
			$config['trigger'] = '';
		}
		$config['activation'] = self::choice( $input['activation'] ?? '', array( 'link', 'scroll', 'time' ), 'link' );
		$config['scroll_offset'] = min( 100000, max( 1, absint( $input['scroll_offset'] ?? 400 ) ) );
		$config['auto_delay'] = self::time_value( $input, 'auto_delay', 3000, 100, 60000 );
		$config['selector'] = sanitize_text_field( $input['selector'] ?? '' );
		$selector_type = $input['selector_type'] ?? 'custom';
		if ( in_array( $selector_type, array( 'class', 'id' ), true ) ) {
			$name = ltrim( $config['selector'], '.#' );
			$config['selector'] = preg_match( '/^-?[a-zA-Z_][a-zA-Z0-9_-]*$/D', $name )
				? ( 'id' === $selector_type ? '#' : '.' ) . $name
				: '';
		}
		$config['animation'] = self::animation( $input['animation'] ?? 'default' );
		$config['clip_edge'] = self::choice( $input['clip_edge'] ?? '', array( 'auto', 'top', 'bottom', 'left', 'right' ), 'auto' );
		$config['zoom_scale'] = min( 115, max( 75, absint( $input['zoom_scale'] ?? 94 ) ) );
		foreach ( array( 'duration' => 2000, 'motion_delay' => 1500, 'distance' => 400 ) as $key => $max ) {
			$config[ $key ] = 'distance' === $key ? min( $max, absint( $input[ $key ] ?? 0 ) ) : self::time_value( $input, $key, 0, 0, $max );
		}
		$config['close_outside'] = empty( $input['close_outside'] ) ? 0 : 1;
		$config['close_method'] = self::choice( $input['close_method'] ?? '', array( 'icon', 'selector' ), 'icon' );
		$icon_enabled = 'icon' === $config['close_method'];
		$config['close_position'] = self::choice( $input['close_position'] ?? '', array( 'inside', 'exterior' ), 'inside' );
		$exterior = 'exterior' === $config['close_position'];
		$config['close_inside'] = (int) ( $icon_enabled && ! $exterior );
		$config['close_exterior'] = (int) ( $icon_enabled && $exterior );
		$name = ltrim( sanitize_text_field( $input['close_selector'] ?? '' ), '.#' );
		if ( preg_match( '/^[a-zA-Z0-9_-]+$/D', $name ) ) {
			$config['close_selector'] = ( 'id' === ( $input['close_selector_type'] ?? '' ) ? '#' : '.' ) . $name;
		}
		$config['close_icon'] = self::choice( $input['close_icon'] ?? '', array_keys( self::close_icons() ), 'cross' );
		$config['close_color'] = sanitize_hex_color( $input['close_color'] ?? '' ) ?: '';
		$config['close_media'] = self::media_id( $input['close_media'] ?? 0 );
		$config['limit_content'] = empty( $input['limit_content'] ) ? 0 : 1;
		$config['exclude_enabled'] = ! $config['limit_content'] && ! empty( $input['exclude_enabled'] ) ? 1 : 0;
		foreach ( array( 'include_content', 'exclude_content' ) as $key ) {
			$config[ $key ] = wp_parse_id_list( (array) ( $input[ $key ] ?? array() ) );
		}
		foreach ( array( 'type' => array( 'mega', 'drawer', 'modal' ), 'size' => array( 'custom', 'full' ), 'mode' => array( 'hover', 'click' ), 'side' => array( 'right', 'left', 'top', 'bottom', 'fade' ) ) as $key => $allowed ) {
			if ( in_array( $input[ $key ] ?? '', $allowed, true ) ) {
				$config[ $key ] = $input[ $key ];
			}
		}
		update_post_meta( $id, self::META, $config );
	}

	public static function create_layout() {
		$id = absint( $_GET['panel'] ?? 0 );
		check_admin_referer( 'csg_divi_menu_layout_' . $id );
		if ( get_post_type( $id ) !== self::TYPE || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'No tienes permiso para editar este panel.', '', array( 'response' => 403 ) );
		}
		if ( ! post_type_exists( self::LIBRARY ) && function_exists( 'et_builder_load_library' ) ) {
			et_builder_load_library();
		}
		$library = get_post_type_object( self::LIBRARY );
		if ( ! $library ) {
			wp_die( 'La Biblioteca Divi no está disponible.', '', array( 'response' => 503 ) );
		}
		if ( ! current_user_can( $library->cap->create_posts ) || ! current_user_can( $library->cap->publish_posts ) ) {
			wp_die( 'No tienes permiso para crear este layout.', '', array( 'response' => 403 ) );
		}

		$config = self::config( $id );
		if ( get_post_type( $config['layout'] ) !== self::LIBRARY ) {
			$layout_id = self::insert_layout( get_the_title( $id ) ?: 'Panel de menú' );
			if ( is_wp_error( $layout_id ) ) {
				wp_die( esc_html( $layout_id->get_error_message() ) );
			}
			$config['layout'] = $layout_id;
			update_post_meta( $id, self::META, $config );
		}
		wp_safe_redirect( get_edit_post_link( $config['layout'], 'raw' ) );
		exit;
	}

	public static function insert_layout( $title, $message = 'Añade aquí el contenido del menú con Divi.' ) {
		$theme = wp_get_theme( 'Divi' );
		$version = $theme->exists() ? $theme->get( 'Version' ) : '5.0.0';
		$attrs = wp_json_encode( array( 'builderVersion' => $version ) );
		$text = wp_json_encode( array(
			'builderVersion' => $version,
			'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => '<p>' . esc_html( $message ) . '</p>' ) ) ),
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$content = "<!-- wp:divi/placeholder --><!-- wp:divi/section $attrs --><!-- wp:divi/row $attrs --><!-- wp:divi/column $attrs --><!-- wp:divi/text $text /--><!-- /wp:divi/column --><!-- /wp:divi/row --><!-- /wp:divi/section --><!-- /wp:divi/placeholder -->";
		$layout_id = wp_insert_post( wp_slash( array(
			'post_type' => self::LIBRARY,
			'post_status' => 'publish',
			'post_title' => $title,
			'post_content' => $content,
			'meta_input' => array( '_et_pb_use_builder' => 'on', '_et_pb_built_for_post_type' => 'page' ),
		) ), true );
		if ( is_wp_error( $layout_id ) ) {
			return $layout_id;
		}
		foreach ( array( 'layout_type' => 'layout', 'scope' => 'non_global', 'module_width' => 'regular' ) as $taxonomy => $term ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				wp_set_object_terms( $layout_id, $term, $taxonomy );
			}
		}
		return $layout_id;
	}

	public static function discover() {
		$options = self::options();
		if ( ! $options['enabled'] || is_feed() || is_embed() || ! has_filter( 'et_builder_render_layout' ) || ( function_exists( 'et_fb_is_enabled' ) && et_fb_is_enabled() ) ) {
			return;
		}
		$panels = get_posts( array( 'post_type' => self::TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
		foreach ( $panels as $panel ) {
			$config = self::config( $panel->ID );
			$content_id = is_singular() ? get_queried_object_id() : 0;
			if ( ( $config['limit_content'] && ! in_array( $content_id, $config['include_content'], true ) )
				|| ( $config['exclude_enabled'] && in_array( $content_id, $config['exclude_content'], true ) ) ) {
				continue;
			}
			$layout = $config['layout'] ? get_post( $config['layout'] ) : null;
			$automatic = 'modal' === $config['type'] && in_array( $config['activation'], array( 'scroll', 'time' ), true );
			if ( ! $layout || self::LIBRARY !== $layout->post_type || 'publish' !== $layout->post_status || $layout->post_password || ( ! $automatic && ! $config['trigger'] && ! $config['selector'] ) ) {
				continue;
			}
			self::$layouts[ $panel->ID ] = array( $panel->post_title, $config, $layout );
		}

		// Divi keys its module discovery cache to the page, independently of Library edits.
		$page_id = is_singular() ? get_queried_object_id() : 0;
		if ( $page_id && self::$layouts ) {
			$signature = array( self::VERSION );
			foreach ( self::$layouts as list( , , $layout ) ) {
				$signature[ $layout->ID ] = hash( 'sha256', $layout->post_content );
			}
			$hash = hash( 'sha256', wp_json_encode( $signature ) );
			if ( $hash !== get_post_meta( $page_id, '_csg_divi_menu_assets', true ) ) {
				delete_post_meta( $page_id, '_divi_dynamic_assets_cached_feature_used' );
				delete_post_meta( $page_id, '_divi_dynamic_assets_cached_modules' );
				update_post_meta( $page_id, '_csg_divi_menu_assets', $hash );
			}
		}
	}

	private static function collect_module_types( array $blocks, array &$types, array &$seen ) {
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? '';
			if ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) {
				$types[ $name ] = true;
			}
			if ( 'divi/global-layout' === $name ) {
				$id = absint( $block['attrs']['globalModule'] ?? 0 );
				if ( $id && ! isset( $seen[ $id ] ) ) {
					$seen[ $id ] = true;
					$layout = get_post( $id );
					if ( $layout && self::LIBRARY === $layout->post_type && 'publish' === $layout->post_status && ! $layout->post_password ) {
						self::collect_module_types( parse_blocks( $layout->post_content ), $types, $seen );
					}
				}
			}
			self::collect_module_types( $block['innerBlocks'], $types, $seen );
		}
	}

	private static function enqueue_module_css() {
		$assets = \ET\Builder\FrontEnd\Assets\DynamicAssetsUtils::class;
		if ( ! is_callable( array( $assets, 'get_assets_list' ) ) || ! is_callable( array( $assets, 'get_dynamic_assets_path' ) ) ) {
			return;
		}

		$types = array();
		$seen = array();
		foreach ( self::$layouts as list( , , $layout ) ) {
			if ( ! isset( $seen[ $layout->ID ] ) ) {
				$seen[ $layout->ID ] = true;
				self::collect_module_types( parse_blocks( $layout->post_content ), $types, $seen );
			}
		}

		// Library content can render even when its module CSS is absent from the page's bundle.
		$root = $assets::get_dynamic_assets_path();
		$url = $assets::get_dynamic_assets_path( true );
		$catalog = $assets::get_assets_list();
		$files = array();
		foreach ( array_keys( $types ) as $name ) {
			foreach ( (array) ( $catalog[ $name ]['css'] ?? array() ) as $file ) {
				$files[ $file ] = true;
			}
		}
		$version = defined( 'ET_CORE_VERSION' ) ? ET_CORE_VERSION : self::VERSION;
		foreach ( array_keys( $files ) as $file ) {
			if ( is_readable( $root . $file ) ) {
				wp_enqueue_style( 'csg-dm-divi-' . sanitize_key( basename( $file, '.css' ) ), $url . $file, array(), $version );
			}
		}
	}

	public static function prepare() {
		$options = self::options();
		foreach ( self::$layouts as $id => list( $title, $config, $layout ) ) {
			$html = apply_filters( 'et_builder_render_layout', $layout->post_content );
			if ( '' === trim( $html ) ) {
				continue;
			}
			$config['animation'] = 'default' === $config['animation'] ? $options['animation'] : $config['animation'];
			if ( 'default' === $config['animation'] ) {
				$config['animation'] = 'drawer' === $config['type'] ? 'slide' : 'reveal';
			}
			if ( 'drawer' === $config['type'] && 'fade' === $config['side'] ) {
				$config['animation'] = 'fade';
			}
			self::$panels[ $id ] = array( $title, $config, $html );
		}
		$options['burger_url'] = $options['burger'] ? wp_get_attachment_url( $options['burger'] ) : '';
		$header_enabled = 'theme' !== $options['header_mode'] || $options['burger_url'];
		if ( ! self::$panels && ( ! $header_enabled || ! has_filter( 'et_builder_render_layout' ) || ( function_exists( 'et_fb_is_enabled' ) && et_fb_is_enabled() ) || is_feed() || is_embed() ) ) {
			return;
		}
		self::enqueue_module_css();
		wp_enqueue_style( 'csg-divi-menus', plugins_url( 'assets/menus.css', __FILE__ ), array(), self::VERSION );
		// Divi's dynamic asset scan may omit variables used only by independently rendered Library layouts.
		$style = \ET\Builder\FrontEnd\Module\Style::class;
		if ( is_callable( array( $style, 'get_global_colors_style' ) ) ) {
			wp_add_inline_style( 'csg-divi-menus', $style::get_global_colors_style() );
		}
		if ( is_callable( array( $style, 'get_global_numeric_and_fonts_vars_style' ) ) ) {
			wp_add_inline_style( 'csg-divi-menus', $style::get_global_numeric_and_fonts_vars_style() );
		}
		wp_add_inline_style( 'csg-divi-menus', ':root{--csg-dm-duration:' . $options['duration'] . 'ms}' );
		wp_enqueue_script( 'csg-divi-menus', plugins_url( 'assets/menus.js', __FILE__ ), array(), self::VERSION, true );
		wp_add_inline_script( 'csg-divi-menus', 'window.csgDiviMenus = ' . wp_json_encode( $options ) . ';', 'before' );
	}

	private static function close_icons() {
		$icons = array(
			'cross' => array( '×', 'Cruz' ),
			'diagonal' => array( '✕', 'Aspa' ),
			'circle' => array( '⊗', 'Cruz circular' ),
			'square' => array( '⊠', 'Cruz cuadrada' ),
			'minus' => array( '−', 'Guion' ),
			'arrow' => array( '←', 'Flecha izquierda' ),
			'right' => array( '→', 'Flecha derecha' ),
			'up' => array( '↑', 'Flecha arriba' ),
			'down' => array( '↓', 'Flecha abajo' ),
			'custom' => array( '▧', 'Imagen de la Biblioteca' ),
		);
		foreach ( glob( __DIR__ . '/assets/close-icons/*.svg' ) ?: array() as $file ) {
			$number = basename( $file, '.svg' );
			$icons[ 'svg-' . $number ] = array( '×', 'Icono de cierre ' . (int) $number );
		}
		return $icons;
	}

	private static function close_icon_mark( $key, $symbol ) {
		if ( preg_match( '/^svg-([0-9]{3})$/D', $key, $parts ) ) {
			$url = plugins_url( 'assets/close-icons/' . $parts[1] . '.svg', __FILE__ );
			printf( '<i class="csg-dm-svg-icon" aria-hidden="true" style="--csg-dm-icon-mask:url(&quot;%s&quot;)"></i>', esc_url( $url ) );
		} else {
			echo esc_html( $symbol );
		}

	}

	private static function close_button( $config, $exterior = false ) {
		$url = 'custom' === $config['close_icon'] && $config['close_media'] ? wp_get_attachment_url( $config['close_media'] ) : '';
		$symbol = 'custom' === $config['close_icon'] ? '×' : ( self::close_icons()[ $config['close_icon'] ][0] ?? '×' );
		?>
		<button class="csg-dm-close<?php echo $exterior ? ' csg-dm-close-exterior' : ''; ?>" type="button" data-csg-close aria-label="Cerrar menú" <?php if ( $config['close_color'] ) : ?>style="--csg-dm-close-color:<?php echo esc_attr( $config['close_color'] ); ?>"<?php endif; ?>>
			<?php if ( $url ) : ?><img src="<?php echo esc_url( $url ); ?>" alt=""><?php else : ?><?php self::close_icon_mark( $config['close_icon'], $symbol ); ?><?php endif; ?>
		</button>
		<?php
	}

	public static function output() {
		$options = self::options();
		foreach ( self::$panels as $id => list( $title, $config, $html ) ) {
			$dialog = 'mega' !== $config['type'];
			$full = 'drawer' === $config['type'] && 'full' === $config['size'];
			$tag = $dialog ? 'dialog' : 'section';
			$ease = self::ease_css( 'default' === $config['ease'] ? $options['ease'] : $config['ease'] );
			$motion = '--csg-dm-duration:' . ( $config['duration'] ?: $options['duration'] ) . 'ms;--csg-dm-delay:' . $config['motion_delay'] . 'ms;--csg-dm-ease:' . $ease;
			if ( 'modal' === $config['type'] ) {
				$motion .= ';--csg-dm-overlay-color:' . ( sanitize_hex_color( $config['overlay_color'] ) ?: '#000000' );
				$motion .= ';--csg-dm-overlay-alpha:' . ( min( 100, absint( $config['overlay_alpha'] ) ) / 100 );
			}
			$edge = $config['clip_edge'];
			if ( 'auto' === $edge ) {
				$edge = 'drawer' === $config['type'] ? $config['side'] : 'top';
			}
			$motion .= ';--csg-dm-scale:' . ( $config['zoom_scale'] / 100 );

			if ( $config['distance'] ) {
				$motion .= ';--csg-dm-distance:' . $config['distance'] . 'px';
			}
			?>
			<<?php echo $tag; ?> class="csg-dm-panel csg-dm-<?php echo esc_attr( $config['type'] ); ?> csg-dm-<?php echo esc_attr( $config['side'] ); ?><?php echo $full ? ' csg-dm-full' : ''; ?>" id="csg-dm-<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $title ?: 'Menú' ); ?>" tabindex="-1" style="<?php echo esc_attr( $motion ); ?>" data-csg-edge="<?php echo esc_attr( $edge ); ?>" data-csg-motion="<?php echo esc_attr( $config['animation'] ); ?>" data-csg-panel="<?php echo esc_attr( wp_json_encode( $config ) ); ?>" <?php echo $dialog ? '' : 'hidden'; ?>>
				<?php if ( $dialog && $config['close_exterior'] ) { self::close_button( $config, true ); } ?>
				<div class="csg-dm-surface">
				<?php if ( $dialog && $config['close_inside'] ) { self::close_button( $config ); } ?>
				<div class="et-l et-l--post csg-dm-content"><div class="et_builder_inner_content"><?php echo $html; // Renderizado por Divi. ?></div></div>
			</div></<?php echo $tag; ?>>
			<?php
		}
	}
}

CSG_Menus::boot();
