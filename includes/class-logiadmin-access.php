<?php
/**
 * LogiAdmin : accès réservé à un seul compte administrateur.
 *
 * Le compte propriétaire est le seul à voir le menu LogiAdmin, ses pages, ses enregistrements
 * et ses boutons sur le site (« ↔ Marges », « Voir l'accueil public »). Ce que les outils font
 * pour les visiteurs (accueil selon le groupe, compteurs, PDF, largeur des leçons, groupes du
 * menu) continue de fonctionner pour tout le monde.
 *
 * Propriétaire : option « logiadmin_owner ». Tant qu'il n'y en a pas, le premier administrateur
 * qui ouvre l'administration après la mise à jour le devient (c'est celui qui l'installe).
 * Secours : define( 'LOGIADMIN_OWNER', 'identifiant' ); dans wp-config.php désigne le compte.
 */

defined( 'ABSPATH' ) || exit;

final class LogiAdmin_Access {
	const OPTION = 'logiadmin_owner';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'claim' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'gate' ), 2 );
		add_action( 'admin_menu', array( __CLASS__, 'hide_menu' ), 100000 );
		add_action( 'admin_post_logiadmin_set_owner', array( __CLASS__, 'handle_set_owner' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LOGIADMIN_FILE ), array( __CLASS__, 'plugin_links' ), 99 );
	}

	/** Identifiant du compte propriétaire, ou 0 s'il n'y en a pas (ou plus). */
	public static function owner_id() {
		$id = 0;
		if ( defined( 'LOGIADMIN_OWNER' ) && LOGIADMIN_OWNER ) {
			$value = LOGIADMIN_OWNER;
			$user  = is_numeric( $value ) ? get_user_by( 'id', (int) $value ) : ( get_user_by( 'login', (string) $value ) ?: get_user_by( 'email', (string) $value ) );
			$id    = $user ? (int) $user->ID : 0;
		} else {
			$id = (int) get_option( self::OPTION, 0 );
		}
		// Compte supprimé ou qui n'est plus administrateur : l'accès n'est plus réservé.
		return ( $id && user_can( $id, 'manage_options' ) ) ? $id : 0;
	}

	/** Vrai pour le compte propriétaire (ou pour un administrateur tant qu'il n'y a pas de propriétaire). */
	public static function is_owner( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, 'manage_options' ) ) {
			return false;
		}
		$owner = self::owner_id();
		return ! $owner || $owner === $user_id;
	}

	/** Premier administrateur qui ouvre l'administration : il devient propriétaire. */
	public static function claim() {
		if ( self::owner_id() || defined( 'LOGIADMIN_OWNER' ) || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::OPTION, get_current_user_id(), false );
	}

	/** Pages LogiAdmin réservées (les pages des groupes du menu restent ouvertes : ce sont des menus). */
	private static function is_reserved_page( $page ) {
		if ( '' === $page || 'logiprof-admin-menu-manager' === $page || 0 === strpos( $page, 'logiprof-amm-g-' ) ) {
			return false;
		}
		if ( LogiAdmin::PARENT_SLUG === $page ) {
			return true;
		}
		foreach ( LogiAdmin::modules() as $module ) {
			if ( $page === $module['page'] || 0 === strpos( $page, $module['page'] . '-' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Une action (admin-post ou ajax) appartient-elle à LogiAdmin ? On regarde le fichier qui la traite. */
	private static function is_logiadmin_hook( $hook ) {
		global $wp_filter;
		if ( empty( $wp_filter[ $hook ] ) ) {
			return false;
		}
		$dir = wp_normalize_path( LOGIADMIN_DIR );
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$fn = $callback['function'];
				try {
					if ( is_array( $fn ) ) {
						$ref = new ReflectionMethod( $fn[0], $fn[1] );
					} elseif ( is_string( $fn ) && false !== strpos( $fn, '::' ) ) {
						$ref = new ReflectionMethod( $fn );
					} else {
						$ref = new ReflectionFunction( $fn );
					}
					if ( 0 === strpos( wp_normalize_path( (string) $ref->getFileName() ), $dir ) ) {
						return true;
					}
				} catch ( ReflectionException $e ) {
					continue;
				}
			}
		}
		return false;
	}

	/** Les autres comptes ne peuvent ni ouvrir une page LogiAdmin ni lancer une de ses actions. */
	public static function gate() {
		if ( self::is_owner() ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$deny = self::is_reserved_page( $page );

		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $deny && '' !== $action ) {
			$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
			if ( wp_doing_ajax() ) {
				$deny = self::is_logiadmin_hook( 'wp_ajax_' . $action );
			} elseif ( 'admin-post.php' === $script ) {
				$deny = self::is_logiadmin_hook( 'admin_post_' . $action );
			}
		}

		if ( $deny ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( array( 'message' => __( 'LogiAdmin est réservé à un autre compte.', 'logiadmin' ) ), 403 );
			}
			wp_die( esc_html__( 'LogiAdmin est réservé au compte de son propriétaire.', 'logiadmin' ), esc_html__( 'Accès réservé', 'logiadmin' ), array( 'response' => 403, 'back_link' => true ) );
		}
	}

	/** Le menu LogiAdmin (et ses pages) n'apparaît qu'au propriétaire. */
	public static function hide_menu() {
		if ( ! self::is_owner() ) {
			remove_menu_page( LogiAdmin::PARENT_SLUG );
		}
	}

	/** Liste des extensions : les autres comptes n'ont pas les liens pour désactiver ou supprimer LogiAdmin. */
	public static function plugin_links( $links ) {
		if ( self::is_owner() ) {
			return $links;
		}
		return array( '<span class="description">' . esc_html__( 'Réservé au compte propriétaire', 'logiadmin' ) . '</span>' );
	}

	/** Carte « Accès » du tableau de bord. */
	public static function render_card() {
		$owner  = get_userdata( self::owner_id() );
		$admins = get_users( array( 'role__in' => array( 'administrator' ), 'fields' => array( 'ID', 'display_name', 'user_login' ), 'orderby' => 'display_name' ) );
		?>
		<section class="lad-card logiadmin-access" id="logiadmin-acces">
			<h2><?php esc_html_e( 'Accès à LogiAdmin', 'logiadmin' ); ?></h2>
			<?php if ( $owner ) : ?>
				<p><?php echo wp_kses( sprintf( /* translators: 1: nom, 2: identifiant */ __( 'LogiAdmin est réservé à votre compte : <strong>%1$s</strong> (%2$s). Les autres comptes, même administrateurs, ne voient ni son menu ni ses réglages.', 'logiadmin' ), esc_html( $owner->display_name ), esc_html( $owner->user_login ) ), array( 'strong' => array() ) ); ?></p>
			<?php endif; ?>
			<?php if ( defined( 'LOGIADMIN_OWNER' ) ) : ?>
				<p class="description"><?php esc_html_e( 'Le compte est fixé dans wp-config.php (LOGIADMIN_OWNER).', 'logiadmin' ); ?></p>
			<?php elseif ( count( $admins ) > 1 ) : ?>
				<details>
					<summary><?php esc_html_e( 'Confier LogiAdmin à un autre compte administrateur', 'logiadmin' ); ?></summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lad-inline-form">
						<?php wp_nonce_field( 'logiadmin_set_owner' ); ?>
						<input type="hidden" name="action" value="logiadmin_set_owner">
						<label class="screen-reader-text" for="logiadmin-owner"><?php esc_html_e( 'Nouveau propriétaire', 'logiadmin' ); ?></label>
						<select id="logiadmin-owner" name="owner">
							<?php foreach ( $admins as $admin ) : ?>
								<?php if ( (int) $admin->ID !== self::owner_id() ) : ?>
									<option value="<?php echo (int) $admin->ID; ?>"><?php echo esc_html( $admin->display_name . ' (' . $admin->user_login . ')' ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="button" data-logiadmin-confirm="<?php esc_attr_e( 'Confier LogiAdmin à ce compte ? Vous n’y aurez plus accès.', 'logiadmin' ); ?>"><?php esc_html_e( 'Confier', 'logiadmin' ); ?></button>
					</form>
				</details>
			<?php endif; ?>
		</section>
		<?php
	}

	public static function handle_set_owner() {
		if ( ! self::is_owner() ) {
			wp_die( esc_html__( 'Accès réservé.', 'logiadmin' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'logiadmin_set_owner' );
		$id = isset( $_POST['owner'] ) ? absint( $_POST['owner'] ) : 0;
		if ( $id && user_can( $id, 'manage_options' ) && ! defined( 'LOGIADMIN_OWNER' ) ) {
			update_option( self::OPTION, $id, false );
		}
		wp_safe_redirect( admin_url( 'index.php' ) );
		exit;
	}
}
