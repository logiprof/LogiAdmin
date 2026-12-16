<?php
/**
 * Module LogiAdmin : Menu admin
 * Reprise de « Logiprof Admin Menu Manager » 1.2.0, intégrée à LogiAdmin.
 *
 * Choisit les éléments du menu latéral WordPress à garder, leur ordre, et range les autres dans
 * des groupes : des entrées de menu créées par l'administrateur (nom, icône, couleur), avec leur
 * page d'accueil en tuiles. « Menu admin » est le groupe par défaut.
 *
 * Données : les réglages d'origine sont conservés tels quels.
 * - logiprof_amm_hidden_slugs : éléments hors du menu principal (comme avant) ;
 * - logiprof_amm_menu_order   : ordre (comme avant) ;
 * - logiprof_amm_groups       : groupes créés (nouveau) ;
 * - logiprof_amm_placement    : groupe de chaque élément rangé (nouveau ; absent = « Menu admin »).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Logiprof_Admin_Menu_Manager {
	const VERSION        = '2.0.0';
	const SLUG           = 'logiprof-admin-menu-manager';
	const SETTINGS_SLUG  = 'logiprof-admin-menu-manager-settings';
	const OPTION_HIDDEN  = 'logiprof_amm_hidden_slugs';
	const OPTION_ORDER   = 'logiprof_amm_menu_order';
	const OPTION_GROUPS  = 'logiprof_amm_groups';
	const OPTION_PLACE   = 'logiprof_amm_placement';
	const NONCE          = 'logiprof_amm_save_settings';
	const ACTION_SAVE    = 'logiprof_amm_save_settings';
	const ACTION_RESET   = 'logiprof_amm_reset_settings';
	const ACTION_GROUP   = 'logiprof_amm_save_group';
	const ACTION_DELETE  = 'logiprof_amm_delete_group';
	const ACTION_EXPORT  = 'logiprof_amm_export';
	const ACTION_IMPORT  = 'logiprof_amm_import';
	const GROUP_PREFIX   = 'logiprof-amm-g-';
	const DEFAULT_GROUP  = 'menu-admin';
	const MAX_GROUPS     = 20;

	private static $menu_items    = array();
	private static $submenu_items = array();
	private static $current_item  = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 9999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_head', array( __CLASS__, 'studio_head' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'studio_body_class' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_' . self::ACTION_RESET, array( __CLASS__, 'handle_reset_settings' ) );
		add_action( 'admin_post_' . self::ACTION_GROUP, array( __CLASS__, 'handle_save_group' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( __CLASS__, 'handle_delete_group' ) );
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( __CLASS__, 'handle_import' ) );

		add_filter( 'custom_menu_order', array( __CLASS__, 'enable_custom_menu_order' ), 9999 );
		add_filter( 'menu_order', array( __CLASS__, 'filter_menu_order' ), 9999 );
		add_filter( 'parent_file', array( __CLASS__, 'filter_parent_file' ), 9999 );
		add_filter( 'submenu_file', array( __CLASS__, 'filter_submenu_file' ), 9999 );
	}

	/* ------------------------------------------------------------------
	 * Groupes
	 * ------------------------------------------------------------------ */

	/** Icônes proposées pour un groupe (Dashicons de WordPress). */
	public static function icons() {
		return array(
			'dashicons-screenoptions', 'dashicons-admin-generic', 'dashicons-admin-tools', 'dashicons-admin-settings',
			'dashicons-admin-appearance', 'dashicons-admin-users', 'dashicons-groups', 'dashicons-welcome-learn-more',
			'dashicons-book', 'dashicons-book-alt', 'dashicons-clipboard', 'dashicons-chart-bar',
			'dashicons-chart-area', 'dashicons-calendar-alt', 'dashicons-media-document', 'dashicons-portfolio',
			'dashicons-category', 'dashicons-archive', 'dashicons-star-filled', 'dashicons-flag',
			'dashicons-lightbulb', 'dashicons-hammer', 'dashicons-store', 'dashicons-megaphone',
			'dashicons-shield', 'dashicons-cloud', 'dashicons-database', 'dashicons-games',
			'dashicons-format-video', 'dashicons-format-gallery', 'dashicons-email-alt', 'dashicons-heart',
		);
	}

	/** Couleurs de groupe, celles de la charte LogiOne. */
	public static function colors() {
		return array(
			'vert'       => __( 'Vert', 'logiprof-admin-menu-manager' ),
			'anthracite' => __( 'Anthracite', 'logiprof-admin-menu-manager' ),
			'jaune'      => __( 'Jaune', 'logiprof-admin-menu-manager' ),
			'blanc'      => __( 'Blanc', 'logiprof-admin-menu-manager' ),
		);
	}

	/** Groupes, « Menu admin » (par défaut) en dernier. */
	public static function get_groups() {
		$raw    = get_option( self::OPTION_GROUPS, array() );
		$raw    = is_array( $raw ) ? $raw : array();
		$groups = array();

		foreach ( $raw as $id => $group ) {
			$id = sanitize_key( $id );
			if ( self::DEFAULT_GROUP === $id || ! preg_match( '/^[a-z0-9]{3,16}$/', $id ) || ! is_array( $group ) ) {
				continue;
			}
			$groups[ $id ] = self::clean_group( $id, $group );
		}

		$default = isset( $raw[ self::DEFAULT_GROUP ] ) && is_array( $raw[ self::DEFAULT_GROUP ] ) ? $raw[ self::DEFAULT_GROUP ] : array();
		$groups[ self::DEFAULT_GROUP ] = self::clean_group( self::DEFAULT_GROUP, $default );

		return $groups;
	}

	private static function clean_group( $id, $group ) {
		$default = self::DEFAULT_GROUP === $id;
		$title   = isset( $group['title'] ) ? trim( sanitize_text_field( $group['title'] ) ) : '';
		$icon    = isset( $group['icon'] ) ? (string) $group['icon'] : '';
		$color   = isset( $group['color'] ) ? (string) $group['color'] : '';

		return array(
			'id'      => $id,
			'title'   => '' !== $title ? mb_substr( $title, 0, 40 ) : ( $default ? __( 'Menu admin', 'logiprof-admin-menu-manager' ) : __( 'Groupe', 'logiprof-admin-menu-manager' ) ),
			'icon'    => in_array( $icon, self::icons(), true ) ? $icon : 'dashicons-screenoptions',
			'color'   => isset( self::colors()[ $color ] ) ? $color : ( $default ? 'blanc' : 'vert' ),
			'slug'    => $default ? self::SLUG : self::GROUP_PREFIX . $id,
			'default' => $default,
		);
	}

	private static function save_groups( $groups ) {
		$store = array();
		foreach ( $groups as $id => $group ) {
			$store[ $id ] = array(
				'title' => $group['title'],
				'icon'  => $group['icon'],
				'color' => $group['color'],
			);
		}
		update_option( self::OPTION_GROUPS, $store, false );
	}

	private static function is_group_slug( $slug ) {
		return self::SLUG === $slug || 0 === strpos( (string) $slug, self::GROUP_PREFIX );
	}

	private static function group_by_slug( $slug ) {
		foreach ( self::get_groups() as $group ) {
			if ( $group['slug'] === $slug ) {
				return $group;
			}
		}
		return null;
	}

	/** Élément rangé => identifiant de son groupe. */
	private static function get_placement() {
		$groups = self::get_groups();
		$place  = get_option( self::OPTION_PLACE, array() );
		$place  = is_array( $place ) ? $place : array();
		$out    = array();

		foreach ( self::get_hidden_slugs() as $slug ) {
			$gid          = isset( $place[ $slug ] ) ? sanitize_key( $place[ $slug ] ) : '';
			$out[ $slug ] = isset( $groups[ $gid ] ) ? $gid : self::DEFAULT_GROUP;
		}

		return $out;
	}

	/** Éléments de chaque groupe visibles par l'utilisateur, dans l'ordre choisi. */
	private static function items_by_group() {
		$placement = self::get_placement();
		$by_group  = array();

		foreach ( $placement as $slug => $gid ) {
			if ( isset( self::$menu_items[ $slug ] ) && current_user_can( self::$menu_items[ $slug ]['capability'] ) ) {
				$by_group[ $gid ][] = self::$menu_items[ $slug ];
			}
		}

		foreach ( $by_group as $gid => $items ) {
			$by_group[ $gid ] = self::sort_items_by_order( $items );
		}

		return $by_group;
	}

	/* ------------------------------------------------------------------
	 * Menu WordPress
	 * ------------------------------------------------------------------ */

	public static function register_admin_menu() {
		global $menu, $submenu;

		self::$menu_items    = self::collect_menu_items( $menu );
		self::$submenu_items = self::collect_submenu_items( $submenu );

		// L'interface de personnalisation, ouverte en plein écran depuis LogiAdmin.
		add_submenu_page(
			logiprof_admin_menu_parent_slug(),
			__( 'Personnaliser le menu', 'logiprof-admin-menu-manager' ),
			__( 'Menu admin', 'logiprof-admin-menu-manager' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);

		$groups   = self::get_groups();
		$by_group = self::items_by_group();
		$position = 58;

		foreach ( $groups as $gid => $group ) {
			$items = isset( $by_group[ $gid ] ) ? $by_group[ $gid ] : array();
			if ( empty( $items ) ) {
				continue; // Un groupe vide n'encombre pas le menu.
			}

			$position += 0.01;
			add_menu_page( $group['title'], $group['title'], 'read', $group['slug'], array( __CLASS__, 'render_landing_page' ), $group['icon'], (string) $position );
			add_submenu_page( $group['slug'], $group['title'], __( 'Vue d’ensemble', 'logiprof-admin-menu-manager' ), 'read', $group['slug'], array( __CLASS__, 'render_landing_page' ) );

			foreach ( $items as $item ) {
				$submenu[ $group['slug'] ][] = array( $item['title'], $item['capability'], self::admin_url_for_slug( $item['slug'] ), $item['title'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}

			foreach ( (array) $menu as $key => $entry ) {
				if ( is_array( $entry ) && isset( $entry[2] ) && $group['slug'] === $entry[2] ) {
					$menu[ $key ][4] = ( isset( $entry[4] ) ? $entry[4] : '' ) . ' logiprof-amm-group logiprof-amm-color-' . $group['color']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				}
			}
		}

		foreach ( array_keys( self::get_placement() ) as $slug ) {
			if ( isset( self::$menu_items[ $slug ] ) ) {
				remove_menu_page( $slug );
			}
		}
	}

	/** Sur la page d'un outil rangé, son groupe reste ouvert et l'outil surligné. */
	public static function filter_parent_file( $parent_file ) {
		$key       = self::sanitize_menu_slug( $parent_file );
		$placement = self::get_placement();
		if ( '' === $key || ! isset( $placement[ $key ] ) || ! isset( self::$menu_items[ $key ] ) ) {
			return $parent_file;
		}
		$groups = self::get_groups();
		$group  = $groups[ $placement[ $key ] ];
		global $submenu;
		if ( empty( $submenu[ $group['slug'] ] ) ) {
			return $parent_file;
		}
		self::$current_item = $key;
		return $group['slug'];
	}

	public static function filter_submenu_file( $submenu_file ) {
		return '' !== self::$current_item ? self::admin_url_for_slug( self::$current_item ) : $submenu_file;
	}

	public static function enqueue_assets( $hook ) {
		$panel = self::get_menu_panel_data();

		wp_enqueue_style( self::SLUG . '-menu', plugins_url( 'assets/menu.css', __FILE__ ), array( 'dashicons' ), LOGIADMIN_VERSION );
		if ( ! empty( $panel['groups'] ) ) {
			wp_enqueue_script( self::SLUG . '-menu', plugins_url( 'assets/menu.js', __FILE__ ), array( 'jquery' ), LOGIADMIN_VERSION, true );
			wp_localize_script( self::SLUG . '-menu', 'logiprofAmmMenu', $panel );
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SETTINGS_SLUG === $page ) {
			wp_enqueue_style( self::SLUG . '-studio', plugins_url( 'assets/studio.css', __FILE__ ), array( 'dashicons' ), LOGIADMIN_VERSION );
			wp_enqueue_script( self::SLUG . '-studio', plugins_url( 'assets/studio.js', __FILE__ ), array( 'jquery', 'jquery-ui-sortable' ), LOGIADMIN_VERSION, true );
		} elseif ( self::is_group_slug( $page ) ) {
			wp_enqueue_style( self::SLUG, plugins_url( 'assets/admin.css', __FILE__ ), array(), LOGIADMIN_VERSION );
		}
	}

	/* ------------------------------------------------------------------
	 * Page d'un groupe (vue d'ensemble en tuiles)
	 * ------------------------------------------------------------------ */

	public static function render_landing_page() {
		if ( ! current_user_can( 'read' ) ) {
			wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires.', 'logiprof-admin-menu-manager' ) );
		}

		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$group = self::group_by_slug( $page );
		if ( ! $group ) {
			$group = self::get_groups()[ self::DEFAULT_GROUP ];
		}
		$by_group = self::items_by_group();
		$items    = isset( $by_group[ $group['id'] ] ) ? $by_group[ $group['id'] ] : array();
		$palette  = array( 'anthracite', 'jaune-doux', 'vert', 'blanc' );

		LogiAdmin::page_open(
			'menu-admin',
			array(
				'class'   => 'logiprof-amm logiprof-amm-landing',
				'title'   => $group['title'],
				'intro'   => sprintf(
					/* translators: %s: nombre d'outils */
					_n( '%s outil rangé dans ce groupe. Choisissez-en un pour l’ouvrir.', '%s outils rangés dans ce groupe. Choisissez-en un pour l’ouvrir.', count( $items ), 'logiprof-admin-menu-manager' ),
					number_format_i18n( count( $items ) )
				),
				'actions' => current_user_can( 'manage_options' ) ? '<a class="button" href="' . esc_url( self::studio_url( 'organiser' ) ) . '">' . esc_html__( 'Personnaliser le menu', 'logiprof-admin-menu-manager' ) . '</a>' : '',
			)
		);

		if ( empty( $items ) ) {
			echo '<div class="lad-card"><p>' . esc_html__( 'Aucun outil n’est rangé ici pour votre profil pour le moment.', 'logiprof-admin-menu-manager' ) . '</p></div>';
		} else {
			echo '<div class="amm-tiles">';
			foreach ( $items as $index => $item ) {
				$children = self::get_visible_submenu_items_for_parent( $item['slug'] );
				$tone     = $palette[ $index % count( $palette ) ];
				?>
				<article class="amm-tile amm-tile--<?php echo esc_attr( $tone ); ?>">
					<span class="amm-tile-icon"><?php echo self::icon_html( $item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<h2><a href="<?php echo esc_url( self::admin_url_for_slug( $item['slug'] ) ); ?>"><?php echo esc_html( $item['title'] ); ?></a></h2>
					<?php if ( $children ) : ?>
						<ul>
							<?php foreach ( array_slice( $children, 0, 6 ) as $child ) : ?>
								<li><a href="<?php echo esc_url( self::admin_url_for_slug( $child['slug'], $item['slug'] ) ); ?>"><?php echo esc_html( $child['title'] ); ?></a></li>
							<?php endforeach; ?>
							<?php if ( count( $children ) > 6 ) : ?>
								<li class="amm-tile-more"><?php echo esc_html( sprintf( /* translators: %s: nombre */ __( 'et %s autres pages', 'logiprof-admin-menu-manager' ), number_format_i18n( count( $children ) - 6 ) ) ); ?></li>
							<?php endif; ?>
						</ul>
					<?php endif; ?>
					<a class="amm-tile-open" href="<?php echo esc_url( self::admin_url_for_slug( $item['slug'] ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: outil */ __( 'Ouvrir %s', 'logiprof-admin-menu-manager' ), $item['title'] ) ); ?></a>
				</article>
				<?php
			}
			echo '</div>';
		}

		LogiAdmin::page_close();
	}

	/* ------------------------------------------------------------------
	 * Interface plein écran « Personnaliser le menu »
	 * ------------------------------------------------------------------ */

	private static function is_studio() {
		return is_admin() && isset( $_GET['page'] ) && self::SETTINGS_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public static function studio_body_class( $classes ) {
		return self::is_studio() ? $classes . ' amm-plein-ecran' : $classes;
	}

	/** Plein écran : la barre d'administration, le menu et le pied de page WordPress sont masqués. */
	public static function studio_head() {
		if ( ! self::is_studio() ) {
			return;
		}
		echo '<style id="amm-plein-ecran">html.wp-toolbar{padding-top:0!important}#wpadminbar,#adminmenumain,#adminmenuback,#adminmenuwrap,#wpfooter,#screen-meta,#screen-meta-links,.update-nag,#wpbody-content>.notice,#wpbody-content>.updated,#wpbody-content>.error{display:none!important}#wpcontent,#wpfooter{margin-left:0!important}#wpcontent{padding-left:0!important}#wpbody{padding-top:0!important}#wpbody-content{padding-bottom:0!important}body.amm-plein-ecran{min-width:0;background:#eef0eb}</style>' . "\n";
	}

	public static function studio_url( $vue = 'accueil', $args = array() ) {
		$args = array_merge( array( 'page' => self::SETTINGS_SLUG ), 'accueil' === $vue ? array() : array( 'vue' => $vue ), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/** Où revient « Retour à WordPress » : la page d'où l'on vient, sinon le tableau de bord LogiAdmin. */
	private static function exit_url() {
		$retour = isset( $_GET['retour'] ) ? esc_url_raw( wp_unslash( $_GET['retour'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $retour ) {
			$ref = wp_get_referer();
			if ( $ref && false === strpos( $ref, self::SETTINGS_SLUG ) && false !== strpos( $ref, '/wp-admin/' ) ) {
				$retour = $ref;
			}
		}
		$retour = wp_validate_redirect( $retour, '' );
		return '' !== $retour && false !== strpos( $retour, '/wp-admin/' ) ? $retour : admin_url( 'admin.php?page=' . logiprof_admin_menu_parent_slug() );
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires.', 'logiprof-admin-menu-manager' ) );
		}

		$vues = array(
			'accueil'    => __( 'Accueil', 'logiprof-admin-menu-manager' ),
			'organiser'  => __( 'Organiser le menu', 'logiprof-admin-menu-manager' ),
			'groupes'    => __( 'Groupes', 'logiprof-admin-menu-manager' ),
			'sauvegarde' => __( 'Sauvegarde', 'logiprof-admin-menu-manager' ),
		);
		$vue    = isset( $_GET['vue'] ) ? sanitize_key( wp_unslash( $_GET['vue'] ) ) : 'accueil'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$vue    = isset( $vues[ $vue ] ) ? $vue : 'accueil';
		$sortie = self::exit_url();
		?>
		<div class="amm-studio amm-vue-<?php echo esc_attr( $vue ); ?>">
			<header class="amm-top">
				<div class="amm-top-row">
					<a class="amm-brand" href="<?php echo esc_url( self::studio_url() ); ?>"><?php echo LogiAdmin::logo( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<a class="amm-close" href="<?php echo esc_url( $sortie ); ?>" data-amm-sortie title="<?php esc_attr_e( 'Fermer et revenir à WordPress', 'logiprof-admin-menu-manager' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Fermer', 'logiprof-admin-menu-manager' ); ?></span></a>
				</div>
				<div class="amm-top-row amm-top-nav">
					<a class="amm-back" href="<?php echo esc_url( $sortie ); ?>" data-amm-sortie><span aria-hidden="true">‹</span> <?php esc_html_e( 'Retour à WordPress', 'logiprof-admin-menu-manager' ); ?></a>
					<span class="amm-app"><span class="amm-app-icon"><?php echo LogiAdmin::iso( 'menu-admin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php esc_html_e( 'Personnaliser le menu', 'logiprof-admin-menu-manager' ); ?></span>
					<nav class="amm-nav" aria-label="<?php esc_attr_e( 'Personnaliser le menu', 'logiprof-admin-menu-manager' ); ?>">
						<?php foreach ( $vues as $cle => $label ) : ?>
							<a href="<?php echo esc_url( self::studio_url( $cle, array( 'retour' => rawurlencode( $sortie ) ) ) ); ?>" class="<?php echo $cle === $vue ? 'is-active' : ''; ?>"<?php echo $cle === $vue ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
					</nav>
				</div>
			</header>
			<div class="amm-stripe" aria-hidden="true"></div>
			<?php self::studio_notice(); ?>
			<main class="amm-main">
				<?php
				switch ( $vue ) {
					case 'organiser':
						self::view_board( $sortie );
						break;
					case 'groupes':
						self::view_groups( $sortie );
						break;
					case 'sauvegarde':
						self::view_backup( $sortie );
						break;
					default:
						self::view_home( $sortie );
				}
				?>
			</main>
		</div>
		<?php
	}

	private static function studio_notice() {
		$code     = isset( $_GET['amm'] ) ? sanitize_key( wp_unslash( $_GET['amm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'enregistre'    => array( 'ok', __( 'Le menu est enregistré. Il est déjà à jour dans WordPress.', 'logiprof-admin-menu-manager' ) ),
			'groupe-cree'   => array( 'ok', __( 'Groupe créé. Glissez-y les outils de votre choix, puis enregistrez.', 'logiprof-admin-menu-manager' ) ),
			'groupe-modifie' => array( 'ok', __( 'Groupe enregistré.', 'logiprof-admin-menu-manager' ) ),
			'groupe-supprime' => array( 'ok', __( 'Groupe supprimé. Ses outils sont revenus dans le menu principal.', 'logiprof-admin-menu-manager' ) ),
			'groupe-nom'    => array( 'erreur', __( 'Donnez un nom au groupe.', 'logiprof-admin-menu-manager' ) ),
			'groupe-max'    => array( 'erreur', sprintf( /* translators: %d: nombre */ __( 'Vous avez atteint le maximum de %d groupes.', 'logiprof-admin-menu-manager' ), self::MAX_GROUPS ) ),
			'importe'       => array( 'ok', __( 'Réglages importés.', 'logiprof-admin-menu-manager' ) ),
			'import-erreur' => array( 'erreur', __( 'Ce fichier n’est pas une sauvegarde du menu LogiAdmin.', 'logiprof-admin-menu-manager' ) ),
			'reinitialise'  => array( 'ok', __( 'Tous les outils sont revenus dans le menu principal.', 'logiprof-admin-menu-manager' ) ),
		);
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="amm-toast amm-toast--%1$s" role="status">%2$s</div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
	}

	/** Chiffres utiles : outils détectés, dans le menu, rangés ; groupes. */
	private static function stats() {
		self::ensure_menu_cache();
		$placement = array_intersect_key( self::get_placement(), self::$menu_items );
		return array(
			'total'   => count( self::$menu_items ),
			'ranges'  => count( $placement ),
			'menu'    => max( 0, count( self::$menu_items ) - count( $placement ) ),
			'groupes' => count( self::get_groups() ) - 1,
		);
	}

	private static function view_home( $sortie ) {
		$s       = self::stats();
		$retour  = array( 'retour' => rawurlencode( $sortie ) );
		$autres  = array();
		foreach ( array( 'lecons-pleine-largeur', 'accueil-groupe', 'compteurs' ) as $key ) {
			$modules = LogiAdmin::modules();
			if ( isset( $modules[ $key ] ) && LogiAdmin::is_loaded( $key ) ) {
				$autres[ $key ] = $modules[ $key ];
			}
		}
		?>
		<section class="amm-hero">
			<h1><?php esc_html_e( 'Que voulez-vous personnaliser ?', 'logiprof-admin-menu-manager' ); ?></h1>
			<p><?php esc_html_e( 'Gardez dans le menu latéral ce qui sert tous les jours, et rangez le reste dans vos propres groupes. Rien n’est supprimé : chaque outil reste accessible.', 'logiprof-admin-menu-manager' ); ?></p>
		</section>

		<div class="amm-choices">
			<a class="amm-choice amm-choice--vert" href="<?php echo esc_url( self::studio_url( 'organiser', $retour ) ); ?>">
				<span class="amm-choice-art"><?php echo LogiAdmin::iso( 'menu-admin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<strong class="amm-choice-title"><?php esc_html_e( 'Organiser le menu', 'logiprof-admin-menu-manager' ); ?></strong>
				<span class="amm-choice-lead"><?php esc_html_e( 'Ce qui reste dans le menu, dans quel ordre, et ce qui va dans chaque groupe.', 'logiprof-admin-menu-manager' ); ?></span>
				<ul>
					<li><?php esc_html_e( 'Glisser-déposer d’une colonne à l’autre', 'logiprof-admin-menu-manager' ); ?></li>
					<li><?php esc_html_e( 'Aperçu du menu pendant que vous rangez', 'logiprof-admin-menu-manager' ); ?></li>
					<li><?php esc_html_e( 'Recherche d’un outil par son nom', 'logiprof-admin-menu-manager' ); ?></li>
				</ul>
				<span class="amm-chips"><span><b><?php echo esc_html( number_format_i18n( $s['menu'] ) ); ?></b> <?php esc_html_e( 'dans le menu', 'logiprof-admin-menu-manager' ); ?></span><span><b><?php echo esc_html( number_format_i18n( $s['ranges'] ) ); ?></b> <?php esc_html_e( 'rangés', 'logiprof-admin-menu-manager' ); ?></span></span>
				<span class="amm-choice-open"><?php esc_html_e( 'Organiser le menu', 'logiprof-admin-menu-manager' ); ?></span>
			</a>
			<a class="amm-choice amm-choice--anthracite" href="<?php echo esc_url( self::studio_url( 'groupes', $retour ) ); ?>">
				<span class="amm-choice-art"><?php echo LogiAdmin::iso( 'sensei-shortcodes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<strong class="amm-choice-title"><?php esc_html_e( 'Groupes d’outils', 'logiprof-admin-menu-manager' ); ?></strong>
				<span class="amm-choice-lead"><?php esc_html_e( 'Vos propres entrées de menu pour rassembler plusieurs outils.', 'logiprof-admin-menu-manager' ); ?></span>
				<ul>
					<li><?php esc_html_e( 'Nom, icône et couleur au choix', 'logiprof-admin-menu-manager' ); ?></li>
					<li><?php esc_html_e( 'Sous-menu au survol, avec les pages de chaque outil', 'logiprof-admin-menu-manager' ); ?></li>
					<li><?php esc_html_e( 'Une page d’accueil en tuiles par groupe', 'logiprof-admin-menu-manager' ); ?></li>
				</ul>
				<span class="amm-chips"><span><b><?php echo esc_html( number_format_i18n( $s['groupes'] ) ); ?></b> <?php echo esc_html( _n( 'groupe créé', 'groupes créés', $s['groupes'], 'logiprof-admin-menu-manager' ) ); ?></span><span><?php esc_html_e( '+ « Menu admin »', 'logiprof-admin-menu-manager' ); ?></span></span>
				<span class="amm-choice-open"><?php esc_html_e( 'Gérer les groupes', 'logiprof-admin-menu-manager' ); ?></span>
			</a>
			<a class="amm-choice amm-choice--jaune" href="<?php echo esc_url( self::studio_url( 'sauvegarde', $retour ) ); ?>">
				<span class="amm-choice-art"><?php echo LogiAdmin::iso( 'export-sensei' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<strong class="amm-choice-title"><?php esc_html_e( 'Sauvegarde', 'logiprof-admin-menu-manager' ); ?></strong>
				<span class="amm-choice-lead"><?php esc_html_e( 'Garder une copie de votre menu ou la reprendre sur un autre site.', 'logiprof-admin-menu-manager' ); ?></span>
				<ul>
					<li><?php esc_html_e( 'Exporter le menu dans un fichier', 'logiprof-admin-menu-manager' ); ?></li>
					<li><?php esc_html_e( 'Importer une sauvegarde', 'logiprof-admin-menu-manager' ); ?></li>
					<li><?php esc_html_e( 'Tout remettre dans le menu principal', 'logiprof-admin-menu-manager' ); ?></li>
				</ul>
				<span class="amm-choice-open"><?php esc_html_e( 'Ouvrir la sauvegarde', 'logiprof-admin-menu-manager' ); ?></span>
			</a>
		</div>

		<?php if ( $autres ) : ?>
			<h2 class="amm-section"><?php esc_html_e( 'Autres personnalisations LogiAdmin', 'logiprof-admin-menu-manager' ); ?></h2>
			<div class="amm-others">
				<?php foreach ( $autres as $key => $module ) : ?>
					<a class="amm-other" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $module['page'] ) ); ?>">
						<span class="amm-other-art"><?php echo LogiAdmin::iso( $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span><strong><?php echo esc_html( $module['title'] ); ?></strong><span><?php echo esc_html( $module['text'] ); ?></span></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/** Carte d'un outil dans le tableau « Organiser ». */
	private static function board_card( $item, $gid, $groups ) {
		$children = isset( self::$submenu_items[ $item['slug'] ] ) ? count( self::get_visible_submenu_items_for_parent( $item['slug'] ) ) : 0;
		?>
		<li class="amm-card" data-slug="<?php echo esc_attr( $item['slug'] ); ?>" data-search="<?php echo esc_attr( remove_accents( mb_strtolower( $item['title'] ) ) ); ?>">
			<span class="amm-handle" title="<?php esc_attr_e( 'Glisser pour déplacer', 'logiprof-admin-menu-manager' ); ?>" aria-hidden="true"><span class="dashicons dashicons-move"></span></span>
			<span class="amm-card-icon"><?php echo self::icon_html( $item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="amm-card-text">
				<strong><?php echo esc_html( $item['title'] ); ?></strong>
				<?php if ( $children ) : ?>
					<small><?php echo esc_html( sprintf( /* translators: %s: nombre */ _n( '%s page', '%s pages', $children, 'logiprof-admin-menu-manager' ), number_format_i18n( $children ) ) ); ?></small>
				<?php endif; ?>
			</span>
			<input type="hidden" name="ordre[]" value="<?php echo esc_attr( $item['slug'] ); ?>">
			<label class="amm-move">
				<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: outil */ __( 'Placer %s dans', 'logiprof-admin-menu-manager' ), $item['title'] ) ); ?></span>
				<select name="placement[<?php echo esc_attr( $item['slug'] ); ?>]" data-amm-placement>
					<option value="principal" <?php selected( 'principal', $gid ); ?>><?php esc_html_e( 'Menu principal', 'logiprof-admin-menu-manager' ); ?></option>
					<?php foreach ( $groups as $group ) : ?>
						<option value="<?php echo esc_attr( $group['id'] ); ?>" <?php selected( $group['id'], $gid ); ?>><?php echo esc_html( $group['title'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</li>
		<?php
	}

	private static function view_board( $sortie ) {
		self::ensure_menu_cache();
		$groups    = self::get_groups();
		$placement = self::get_placement();
		$ordered   = self::sort_items_by_order( self::$menu_items );
		$columns   = array( 'principal' => array() );
		foreach ( $groups as $gid => $group ) {
			$columns[ $gid ] = array();
		}

		// Menu principal : les outils non rangés et les entrées des groupes, dans l'ordre du menu.
		$main = array();
		foreach ( $ordered as $item ) {
			$gid = isset( $placement[ $item['slug'] ] ) ? $placement[ $item['slug'] ] : 'principal';
			if ( 'principal' === $gid ) {
				$main[] = array( 'type' => 'item', 'item' => $item, 'weight' => self::sort_weight_for_item( $item, self::get_order_map() ) );
			} else {
				$columns[ $gid ][] = $item;
			}
		}
		$order_map = self::get_order_map();
		foreach ( $groups as $gid => $group ) {
			$weight = isset( $order_map[ $group['slug'] ] ) ? (int) $order_map[ $group['slug'] ] : 100000 + 58;
			$main[] = array( 'type' => 'group', 'group' => $group, 'weight' => $weight );
		}
		usort(
			$main,
			function ( $a, $b ) {
				return $a['weight'] <=> $b['weight'];
			}
		);
		$total_groups = count( $groups ) - 1;
		?>
		<form class="amm-board-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-amm-board>
			<?php wp_nonce_field( self::NONCE ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SAVE ); ?>">
			<input type="hidden" name="retour" value="<?php echo esc_attr( $sortie ); ?>">

			<div class="amm-bar">
				<div class="amm-bar-text">
					<h1><?php esc_html_e( 'Organiser le menu', 'logiprof-admin-menu-manager' ); ?></h1>
					<p><?php esc_html_e( 'Glissez les outils (poignée à gauche) d’une colonne à l’autre ou changez leur place avec la liste. La première colonne montre le menu tel qu’il apparaîtra.', 'logiprof-admin-menu-manager' ); ?></p>
				</div>
				<label class="amm-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Rechercher un outil', 'logiprof-admin-menu-manager' ); ?></span><input type="search" placeholder="<?php esc_attr_e( 'Rechercher un outil…', 'logiprof-admin-menu-manager' ); ?>" data-amm-search></label>
				<span class="amm-dirty" data-amm-dirty hidden><?php esc_html_e( 'Modifications non enregistrées', 'logiprof-admin-menu-manager' ); ?></span>
				<button type="button" class="amm-btn amm-btn--ghost" data-amm-cancel hidden><?php esc_html_e( 'Annuler', 'logiprof-admin-menu-manager' ); ?></button>
				<button type="submit" class="amm-btn amm-btn--primary"><?php esc_html_e( 'Enregistrer', 'logiprof-admin-menu-manager' ); ?></button>
			</div>

			<div class="amm-board">
				<section class="amm-col amm-col--principal" aria-labelledby="amm-col-principal">
					<header class="amm-col-head">
						<span class="dashicons dashicons-wordpress-alt" aria-hidden="true"></span>
						<h2 id="amm-col-principal"><?php esc_html_e( 'Menu principal', 'logiprof-admin-menu-manager' ); ?></h2>
						<span class="amm-count" data-amm-count></span>
					</header>
					<ul class="amm-list" data-group="principal">
						<?php foreach ( $main as $entry ) : ?>
							<?php if ( 'item' === $entry['type'] ) : ?>
								<?php self::board_card( $entry['item'], 'principal', $groups ); ?>
							<?php else : ?>
								<?php $group = $entry['group']; ?>
								<li class="amm-card amm-card--group amm-color-<?php echo esc_attr( $group['color'] ); ?>" data-group-card="<?php echo esc_attr( $group['id'] ); ?>" data-search="<?php echo esc_attr( remove_accents( mb_strtolower( $group['title'] ) ) ); ?>">
									<span class="amm-handle" title="<?php esc_attr_e( 'Glisser pour déplacer', 'logiprof-admin-menu-manager' ); ?>" aria-hidden="true"><span class="dashicons dashicons-move"></span></span>
									<span class="amm-card-icon"><span class="dashicons <?php echo esc_attr( $group['icon'] ); ?>" aria-hidden="true"></span></span>
									<span class="amm-card-text"><strong><?php echo esc_html( $group['title'] ); ?></strong><small data-amm-group-count="<?php echo esc_attr( $group['id'] ); ?>"></small></span>
									<input type="hidden" name="ordre[]" value="<?php echo esc_attr( $group['slug'] ); ?>">
								</li>
							<?php endif; ?>
						<?php endforeach; ?>
					</ul>
				</section>

				<?php foreach ( $groups as $gid => $group ) : ?>
					<section class="amm-col amm-col--group amm-color-<?php echo esc_attr( $group['color'] ); ?>" id="groupe-<?php echo esc_attr( $gid ); ?>" aria-labelledby="amm-col-<?php echo esc_attr( $gid ); ?>">
						<header class="amm-col-head">
							<span class="dashicons <?php echo esc_attr( $group['icon'] ); ?>" aria-hidden="true"></span>
							<h2 id="amm-col-<?php echo esc_attr( $gid ); ?>"><?php echo esc_html( $group['title'] ); ?></h2>
							<span class="amm-count" data-amm-count></span>
							<a class="amm-col-edit" href="<?php echo esc_url( self::studio_url( 'groupes', array( 'retour' => rawurlencode( $sortie ) ) ) . '#groupe-' . $gid ); ?>" title="<?php esc_attr_e( 'Nom, icône et couleur', 'logiprof-admin-menu-manager' ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Modifier le groupe', 'logiprof-admin-menu-manager' ); ?></span></a>
						</header>
						<?php if ( $group['default'] ) : ?>
							<p class="amm-col-note"><?php esc_html_e( 'Groupe par défaut : ce que vous rangiez déjà dans « Menu admin ».', 'logiprof-admin-menu-manager' ); ?></p>
						<?php endif; ?>
						<ul class="amm-list" data-group="<?php echo esc_attr( $gid ); ?>">
							<?php foreach ( $columns[ $gid ] as $item ) : ?>
								<?php self::board_card( $item, $gid, $groups ); ?>
							<?php endforeach; ?>
						</ul>
						<p class="amm-empty"><?php esc_html_e( 'Déposez des outils ici. Un groupe vide n’apparaît pas dans le menu.', 'logiprof-admin-menu-manager' ); ?></p>
					</section>
				<?php endforeach; ?>

				<?php if ( $total_groups < self::MAX_GROUPS ) : ?>
					<section class="amm-col amm-col--new">
						<header class="amm-col-head"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><h2><?php esc_html_e( 'Nouveau groupe', 'logiprof-admin-menu-manager' ); ?></h2></header>
						<p><?php esc_html_e( 'Par exemple « Formation », « Site » ou « Outils LogiProf ». Vos changements en cours sont enregistrés en même temps.', 'logiprof-admin-menu-manager' ); ?></p>
						<label class="amm-field"><span><?php esc_html_e( 'Nom du groupe', 'logiprof-admin-menu-manager' ); ?></span><input type="text" name="nouveau_groupe" maxlength="40" placeholder="<?php esc_attr_e( 'Formation', 'logiprof-admin-menu-manager' ); ?>"></label>
						<button type="submit" name="creer" value="1" class="amm-btn amm-btn--dark"><?php esc_html_e( 'Créer le groupe', 'logiprof-admin-menu-manager' ); ?></button>
					</section>
				<?php endif; ?>
			</div>
		</form>
		<?php
	}

	private static function view_groups( $sortie ) {
		self::ensure_menu_cache();
		$groups    = self::get_groups();
		$placement = array_intersect_key( self::get_placement(), self::$menu_items );
		$counts    = array_count_values( $placement );
		$custom    = count( $groups ) - 1;
		?>
		<div class="amm-page-head">
			<h1><?php esc_html_e( 'Groupes d’outils', 'logiprof-admin-menu-manager' ); ?></h1>
			<p><?php esc_html_e( 'Chaque groupe devient une entrée du menu latéral, avec son icône. Au survol, il montre ses outils et leurs pages. Pour y ranger des outils, passez par « Organiser le menu ».', 'logiprof-admin-menu-manager' ); ?></p>
		</div>
		<div class="amm-groups">
			<?php if ( $custom < self::MAX_GROUPS ) : ?>
				<?php self::group_form( null, 0, $sortie ); ?>
			<?php endif; ?>
			<?php foreach ( $groups as $gid => $group ) : ?>
				<?php self::group_form( $group, isset( $counts[ $gid ] ) ? $counts[ $gid ] : 0, $sortie ); ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private static function group_form( $group, $count, $sortie ) {
		$new   = null === $group;
		$id    = $new ? 'nouveau' : $group['id'];
		$title = $new ? '' : $group['title'];
		$icon  = $new ? 'dashicons-category' : $group['icon'];
		$color = $new ? 'vert' : $group['color'];
		?>
		<form class="amm-group-card amm-color-<?php echo esc_attr( $color ); ?><?php echo $new ? ' is-new' : ''; ?>" id="groupe-<?php echo esc_attr( $id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-amm-group-form>
			<?php wp_nonce_field( self::NONCE ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_GROUP ); ?>">
			<input type="hidden" name="groupe" value="<?php echo $new ? '' : esc_attr( $group['id'] ); ?>">
			<input type="hidden" name="retour" value="<?php echo esc_attr( $sortie ); ?>">
			<div class="amm-group-preview">
				<span class="amm-group-icon"><span class="dashicons <?php echo esc_attr( $icon ); ?>" data-amm-icon-preview aria-hidden="true"></span></span>
				<div>
					<strong data-amm-title-preview><?php echo $new ? esc_html__( 'Nouveau groupe', 'logiprof-admin-menu-manager' ) : esc_html( $title ); ?></strong>
					<span>
						<?php
						if ( $new ) {
							esc_html_e( 'Créez une entrée de menu', 'logiprof-admin-menu-manager' );
						} else {
							echo esc_html( sprintf( /* translators: %s: nombre */ _n( '%s outil', '%s outils', $count, 'logiprof-admin-menu-manager' ), number_format_i18n( $count ) ) );
							if ( $group['default'] ) {
								echo ' · ' . esc_html__( 'groupe par défaut', 'logiprof-admin-menu-manager' );
							}
						}
						?>
					</span>
				</div>
			</div>
			<label class="amm-field"><span><?php esc_html_e( 'Nom', 'logiprof-admin-menu-manager' ); ?></span><input type="text" name="titre" value="<?php echo esc_attr( $title ); ?>" maxlength="40" required placeholder="<?php esc_attr_e( 'Formation', 'logiprof-admin-menu-manager' ); ?>" data-amm-title></label>
			<fieldset class="amm-field">
				<legend><?php esc_html_e( 'Icône', 'logiprof-admin-menu-manager' ); ?></legend>
				<div class="amm-icons">
					<?php foreach ( self::icons() as $choice ) : ?>
						<label title="<?php echo esc_attr( str_replace( array( 'dashicons-', '-' ), array( '', ' ' ), $choice ) ); ?>"><input type="radio" name="icone" value="<?php echo esc_attr( $choice ); ?>" <?php checked( $choice, $icon ); ?>><span class="dashicons <?php echo esc_attr( $choice ); ?>" aria-hidden="true"></span><span class="screen-reader-text"><?php echo esc_html( $choice ); ?></span></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<fieldset class="amm-field">
				<legend><?php esc_html_e( 'Couleur', 'logiprof-admin-menu-manager' ); ?></legend>
				<div class="amm-swatches">
					<?php foreach ( self::colors() as $key => $label ) : ?>
						<label class="amm-swatch amm-swatch--<?php echo esc_attr( $key ); ?>"><input type="radio" name="couleur" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $color ); ?>><span><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<div class="amm-group-actions">
				<button type="submit" class="amm-btn amm-btn--primary"><?php echo $new ? esc_html__( 'Créer le groupe', 'logiprof-admin-menu-manager' ) : esc_html__( 'Enregistrer', 'logiprof-admin-menu-manager' ); ?></button>
				<?php if ( ! $new && ! $group['default'] ) : ?>
					<button type="submit" class="amm-btn amm-btn--danger" name="action" value="<?php echo esc_attr( self::ACTION_DELETE ); ?>" formnovalidate data-logiadmin-confirm="<?php echo esc_attr( sprintf( /* translators: %s: groupe */ __( 'Supprimer le groupe « %s » ? Ses outils reviennent dans le menu principal ; aucun outil n’est supprimé.', 'logiprof-admin-menu-manager' ), $title ) ); ?>"><?php esc_html_e( 'Supprimer', 'logiprof-admin-menu-manager' ); ?></button>
				<?php endif; ?>
			</div>
		</form>
		<?php
	}

	private static function view_backup( $sortie ) {
		$reset_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION_RESET . '&retour=' . rawurlencode( $sortie ) ), self::NONCE );
		$export    = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION_EXPORT ), self::NONCE );
		?>
		<div class="amm-page-head">
			<h1><?php esc_html_e( 'Sauvegarde', 'logiprof-admin-menu-manager' ); ?></h1>
			<p><?php esc_html_e( 'Le fichier contient l’ordre du menu, les groupes et le rangement des outils. Il ne contient aucune donnée des outils eux-mêmes.', 'logiprof-admin-menu-manager' ); ?></p>
		</div>
		<div class="amm-backup">
			<section class="amm-panel amm-color-vert">
				<h2><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Exporter', 'logiprof-admin-menu-manager' ); ?></h2>
				<p><?php esc_html_e( 'Téléchargez votre menu actuel dans un fichier .json.', 'logiprof-admin-menu-manager' ); ?></p>
				<a class="amm-btn amm-btn--primary" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Télécharger la sauvegarde', 'logiprof-admin-menu-manager' ); ?></a>
			</section>
			<form class="amm-panel amm-color-anthracite" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::NONCE ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IMPORT ); ?>">
				<input type="hidden" name="retour" value="<?php echo esc_attr( $sortie ); ?>">
				<h2><span class="dashicons dashicons-upload" aria-hidden="true"></span><?php esc_html_e( 'Importer', 'logiprof-admin-menu-manager' ); ?></h2>
				<p><?php esc_html_e( 'Reprenez une sauvegarde : elle remplace l’organisation actuelle du menu.', 'logiprof-admin-menu-manager' ); ?></p>
				<label class="amm-field"><span><?php esc_html_e( 'Fichier de sauvegarde', 'logiprof-admin-menu-manager' ); ?></span><input type="file" name="sauvegarde" accept=".json,application/json" required></label>
				<button type="submit" class="amm-btn amm-btn--light" data-logiadmin-confirm="<?php esc_attr_e( 'Remplacer l’organisation actuelle du menu par cette sauvegarde ?', 'logiprof-admin-menu-manager' ); ?>"><?php esc_html_e( 'Importer', 'logiprof-admin-menu-manager' ); ?></button>
			</form>
			<section class="amm-panel amm-color-jaune">
				<h2><span class="dashicons dashicons-image-rotate" aria-hidden="true"></span><?php esc_html_e( 'Tout remettre', 'logiprof-admin-menu-manager' ); ?></h2>
				<p><?php esc_html_e( 'Tous les outils reviennent dans le menu principal, dans l’ordre de WordPress. Vos groupes sont gardés, vides.', 'logiprof-admin-menu-manager' ); ?></p>
				<a class="amm-btn amm-btn--dark" href="<?php echo esc_url( $reset_url ); ?>" data-logiadmin-confirm="<?php esc_attr_e( 'Remettre tous les outils dans le menu principal et effacer l’ordre choisi ?', 'logiprof-admin-menu-manager' ); ?>"><?php esc_html_e( 'Tout remettre dans le menu principal', 'logiprof-admin-menu-manager' ); ?></a>
			</section>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Enregistrements
	 * ------------------------------------------------------------------ */

	private static function check_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires.', 'logiprof-admin-menu-manager' ) );
		}
		check_admin_referer( self::NONCE );
	}

	private static function posted_retour() {
		return isset( $_REQUEST['retour'] ) ? esc_url_raw( wp_unslash( $_REQUEST['retour'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private static function back_to( $vue, $code, $anchor = '' ) {
		$args = array( 'amm' => $code );
		$ret  = self::posted_retour();
		if ( '' !== $ret ) {
			$args['retour'] = rawurlencode( $ret );
		}
		wp_safe_redirect( self::studio_url( $vue, $args ) . ( $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/** Crée un groupe et renvoie son identifiant, ou un code d'erreur. */
	private static function create_group( $title, $icon = 'dashicons-category', $color = 'vert' ) {
		$title = trim( sanitize_text_field( $title ) );
		if ( '' === $title ) {
			return new WP_Error( 'groupe-nom' );
		}
		$groups = self::get_groups();
		if ( count( $groups ) - 1 >= self::MAX_GROUPS ) {
			return new WP_Error( 'groupe-max' );
		}
		do {
			$id = strtolower( wp_generate_password( 6, false, false ) );
		} while ( isset( $groups[ $id ] ) || ! preg_match( '/^[a-z0-9]{6}$/', $id ) );

		$default = $groups[ self::DEFAULT_GROUP ];
		unset( $groups[ self::DEFAULT_GROUP ] );
		$groups[ $id ]                   = self::clean_group( $id, array( 'title' => $title, 'icon' => $icon, 'color' => $color ) );
		$groups[ self::DEFAULT_GROUP ] = $default;
		self::save_groups( $groups );

		return $id;
	}

	public static function handle_save_settings() {
		self::check_request();

		$groups = self::get_groups();
		$order  = self::sanitize_posted_slugs( 'ordre' );
		$raw    = isset( $_POST['placement'] ) && is_array( $_POST['placement'] ) ? wp_unslash( $_POST['placement'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nettoyé ci-dessous.

		// Ancien formulaire (cases « Dans le menu ») : toujours accepté.
		if ( empty( $raw ) && isset( $_POST['all_menu_slugs'] ) ) {
			$all     = self::sanitize_posted_slugs( 'all_menu_slugs' );
			$visible = self::sanitize_posted_slugs( 'visible_menu_slugs' );
			foreach ( $all as $slug ) {
				$raw[ $slug ] = in_array( $slug, $visible, true ) ? 'principal' : self::DEFAULT_GROUP;
			}
			$order = $all;
		}

		$old_hidden = self::get_hidden_slugs();
		$old_place  = self::get_placement();
		$hidden     = array();
		$place      = array();
		$posted     = array();

		foreach ( $raw as $slug => $gid ) {
			$slug = self::sanitize_menu_slug( $slug );
			$gid  = sanitize_key( $gid );
			if ( ! self::is_hideable_slug( $slug ) || self::is_group_slug( $slug ) ) {
				continue;
			}
			$posted[ $slug ] = true;
			if ( 'principal' !== $gid && isset( $groups[ $gid ] ) ) {
				$hidden[]       = $slug;
				$place[ $slug ] = $gid;
			}
		}

		// Les outils absents de la page (extension désactivée) gardent leur rangement.
		foreach ( $old_hidden as $slug ) {
			if ( ! isset( $posted[ $slug ] ) ) {
				$hidden[]       = $slug;
				$place[ $slug ] = $old_place[ $slug ];
			}
		}

		$order_map = array();
		foreach ( $order as $index => $slug ) {
			$order_map[ $slug ] = $index + 1;
		}
		$next = count( $order_map );
		foreach ( self::get_order_map() as $slug => $weight ) {
			if ( ! isset( $order_map[ $slug ] ) ) {
				$order_map[ $slug ] = ++$next;
			}
		}

		$code = 'enregistre';
		$new  = isset( $_POST['nouveau_groupe'] ) ? sanitize_text_field( wp_unslash( $_POST['nouveau_groupe'] ) ) : '';
		if ( ! empty( $_POST['creer'] ) || '' !== trim( $new ) ) {
			$created = self::create_group( $new );
			$code    = is_wp_error( $created ) ? $created->get_error_code() : 'groupe-cree';
			if ( ! is_wp_error( $created ) ) {
				$order_map[ self::GROUP_PREFIX . $created ] = ++$next;
			}
		}

		update_option( self::OPTION_HIDDEN, array_values( array_unique( $hidden ) ), false );
		update_option( self::OPTION_PLACE, $place, false );
		update_option( self::OPTION_ORDER, $order_map, false );

		self::back_to( 'organiser', $code, isset( $created ) && ! is_wp_error( $created ) ? 'groupe-' . $created : '' );
	}

	public static function handle_save_group() {
		self::check_request();

		$id    = isset( $_POST['groupe'] ) ? sanitize_key( wp_unslash( $_POST['groupe'] ) ) : '';
		$title = isset( $_POST['titre'] ) ? sanitize_text_field( wp_unslash( $_POST['titre'] ) ) : '';
		$icon  = isset( $_POST['icone'] ) ? sanitize_text_field( wp_unslash( $_POST['icone'] ) ) : '';
		$color = isset( $_POST['couleur'] ) ? sanitize_key( wp_unslash( $_POST['couleur'] ) ) : '';

		if ( '' === $id ) {
			$created = self::create_group( $title, $icon, $color );
			if ( is_wp_error( $created ) ) {
				self::back_to( 'groupes', $created->get_error_code() );
			}
			self::back_to( 'groupes', 'groupe-cree', 'groupe-' . $created );
		}

		$groups = self::get_groups();
		if ( ! isset( $groups[ $id ] ) ) {
			self::back_to( 'groupes', 'groupe-nom' );
		}
		if ( '' === trim( $title ) ) {
			self::back_to( 'groupes', 'groupe-nom', 'groupe-' . $id );
		}
		$groups[ $id ] = self::clean_group( $id, array( 'title' => $title, 'icon' => $icon, 'color' => $color ) );
		self::save_groups( $groups );
		self::back_to( 'groupes', 'groupe-modifie', 'groupe-' . $id );
	}

	public static function handle_delete_group() {
		self::check_request();

		$id     = isset( $_POST['groupe'] ) ? sanitize_key( wp_unslash( $_POST['groupe'] ) ) : '';
		$groups = self::get_groups();
		if ( self::DEFAULT_GROUP === $id || ! isset( $groups[ $id ] ) ) {
			self::back_to( 'groupes', 'groupe-nom' );
		}

		// Ses outils reviennent dans le menu principal : rien n'est perdu.
		$placement = self::get_placement();
		$hidden    = array();
		$place     = array();
		foreach ( $placement as $slug => $gid ) {
			if ( $gid !== $id ) {
				$hidden[]       = $slug;
				$place[ $slug ] = $gid;
			}
		}
		$order_map = self::get_order_map();
		unset( $order_map[ $groups[ $id ]['slug'] ], $groups[ $id ] );

		self::save_groups( $groups );
		update_option( self::OPTION_HIDDEN, $hidden, false );
		update_option( self::OPTION_PLACE, $place, false );
		update_option( self::OPTION_ORDER, $order_map, false );
		self::back_to( 'groupes', 'groupe-supprime' );
	}

	public static function handle_reset_settings() {
		self::check_request();
		delete_option( self::OPTION_HIDDEN );
		delete_option( self::OPTION_ORDER );
		delete_option( self::OPTION_PLACE );
		self::back_to( 'sauvegarde', 'reinitialise' );
	}

	public static function handle_export() {
		self::check_request();
		$data = array(
			'format'    => 'logiadmin-menu',
			'version'   => 1,
			'date'      => gmdate( 'c' ),
			'site'      => home_url(),
			'groupes'   => get_option( self::OPTION_GROUPS, array() ),
			'ranges'    => self::get_hidden_slugs(),
			'placement' => get_option( self::OPTION_PLACE, array() ),
			'ordre'     => self::get_order_map(),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="logiadmin-menu-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	public static function handle_import() {
		self::check_request();
		$file = isset( $_FILES['sauvegarde']['tmp_name'] ) ? $_FILES['sauvegarde']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$data = ( $file && is_uploaded_file( $file ) && filesize( $file ) < 500000 ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $data ) || ! isset( $data['format'] ) || 'logiadmin-menu' !== $data['format'] ) {
			self::back_to( 'sauvegarde', 'import-erreur' );
		}

		// Groupes : nettoyés comme à l'enregistrement.
		$groups = array();
		foreach ( (array) ( isset( $data['groupes'] ) ? $data['groupes'] : array() ) as $id => $group ) {
			$id = sanitize_key( $id );
			if ( ( self::DEFAULT_GROUP === $id || preg_match( '/^[a-z0-9]{3,16}$/', $id ) ) && is_array( $group ) && count( $groups ) <= self::MAX_GROUPS ) {
				$groups[ $id ] = self::clean_group( $id, $group );
			}
		}
		$hidden = array_values( array_filter( array_map( array( __CLASS__, 'sanitize_menu_slug' ), (array) ( isset( $data['ranges'] ) ? $data['ranges'] : array() ) ), array( __CLASS__, 'is_hideable_slug' ) ) );
		$place  = array();
		foreach ( (array) ( isset( $data['placement'] ) ? $data['placement'] : array() ) as $slug => $gid ) {
			$slug = self::sanitize_menu_slug( $slug );
			$gid  = sanitize_key( $gid );
			if ( in_array( $slug, $hidden, true ) && isset( $groups[ $gid ] ) ) {
				$place[ $slug ] = $gid;
			}
		}
		$order = array();
		foreach ( (array) ( isset( $data['ordre'] ) ? $data['ordre'] : array() ) as $slug => $weight ) {
			$slug = self::sanitize_menu_slug( $slug );
			if ( self::is_orderable_slug( $slug ) ) {
				$order[ $slug ] = max( 1, (int) $weight );
			}
		}

		self::save_groups( $groups );
		update_option( self::OPTION_HIDDEN, $hidden, false );
		update_option( self::OPTION_PLACE, $place, false );
		update_option( self::OPTION_ORDER, $order, false );
		self::back_to( 'sauvegarde', 'importe' );
	}

	/* ------------------------------------------------------------------
	 * Ordre du menu
	 * ------------------------------------------------------------------ */

	public static function enable_custom_menu_order( $enabled ) {
		return ! empty( self::get_order_map() ) ? true : $enabled;
	}

	public static function filter_menu_order( $menu_order ) {
		$order_map = self::get_order_map();

		if ( empty( $order_map ) || ! is_array( $menu_order ) ) {
			return $menu_order;
		}

		$indexed_items = array();

		foreach ( $menu_order as $index => $slug ) {
			$clean_slug      = self::sanitize_menu_slug( $slug );
			$indexed_items[] = array(
				'slug'     => $slug,
				'weight'   => isset( $order_map[ $clean_slug ] ) ? (int) $order_map[ $clean_slug ] : 100000 + (int) $index,
				'fallback' => (int) $index,
			);
		}

		usort(
			$indexed_items,
			function ( $a, $b ) {
				if ( $a['weight'] === $b['weight'] ) {
					return $a['fallback'] <=> $b['fallback'];
				}

				return $a['weight'] < $b['weight'] ? -1 : 1;
			}
		);

		return wp_list_pluck( $indexed_items, 'slug' );
	}

	/* ------------------------------------------------------------------
	 * Lecture du menu WordPress
	 * ------------------------------------------------------------------ */

	private static function collect_menu_items( $menu ) {
		$items = array();

		foreach ( (array) $menu as $position => $item ) {
			if ( ! is_array( $item ) || empty( $item[2] ) ) {
				continue;
			}

			$slug = self::sanitize_menu_slug( $item[2] );

			if ( ! self::is_orderable_slug( $slug ) || self::is_group_slug( $slug ) ) {
				continue;
			}

			$title = self::clean_menu_title( isset( $item[0] ) ? $item[0] : $slug );

			if ( '' === $title ) {
				$title = $slug;
			}

			$items[ $slug ] = array(
				'slug'       => $slug,
				'title'      => $title,
				'capability' => isset( $item[1] ) && '' !== $item[1] ? (string) $item[1] : 'read',
				'icon'       => isset( $item[6] ) ? (string) $item[6] : '',
				'position'   => $position,
				'fallback'   => is_numeric( $position ) ? (float) $position : count( $items ) + 1,
			);
		}

		return $items;
	}

	private static function sort_items_by_order( $items ) {
		$items     = array_values( $items );
		$order_map = self::get_order_map();

		usort(
			$items,
			function ( $a, $b ) use ( $order_map ) {
				$a_weight = self::sort_weight_for_item( $a, $order_map );
				$b_weight = self::sort_weight_for_item( $b, $order_map );

				if ( $a_weight === $b_weight ) {
					$a_fallback = isset( $a['fallback'] ) ? (float) $a['fallback'] : 0;
					$b_fallback = isset( $b['fallback'] ) ? (float) $b['fallback'] : 0;

					if ( $a_fallback === $b_fallback ) {
						return strcmp( $a['slug'], $b['slug'] );
					}

					return $a_fallback < $b_fallback ? -1 : 1;
				}

				return $a_weight < $b_weight ? -1 : 1;
			}
		);

		return $items;
	}

	private static function sort_weight_for_item( $item, $order_map ) {
		$slug = isset( $item['slug'] ) ? $item['slug'] : '';

		if ( isset( $order_map[ $slug ] ) ) {
			return (int) $order_map[ $slug ];
		}

		$fallback = isset( $item['fallback'] ) ? (float) $item['fallback'] : 100000;

		return 100000 + $fallback;
	}

	private static function collect_submenu_items( $submenu ) {
		$items = array();

		foreach ( (array) $submenu as $parent_slug => $children ) {
			$parent_slug = self::sanitize_menu_slug( $parent_slug );

			foreach ( (array) $children as $child ) {
				if ( ! is_array( $child ) || empty( $child[2] ) ) {
					continue;
				}

				$slug  = self::sanitize_menu_slug( $child[2] );
				$title = self::clean_menu_title( isset( $child[0] ) ? $child[0] : $slug );

				if ( '' === $title ) {
					$title = $slug;
				}

				$items[ $parent_slug ][] = array(
					'slug'        => $slug,
					'title'       => $title,
					'capability'  => isset( $child[1] ) && '' !== $child[1] ? (string) $child[1] : 'read',
					'parent_slug' => $parent_slug,
				);
			}
		}

		return $items;
	}

	/** Données du sous-menu au survol : pour chaque groupe, ses outils et leurs pages. */
	private static function get_menu_panel_data() {
		self::ensure_menu_cache();

		$by_group = self::items_by_group();
		$groups   = array();

		foreach ( self::get_groups() as $gid => $group ) {
			if ( empty( $by_group[ $gid ] ) ) {
				continue;
			}
			$items = array();
			foreach ( $by_group[ $gid ] as $parent ) {
				$children = self::get_visible_submenu_items_for_parent( $parent['slug'] );
				$items[]  = array(
					'slug'     => $parent['slug'],
					'title'    => $parent['title'],
					'url'      => self::admin_url_for_slug( $parent['slug'] ),
					'children' => array_map(
						function ( $child ) use ( $parent ) {
							return array(
								'title' => $child['title'],
								'url'   => self::admin_url_for_slug( $child['slug'], $parent['slug'] ),
							);
						},
						$children
					),
				);
			}
			$groups[] = array(
				'menuId'  => 'toplevel_page_' . $group['slug'],
				'homeUrl' => admin_url( 'admin.php?page=' . $group['slug'] ),
				'items'   => $items,
			);
		}

		return array( 'groups' => $groups );
	}

	private static function get_visible_submenu_items_for_parent( $parent_slug ) {
		$parent_slug = self::sanitize_menu_slug( $parent_slug );

		if ( empty( self::$submenu_items[ $parent_slug ] ) ) {
			return array();
		}

		$children = array();

		foreach ( self::$submenu_items[ $parent_slug ] as $child ) {
			if ( $child['slug'] === $parent_slug || ! current_user_can( $child['capability'] ) ) {
				continue;
			}

			$children[] = $child;
		}

		return $children;
	}

	private static function ensure_menu_cache() {
		if ( ! empty( self::$menu_items ) ) {
			return;
		}

		global $menu, $submenu;

		self::$menu_items    = self::collect_menu_items( $menu );
		self::$submenu_items = self::collect_submenu_items( $submenu );
	}

	private static function get_hidden_slugs() {
		$value = get_option( self::OPTION_HIDDEN, array() );

		if ( ! is_array( $value ) ) {
			return array();
		}

		$value = array_map( array( __CLASS__, 'sanitize_menu_slug' ), $value );
		$value = array_filter( $value, array( __CLASS__, 'is_hideable_slug' ) );

		return array_values( array_unique( $value ) );
	}

	private static function get_order_map() {
		$value = get_option( self::OPTION_ORDER, array() );

		if ( ! is_array( $value ) ) {
			return array();
		}

		$order_map = array();

		foreach ( $value as $slug => $order ) {
			$slug  = self::sanitize_menu_slug( $slug );
			$order = max( 1, (int) $order );

			if ( self::is_orderable_slug( $slug ) ) {
				$order_map[ $slug ] = $order;
			}
		}

		return $order_map;
	}

	private static function sanitize_posted_slugs( $key ) {
		if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- vérifié par check_request().
			return array();
		}

		$raw = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( ! is_array( $raw ) ) {
			$raw = array( $raw );
		}

		$slugs = array_map( array( __CLASS__, 'sanitize_menu_slug' ), $raw );
		$slugs = array_filter( $slugs, array( __CLASS__, 'is_orderable_slug' ) );

		return array_values( array_unique( $slugs ) );
	}

	private static function sanitize_menu_slug( $slug ) {
		return trim( sanitize_text_field( (string) $slug ) );
	}

	private static function is_orderable_slug( $slug ) {
		if ( '' === $slug ) {
			return false;
		}

		if ( 0 === strpos( $slug, 'separator' ) ) {
			return false;
		}

		return self::SETTINGS_SLUG !== $slug;
	}

	private static function is_hideable_slug( $slug ) {
		return self::is_orderable_slug( $slug ) && ! self::is_group_slug( $slug );
	}

	/** Icône d'un élément du menu : Dashicon, image SVG intégrée ou adresse d'image. */
	private static function icon_html( $icon ) {
		$icon = (string) $icon;
		if ( 0 === strpos( $icon, 'dashicons-' ) ) {
			return '<span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		}
		if ( 0 === strpos( $icon, 'data:image/svg+xml;base64,' ) || preg_match( '#^https?://#i', $icon ) ) {
			return '<img src="' . esc_attr( $icon ) . '" alt="">';
		}
		return '<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>';
	}

	private static function clean_menu_title( $title ) {
		$title = (string) $title;
		$title = preg_replace( '/<span[^>]*class=["\'][^"\']*(?:awaiting-mod|update-plugins|plugin-count|pending-count|update-count)[^"\']*["\'][^>]*>.*?<\/span>/is', '', $title );
		// Compteurs et textes pour lecteurs d'écran ajoutés par WordPress (ex. « 0 Comments in moderation »).
		$title = preg_replace( '/<span[^>]*class=["\'][^"\']*(?:screen-reader-text|count-\d+)[^"\']*["\'][^>]*>.*?<\/span>(\s*<\/span>)?/is', '', $title );
		$title = wp_strip_all_tags( $title );
		$title = html_entity_decode( $title, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$title = preg_replace( '/\s+/', ' ', $title );

		return trim( $title );
	}

	private static function admin_url_for_slug( $slug, $parent_slug = '' ) {
		$slug        = html_entity_decode( (string) $slug, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$parent_slug = html_entity_decode( (string) $parent_slug, ENT_QUOTES, get_bloginfo( 'charset' ) );

		if ( '' === $slug ) {
			return admin_url();
		}

		if ( preg_match( '#^(https?:)?//#i', $slug ) ) {
			return $slug;
		}

		if ( self::is_core_admin_file( $slug ) ) {
			return admin_url( $slug );
		}

		if ( '' !== $parent_slug && self::is_core_admin_file( $parent_slug ) ) {
			return self::admin_page_url( admin_url( $parent_slug ), $slug );
		}

		return self::admin_page_url( admin_url( 'admin.php' ), $slug );
	}

	private static function admin_page_url( $base_url, $slug ) {
		$page  = $slug;
		$query = '';

		if ( false !== strpos( $slug, '?' ) ) {
			list( $page, $query ) = explode( '?', $slug, 2 );
		} elseif ( false !== strpos( $slug, '&' ) ) {
			list( $page, $query ) = explode( '&', $slug, 2 );
		}

		$url = add_query_arg( 'page', $page, $base_url );

		if ( '' !== $query ) {
			$url .= false === strpos( $url, '?' ) ? '?' : '&';
			$url .= ltrim( $query, '&' );
		}

		return $url;
	}

	private static function is_core_admin_file( $slug ) {
		$path = wp_parse_url( $slug, PHP_URL_PATH );

		if ( ! is_string( $path ) || false === strpos( $path, '.php' ) ) {
			return false;
		}

		$path = ltrim( $path, '/' );

		return file_exists( ABSPATH . 'wp-admin/' . $path );
	}
}

Logiprof_Admin_Menu_Manager::init();
