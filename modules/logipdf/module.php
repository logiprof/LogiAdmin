<?php
/**
 * Module LogiAdmin : LogiPDF
 *
 * Affiche les PDF des leçons et des pages sans l'extension PDF Embedder.
 * - Reprend tels quels les PDF déjà publiés avec PDF Embedder (bloc « pdfemb/… » et code court [pdf-embedder]) :
 *   rien n'est modifié dans les contenus, LogiPDF les affiche quand PDF Embedder est désactivé.
 * - Tant que PDF Embedder est actif, LogiPDF le laisse faire (aucun doublon).
 * - Nouveau bloc « PDF (LogiPDF) » et code court [logipdf url="…"] pour les prochains PDF.
 * - Page d'inventaire : tous les contenus qui affichent un PDF, avec une vérification du fichier.
 * Lecteur : PDF.js (Mozilla, licence Apache 2.0), inclus dans l'extension : aucun service extérieur.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LogiAdmin_LogiPDF {

	const PAGE   = 'logiadmin-logipdf';
	const SCRIPT = 'logiadmin-logipdf';

	private static $needs_assets = false;

	const OPTION = 'logipdf_settings';

	/** Réglages d'affichage : valeurs du site (page LogiAdmin › LogiPDF), modifiables PDF par PDF. */
	const DEFAULTS = array(
		'height'     => 0,        // px ; 0 = automatique (85 % de l'écran)
		'width'      => 0,        // px ; 0 = toute la largeur disponible
		'zoom'       => 'width',  // width = largeur, page = page entière, ou pourcentage (50 à 300)
		'mode'       => 'scroll', // scroll = défilement, single = une page à la fois
		'toolbar'    => 'top',    // top, bottom, hidden
		'download'   => 'auto',   // auto (oui sauf PDF sécurisés), 1, 0
		'fullscreen' => '1',
		'name'       => '1',      // afficher le nom du fichier / titre dans la barre
		'align'      => 'center', // left, center
	);

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return self::normalize( array_merge( self::DEFAULTS, is_array( $saved ) ? $saved : array() ) );
	}

	public static function normalize( array $o ) {
		$z = (string) ( $o['zoom'] ?? 'width' );
		if ( ! in_array( $z, array( 'width', 'page' ), true ) ) {
			$z = (string) max( 50, min( 300, (int) $z ?: 100 ) );
		}
		$h = (int) ( $o['height'] ?? 0 );
		$w = (int) ( $o['width'] ?? 0 );
		return array(
			'height'     => ( $h >= 200 && $h <= 3000 ) ? $h : 0,
			'width'      => ( $w >= 200 && $w <= 3000 ) ? $w : 0,
			'zoom'       => $z,
			'mode'       => 'single' === ( $o['mode'] ?? '' ) ? 'single' : 'scroll',
			'toolbar'    => in_array( $o['toolbar'] ?? '', array( 'top', 'bottom', 'hidden' ), true ) ? $o['toolbar'] : 'top',
			'download'   => in_array( (string) ( $o['download'] ?? '' ), array( '1', '0' ), true ) ? (string) $o['download'] : 'auto',
			'fullscreen' => '0' === (string) ( $o['fullscreen'] ?? '1' ) ? '0' : '1',
			'name'       => '0' === (string) ( $o['name'] ?? '1' ) ? '0' : '1',
			'align'      => 'left' === ( $o['align'] ?? '' ) ? 'left' : 'center',
		);
	}

	/** Réglages d'un PDF : ceux du site, remplacés par ceux qui sont précisés (valeur vide = réglage du site). */
	private static function options_for( array $over ) {
		$o = self::settings();
		foreach ( $over as $k => $v ) {
			if ( array_key_exists( $k, self::DEFAULTS ) && '' !== (string) $v && null !== $v ) {
				$o[ $k ] = $v;
			}
		}
		return self::normalize( $o );
	}

	private static function yes_no( $v ) {
		if ( '' === (string) $v || null === $v ) {
			return '';
		}
		return in_array( strtolower( (string) $v ), array( '1', 'on', 'yes', 'true', 'oui' ), true ) ? '1' : '0';
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 30 );
		add_filter( 'render_block', array( __CLASS__, 'render_legacy_block' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_file' ), 0 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'print_assets' ), 5 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'admin_post_logipdf_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_logipdf_convert', array( __CLASS__, 'handle_convert' ) );
	}

	/** PDF Embedder (gratuit ou Premium) est-il encore actif ? */
	public static function embedder_active() {
		return shortcode_exists( 'pdf-embedder' ) && ! self::$owns_shortcode;
	}

	private static $owns_shortcode = false;

	public static function register() {
		// Ancien code court de PDF Embedder : repris seulement si l'extension n'est plus là.
		if ( ! shortcode_exists( 'pdf-embedder' ) ) {
			add_shortcode( 'pdf-embedder', array( __CLASS__, 'shortcode' ) );
			self::$owns_shortcode = true;
		}
		add_shortcode( 'logipdf', array( __CLASS__, 'shortcode' ) );

		wp_register_script( self::SCRIPT . '-pdfjs', LOGIADMIN_URL . 'modules/logipdf/assets/pdfjs/pdf.min.js', array(), '3.11.174', true );
		wp_register_script( self::SCRIPT, LOGIADMIN_URL . 'modules/logipdf/assets/logipdf.js', array( self::SCRIPT . '-pdfjs' ), LOGIADMIN_VERSION, true );
		wp_register_style( self::SCRIPT, LOGIADMIN_URL . 'modules/logipdf/assets/logipdf.css', array(), LOGIADMIN_VERSION );

		if ( function_exists( 'register_block_type' ) ) {
			wp_register_script( self::SCRIPT . '-editor', LOGIADMIN_URL . 'modules/logipdf/assets/editor.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), LOGIADMIN_VERSION, true );
			wp_add_inline_script( self::SCRIPT . '-editor', 'window.LogiPDF = window.LogiPDF || {}; window.LogiPDF.site = ' . wp_json_encode( self::settings() ) . ';', 'before' );
			register_block_type(
				'logiadmin/pdf',
				array(
					'api_version'     => 2,
					'editor_script'   => self::SCRIPT . '-editor',
					'render_callback' => array( __CLASS__, 'render_block_logipdf' ),
					'attributes'      => array(
						'id'         => array( 'type' => 'number', 'default' => 0 ),
						'url'        => array( 'type' => 'string', 'default' => '' ),
						'title'      => array( 'type' => 'string', 'default' => '' ),
						'height'     => array( 'type' => 'number', 'default' => 0 ),
						'width'      => array( 'type' => 'number', 'default' => 0 ),
						'zoom'       => array( 'type' => 'string', 'default' => '' ),
						'mode'       => array( 'type' => 'string', 'default' => '' ),
						'toolbar'    => array( 'type' => 'string', 'default' => '' ),
						'download'   => array( 'type' => 'string', 'default' => '' ),
						'fullscreen' => array( 'type' => 'string', 'default' => '' ),
						'name'       => array( 'type' => 'string', 'default' => '' ),
						'align'      => array( 'type' => 'string', 'default' => '' ),
					),
				)
			);
		}
	}

	/* ------------------------------------------------------------------
	 * Rendu
	 * ------------------------------------------------------------------ */

	/**
	 * [logipdf url="…" height="900" width="700" zoom="page|width|120" mode="single|scroll" toolbar="top|bottom|hidden"
	 *          download="oui|non" fullscreen="oui|non" title="…"] — et l'ancien [pdf-embedder …] (width="max", toolbar="none"…).
	 */
	public static function shortcode( $atts ) {
		$a = array_change_key_case( (array) $atts, CASE_LOWER );
		$o = array(
			'height'     => self::px( $a['height'] ?? '' ),
			'width'      => self::px( $a['width'] ?? '' ),
			'zoom'       => (string) ( $a['zoom'] ?? '' ),
			'mode'       => (string) ( $a['mode'] ?? '' ),
			'toolbar'    => self::toolbar( $a['toolbar'] ?? '' ),
			'download'   => self::yes_no( $a['download'] ?? '' ),
			'fullscreen' => self::yes_no( $a['fullscreen'] ?? '' ),
		);
		return self::viewer( (string) ( $a['url'] ?? '' ), (int) ( $a['id'] ?? 0 ), (string) ( $a['title'] ?? '' ), $o );
	}

	/** « max », « auto » ou vide = réglage du site ; sinon un nombre de pixels. */
	private static function px( $v ) {
		$v = strtolower( trim( (string) $v ) );
		return ( '' === $v || 'max' === $v || 'auto' === $v ) ? '' : (int) $v;
	}

	private static function toolbar( $v ) {
		$v = strtolower( (string) $v );
		if ( 'none' === $v || 'hidden' === $v ) {
			return 'hidden';
		}
		if ( 'bottom' === $v || 'top' === $v ) {
			return $v;
		}
		return 'both' === $v ? 'top' : '';
	}

	public static function render_block_logipdf( $attrs ) {
		$o = array();
		foreach ( array_keys( self::DEFAULTS ) as $k ) {
			$o[ $k ] = isset( $attrs[ $k ] ) ? $attrs[ $k ] : '';
		}
		$o['height'] = ! empty( $attrs['height'] ) ? (int) $attrs['height'] : '';
		$o['width']  = ! empty( $attrs['width'] ) ? (int) $attrs['width'] : '';
		return self::viewer( (string) ( $attrs['url'] ?? '' ), (int) ( $attrs['id'] ?? 0 ), (string) ( $attrs['title'] ?? '' ), $o );
	}

	/**
	 * Blocs publiés avec PDF Embedder (« pdfemb/… »). Quand l'extension est désactivée, WordPress ne sait plus
	 * les afficher : LogiPDF reprend leurs réglages (adresse, identifiant du média, hauteur) sans toucher au contenu.
	 */
	public static function render_legacy_block( $content, $block ) {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( 0 !== strpos( $name, 'pdfemb/' ) && false === strpos( $name, 'pdf-embedder' ) ) {
			return $content;
		}
		if ( function_exists( 'WP_Block_Type_Registry' ) || class_exists( 'WP_Block_Type_Registry' ) ) {
			if ( WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				return $content; // PDF Embedder est encore actif : il s'en charge.
			}
		}
		$a   = isset( $block['attrs'] ) ? (array) $block['attrs'] : array();
		$url = (string) ( $a['url'] ?? $a['pdfUrl'] ?? $a['src'] ?? '' );
		$id  = (int) ( $a['pdfID'] ?? $a['pdfId'] ?? $a['id'] ?? $a['mediaId'] ?? 0 );
		if ( '' === $url && ! $id ) {
			// Ancien format : le code court se trouve dans le contenu enregistré du bloc.
			if ( preg_match( '/\[pdf-embedder[^\]]*\]/', (string) ( $block['innerHTML'] ?? '' ), $m ) ) {
				return do_shortcode( $m[0] );
			}
			return $content;
		}
		return self::viewer( $url, $id, (string) ( $a['title'] ?? '' ), self::legacy_options( $a ) );
	}

	/** Réglages enregistrés dans un ancien bloc PDF Embedder (largeur, hauteur, barre d'outils). */
	private static function legacy_options( array $a ) {
		return array(
			'height'  => self::px( $a['height'] ?? '' ),
			'width'   => self::px( $a['width'] ?? '' ),
			'toolbar' => self::toolbar( $a['toolbar'] ?? '' ),
		);
	}

	/** Adresse servie au lecteur : les PDF « sécurisés » de PDF Embedder Premium passent par LogiPDF. */
	private static function resolve( $url, $id ) {
		if ( $id && ( '' === $url ) ) {
			$url = (string) wp_get_attachment_url( $id );
		}
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES ) );
		if ( '' === $url ) {
			return array( '', false );
		}
		$up   = wp_get_upload_dir();
		$base = trailingslashit( set_url_scheme( $up['baseurl'] ) );
		$test = set_url_scheme( $url );
		if ( 0 === strpos( $test, $base ) ) {
			$rel = rawurldecode( substr( $test, strlen( $base ) ) );
			$rel = preg_replace( '/[?#].*$/', '', $rel );
			// Dossier protégé de PDF Embedder Premium (« securepdfs ») : le fichier n'est pas accessible directement.
			if ( 0 === strpos( $rel, 'securepdfs/' ) ) {
				return array( add_query_arg( array( 'logipdf_file' => rawurlencode( $rel ) ), home_url( '/' ) ), true );
			}
		}
		return array( $url, false );
	}

	public static function viewer( $url, $id = 0, $title = '', array $over = array() ) {
		list( $src, $secure ) = self::resolve( $url, $id );
		if ( '' === $src ) {
			return current_user_can( 'edit_posts' ) ? '<p class="logipdf-missing">' . esc_html__( 'LogiPDF : aucun fichier PDF choisi.', 'logiadmin' ) . '</p>' : '';
		}
		$o        = self::options_for( $over );
		$download = 'auto' === $o['download'] ? ! $secure : '1' === $o['download'];
		self::$needs_assets = true;
		$label = '' !== $title ? $title : wp_basename( (string) wp_parse_url( $url ?: $src, PHP_URL_PATH ) );
		$style = array();
		if ( $o['height'] ) {
			$style[] = '--logipdf-h:' . (int) $o['height'] . 'px';
		}
		if ( $o['width'] ) {
			$style[] = 'max-width:' . (int) $o['width'] . 'px';
		}
		$classes = 'logipdf logipdf-bar-' . $o['toolbar'] . ' logipdf-align-' . $o['align'] . ( 'single' === $o['mode'] ? ' logipdf-single' : '' );
		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" data-logipdf data-src="<?php echo esc_url( $src ); ?>" data-zoom="<?php echo esc_attr( $o['zoom'] ); ?>" data-mode="<?php echo esc_attr( $o['mode'] ); ?>"<?php echo $style ? ' style="' . esc_attr( implode( ';', $style ) ) . '"' : ''; ?>>
			<?php if ( 'hidden' !== $o['toolbar'] ) : ?>
			<div class="logipdf-bar" role="toolbar" aria-label="<?php esc_attr_e( 'Lecteur PDF', 'logiadmin' ); ?>">
				<span class="logipdf-name" title="<?php echo esc_attr( $label ); ?>"><?php echo '1' === $o['name'] ? esc_html( $label ) : ''; ?></span>
				<span class="logipdf-pages"><button type="button" data-act="prev" aria-label="<?php esc_attr_e( 'Page précédente', 'logiadmin' ); ?>">‹</button><span data-page>–</span><button type="button" data-act="next" aria-label="<?php esc_attr_e( 'Page suivante', 'logiadmin' ); ?>">›</button></span>
				<span class="logipdf-zoom"><button type="button" data-act="out" aria-label="<?php esc_attr_e( 'Réduire', 'logiadmin' ); ?>">−</button><button type="button" data-act="fit" aria-label="<?php esc_attr_e( 'Ajuster', 'logiadmin' ); ?>" title="<?php esc_attr_e( 'Ajuster à la largeur / à la page', 'logiadmin' ); ?>">↔</button><button type="button" data-act="in" aria-label="<?php esc_attr_e( 'Agrandir', 'logiadmin' ); ?>">+</button></span>
				<?php if ( '1' === $o['fullscreen'] ) : ?><button type="button" data-act="full" aria-label="<?php esc_attr_e( 'Plein écran', 'logiadmin' ); ?>">⛶</button><?php endif; ?>
				<?php if ( $download ) : ?><a class="logipdf-dl" href="<?php echo esc_url( $src ); ?>" download aria-label="<?php esc_attr_e( 'Télécharger le PDF', 'logiadmin' ); ?>">⤓</a><?php endif; ?>
			</div>
			<?php endif; ?>
			<div class="logipdf-view" data-view tabindex="0"><p class="logipdf-loading"><?php esc_html_e( 'Chargement du PDF…', 'logiadmin' ); ?></p></div>
			<noscript><p><a href="<?php echo esc_url( $src ); ?>"><?php esc_html_e( 'Ouvrir le PDF', 'logiadmin' ); ?></a></p></noscript>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/** Aperçu dans l'éditeur : le lecteur fonctionne aussi dans le bloc. */
	public static function editor_assets() {
		if ( ! is_admin() ) {
			return;
		}
		self::$needs_assets = true;
		self::print_assets();
	}

	public static function print_assets() {
		if ( ! self::$needs_assets ) {
			return;
		}
		wp_enqueue_style( self::SCRIPT );
		wp_enqueue_script( self::SCRIPT );
		wp_localize_script(
			self::SCRIPT,
			'LogiPDF',
			array(
				'worker' => LOGIADMIN_URL . 'modules/logipdf/assets/pdfjs/pdf.worker.min.js?ver=3.11.174',
				'site'   => self::settings(),
				'error'  => __( 'Impossible d’afficher ce PDF.', 'logiadmin' ),
				'open'   => __( 'Ouvrir le PDF', 'logiadmin' ),
			)
		);
	}

	/* ------------------------------------------------------------------
	 * PDF « sécurisés » de PDF Embedder Premium (dossier uploads/securepdfs)
	 * ------------------------------------------------------------------ */

	public static function maybe_serve_file() {
		if ( empty( $_GET['logipdf_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! is_user_logged_in() ) {
			status_header( 403 );
			exit( esc_html__( 'Connexion obligatoire pour voir ce document.', 'logiadmin' ) );
		}
		$rel  = rawurldecode( (string) wp_unslash( $_GET['logipdf_file'] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$up   = wp_get_upload_dir();
		$root = realpath( trailingslashit( $up['basedir'] ) . 'securepdfs' );
		$path = realpath( trailingslashit( $up['basedir'] ) . ltrim( $rel, '/' ) );
		if ( ! $root || ! $path || 0 !== strpos( $path, $root . DIRECTORY_SEPARATOR ) || 'pdf' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) || ! is_readable( $path ) ) {
			status_header( 404 );
			exit( esc_html__( 'Document introuvable.', 'logiadmin' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: inline; filename="' . rawurlencode( basename( $path ) ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/* ------------------------------------------------------------------
	 * Réglages et conversion (administration)
	 * ------------------------------------------------------------------ */

	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires.', 'logiadmin' ) );
		}
		check_admin_referer( 'logipdf_save' );
		$in = array();
		foreach ( array_keys( self::DEFAULTS ) as $k ) {
			$in[ $k ] = isset( $_POST[ 'logipdf_' . $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'logipdf_' . $k ] ) ) : '';
		}
		if ( 'pct' === $in['zoom'] ) {
			$in['zoom'] = (string) (int) ( $_POST['logipdf_zoom_pct'] ?? 100 );
		}
		foreach ( array( 'fullscreen', 'name' ) as $k ) {
			$in[ $k ] = empty( $_POST[ 'logipdf_' . $k ] ) ? '0' : '1';
		}
		update_option( self::OPTION, self::normalize( $in ), false );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'logipdf_ok' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Bloc LogiPDF équivalent à un ancien bloc ou code court PDF Embedder (mêmes fichier, largeur, hauteur, barre). */
	private static function logipdf_block_markup( array $a, $id, $url ) {
		$attrs = array_filter(
			array(
				'id'      => (int) $id,
				'url'     => (string) $url,
				'height'  => (int) self::px( $a['height'] ?? '' ),
				'width'   => (int) self::px( $a['width'] ?? '' ),
				'toolbar' => self::toolbar( $a['toolbar'] ?? '' ),
				'title'   => (string) ( $a['title'] ?? '' ),
			)
		);
		return '<!-- wp:logiadmin/pdf ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' /-->';
	}

	/** Remplace dans un contenu les anciens blocs / codes courts PDF Embedder par le bloc LogiPDF. Renvoie le nombre de PDF convertis. */
	public static function convert_content( &$content ) {
		$n = 0;
		// Blocs « pdfemb/… » (auto-fermants ou non).
		$content = preg_replace_callback(
			'#<!-- wp:(pdfemb/[a-z0-9-]+)(\s+(\{.*?\}))?\s*(/-->|-->(.*?)<!-- /wp:\1 -->)#s',
			static function ( $m ) use ( &$n ) {
				$a   = isset( $m[3] ) && '' !== $m[3] ? (array) json_decode( $m[3], true ) : array();
				$url = (string) ( $a['url'] ?? $a['pdfUrl'] ?? '' );
				$id  = (int) ( $a['pdfID'] ?? $a['pdfId'] ?? $a['id'] ?? 0 );
				if ( '' === $url && ! $id && isset( $m[5] ) && preg_match( '/\[pdf-embedder([^\]]*)\]/', $m[5], $sc ) ) {
					$a   = array_merge( $a, (array) shortcode_parse_atts( $sc[1] ) );
					$url = (string) ( $a['url'] ?? '' );
				}
				if ( '' === $url && ! $id ) {
					return $m[0];
				}
				++$n;
				return self::logipdf_block_markup( $a, $id, $url );
			},
			$content
		);
		// Code court seul dans un bloc « Code court ».
		$content = preg_replace_callback(
			'#<!-- wp:shortcode -->\s*\[pdf-embedder([^\]]*)\]\s*<!-- /wp:shortcode -->#',
			static function ( $m ) use ( &$n ) {
				$a = (array) shortcode_parse_atts( $m[1] );
				if ( empty( $a['url'] ) ) {
					return $m[0];
				}
				++$n;
				return self::logipdf_block_markup( $a, 0, (string) $a['url'] );
			},
			$content
		);
		return $n;
	}

	public static function handle_convert() {
		check_admin_referer( 'logipdf_convert' );
		$ids = isset( $_POST['post_id'] ) && 'all' !== $_POST['post_id'] ? array( (int) $_POST['post_id'] ) : wp_list_pluck( wp_list_pluck( self::inventory(), 'post' ), 'ID' );
		$done = 0;
		$pdfs = 0;
		foreach ( $ids as $pid ) {
			$p = get_post( (int) $pid );
			if ( ! $p || ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$c = $p->post_content;
			$n = self::convert_content( $c );
			if ( $n ) {
				// Une révision est créée : on peut revenir à la version précédente depuis l'éditeur (Révisions).
				wp_update_post( wp_slash( array( 'ID' => $p->ID, 'post_content' => $c ) ) );
				++$done;
				$pdfs += $n;
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'logipdf_ok' => 'converted', 'n' => $pdfs, 'c' => $done ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function render_settings_form() {
		$o   = self::settings();
		$pct = ctype_digit( (string) $o['zoom'] );
		$sel = static function ( $name, $value, $choices ) {
			$h = '<select name="logipdf_' . esc_attr( $name ) . '">';
			foreach ( $choices as $k => $label ) {
				$h .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $value, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $h . '</select>';
		};
		echo '<h2>' . esc_html__( 'Affichage des PDF (réglages du site)', 'logiadmin' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'S’appliquent à tous les PDF. Chaque bloc « PDF (LogiPDF) » peut les remplacer dans ses réglages (barre latérale de l’éditeur).', 'logiadmin' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="logipdf_save">';
		wp_nonce_field( 'logipdf_save' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Hauteur du lecteur', 'logiadmin' ) . '</th><td><input type="number" min="0" max="3000" step="50" name="logipdf_height" value="' . esc_attr( $o['height'] ) . '" class="small-text"> px <span class="description">' . esc_html__( '0 = automatique (85 % de la hauteur de l’écran)', 'logiadmin' ) . '</span></td></tr>';
		echo '<tr><th>' . esc_html__( 'Largeur maximale', 'logiadmin' ) . '</th><td><input type="number" min="0" max="3000" step="50" name="logipdf_width" value="' . esc_attr( $o['width'] ) . '" class="small-text"> px <span class="description">' . esc_html__( '0 = toute la largeur disponible', 'logiadmin' ) . '</span> &nbsp; ' . $sel( 'align', $o['align'], array( 'center' => __( 'centré', 'logiadmin' ), 'left' => __( 'à gauche', 'logiadmin' ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Zoom à l’ouverture', 'logiadmin' ) . '</th><td>' . $sel( 'zoom', $pct ? 'pct' : $o['zoom'], array( 'width' => __( 'Ajusté à la largeur', 'logiadmin' ), 'page' => __( 'Page entière visible', 'logiadmin' ), 'pct' => __( 'Taille fixe…', 'logiadmin' ) ) ) . ' <input type="number" min="50" max="300" step="10" name="logipdf_zoom_pct" value="' . esc_attr( $pct ? $o['zoom'] : 100 ) . '" class="small-text"> %</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Lecture', 'logiadmin' ) . '</th><td>' . $sel( 'mode', $o['mode'], array( 'scroll' => __( 'Défilement (toutes les pages à la suite)', 'logiadmin' ), 'single' => __( 'Une page à la fois (boutons ‹ ›)', 'logiadmin' ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Barre d’outils', 'logiadmin' ) . '</th><td>' . $sel( 'toolbar', $o['toolbar'], array( 'top' => __( 'En haut', 'logiadmin' ), 'bottom' => __( 'En bas', 'logiadmin' ), 'hidden' => __( 'Masquée', 'logiadmin' ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Bouton Télécharger', 'logiadmin' ) . '</th><td>' . $sel( 'download', $o['download'], array( 'auto' => __( 'Oui, sauf PDF sécurisés', 'logiadmin' ), '1' => __( 'Toujours', 'logiadmin' ), '0' => __( 'Jamais', 'logiadmin' ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>' . esc_html__( 'Autres', 'logiadmin' ) . '</th><td><label><input type="checkbox" name="logipdf_fullscreen" value="1"' . checked( '1', $o['fullscreen'], false ) . '> ' . esc_html__( 'Bouton Plein écran', 'logiadmin' ) . '</label><br><label><input type="checkbox" name="logipdf_name" value="1"' . checked( '1', $o['name'], false ) . '> ' . esc_html__( 'Nom du PDF dans la barre', 'logiadmin' ) . '</label></td></tr>';
		echo '</table>';
		submit_button( __( 'Enregistrer les réglages', 'logiadmin' ) );
		echo '</form>';
	}

	/* ------------------------------------------------------------------
	 * Inventaire (administration)
	 * ------------------------------------------------------------------ */

	public static function admin_menu() {
		add_submenu_page( logiprof_admin_menu_parent_slug(), __( 'LogiPDF', 'logiadmin' ), __( 'LogiPDF', 'logiadmin' ), 'edit_posts', self::PAGE, array( __CLASS__, 'render_admin' ) );
	}

	/** Tous les contenus qui affichent un PDF (PDF Embedder ou LogiPDF). Lecture seule. */
	public static function inventory() {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT ID, post_title, post_type, post_status, post_content FROM {$wpdb->posts}
			 WHERE post_status IN ('publish','private','draft','pending','future')
			   AND post_type NOT IN ('revision','nav_menu_item')
			   AND ( post_content LIKE '%wp:pdfemb%' OR post_content LIKE '%[pdf-embedder%' OR post_content LIKE '%wp:logiadmin/pdf%' OR post_content LIKE '%[logipdf%' )
			 ORDER BY post_type, post_title"
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$items = array();
			foreach ( parse_blocks( $r->post_content ) as $b ) {
				self::collect_block( $b, $items );
			}
			if ( preg_match_all( '/\[(pdf-embedder|logipdf)\b([^\]]*)\]/', $r->post_content, $mm, PREG_SET_ORDER ) ) {
				foreach ( $mm as $m ) {
					$a       = shortcode_parse_atts( $m[2] );
					$items[] = array( 'via' => '[' . $m[1] . ']', 'url' => (string) ( $a['url'] ?? '' ), 'id' => (int) ( $a['id'] ?? 0 ) );
				}
			}
			$items = array_values( array_unique( $items, SORT_REGULAR ) );
			foreach ( $items as &$it ) {
				$it['ok'] = self::file_exists_for( $it['url'], $it['id'] );
			}
			unset( $it );
			$out[] = array( 'post' => $r, 'items' => $items );
		}
		return $out;
	}

	private static function collect_block( $b, &$items ) {
		$name = (string) ( $b['blockName'] ?? '' );
		if ( 0 === strpos( $name, 'pdfemb/' ) || 'logiadmin/pdf' === $name ) {
			$a       = (array) ( $b['attrs'] ?? array() );
			$items[] = array(
				'via' => 'logiadmin/pdf' === $name ? 'Bloc LogiPDF' : 'Bloc PDF Embedder',
				'url' => (string) ( $a['url'] ?? $a['pdfUrl'] ?? '' ),
				'id'  => (int) ( $a['pdfID'] ?? $a['pdfId'] ?? $a['id'] ?? 0 ),
			);
		}
		foreach ( (array) ( $b['innerBlocks'] ?? array() ) as $inner ) {
			self::collect_block( $inner, $items );
		}
	}

	private static function file_exists_for( $url, $id ) {
		if ( $id ) {
			$f = get_attached_file( $id );
			if ( $f && is_readable( $f ) ) {
				return true;
			}
		}
		if ( '' === $url ) {
			return false;
		}
		$up   = wp_get_upload_dir();
		$base = trailingslashit( set_url_scheme( $up['baseurl'] ) );
		$test = set_url_scheme( html_entity_decode( $url, ENT_QUOTES ) );
		if ( 0 === strpos( $test, $base ) ) {
			$rel = rawurldecode( preg_replace( '/[?#].*$/', '', substr( $test, strlen( $base ) ) ) );
			return is_readable( trailingslashit( $up['basedir'] ) . $rel );
		}
		return null; // Fichier hébergé ailleurs : non vérifiable ici.
	}

	public static function render_admin() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$inv     = self::inventory();
		$nb_pdf  = 0;
		$missing = 0;
		foreach ( $inv as $row ) {
			foreach ( $row['items'] as $it ) {
				++$nb_pdf;
				if ( false === $it['ok'] ) {
					++$missing;
				}
			}
		}
		$embedder = self::embedder_active();
		$legacy   = 0;
		foreach ( $inv as $row ) {
			foreach ( $row['items'] as $it ) {
				if ( 0 === strpos( $it['via'], 'Bloc PDF' ) || '[pdf-embedder]' === $it['via'] ) {
					++$legacy;
				}
			}
		}
		echo '<div class="wrap logiadmin-wrap"><h1>' . esc_html__( 'LogiPDF', 'logiadmin' ) . '</h1>';
		$ok = isset( $_GET['logipdf_ok'] ) ? sanitize_key( $_GET['logipdf_ok'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'saved' === $ok ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Réglages enregistrés.', 'logiadmin' ) . '</p></div>';
		} elseif ( 'converted' === $ok ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( '%1$d PDF convertis dans %2$d contenus. Une révision a été créée pour chacun : vous pouvez revenir en arrière depuis l’éditeur (Révisions).', 'logiadmin' ), (int) ( $_GET['n'] ?? 0 ), (int) ( $_GET['c'] ?? 0 ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		echo '<p>' . esc_html__( 'LogiPDF affiche les PDF de vos leçons et pages sans l’extension PDF Embedder. Les PDF déjà publiés avec PDF Embedder sont repris tels quels : rien n’est modifié dans vos contenus.', 'logiadmin' ) . '</p>';
		if ( $embedder ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'PDF Embedder est encore actif.', 'logiadmin' ) . '</strong> ' . esc_html__( 'Tant qu’il est actif, c’est lui qui affiche les PDF. Quand tout est vert ci-dessous, vous pouvez désactiver PDF Embedder et PDF Embedder Premium (Extensions) : LogiPDF prend le relais immédiatement. Pour revenir en arrière, il suffit de les réactiver.', 'logiadmin' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html__( 'LogiPDF affiche vos PDF.', 'logiadmin' ) . '</strong> ' . esc_html__( 'PDF Embedder n’est plus actif.', 'logiadmin' ) . '</p></div>';
		}
		echo '<p><strong>' . esc_html( sprintf( _n( '%d contenu', '%d contenus', count( $inv ), 'logiadmin' ), count( $inv ) ) ) . '</strong> · ' . esc_html( sprintf( _n( '%d PDF', '%d PDF', $nb_pdf, 'logiadmin' ), $nb_pdf ) ) . ( $missing ? ' · <strong style="color:#b32d2e">' . esc_html( sprintf( _n( '%d fichier introuvable', '%d fichiers introuvables', $missing, 'logiadmin' ), $missing ) ) . '</strong>' : ' · <span style="color:#067030">✓ ' . esc_html__( 'tous les fichiers sont présents', 'logiadmin' ) . '</span>' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Pour un nouveau PDF : bloc « PDF (LogiPDF) » dans l’éditeur, ou code court [logipdf url="adresse du PDF"].', 'logiadmin' ) . '</p>';
		if ( current_user_can( 'manage_options' ) ) {
			self::render_settings_form();
		}
		echo '<h2>' . esc_html__( 'Vos contenus avec un PDF', 'logiadmin' ) . '</h2>';
		if ( $legacy ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( __( 'Remplacer les anciens blocs PDF Embedder par des blocs LogiPDF dans tous ces contenus ? Une révision est créée pour chacun : vous pourrez revenir en arrière.', 'logiadmin' ) ) . '\')"><input type="hidden" name="action" value="logipdf_convert"><input type="hidden" name="post_id" value="all">';
			wp_nonce_field( 'logipdf_convert' );
			echo '<p>' . esc_html( sprintf( _n( '%d PDF utilise encore un bloc PDF Embedder.', '%d PDF utilisent encore un bloc PDF Embedder.', $legacy, 'logiadmin' ), $legacy ) ) . ' ' . esc_html__( 'Ils s’affichent déjà avec LogiPDF ; pour régler leur affichage un par un dans l’éditeur, convertissez-les en blocs LogiPDF.', 'logiadmin' ) . ' <button class="button button-secondary">' . esc_html__( 'Convertir tous les anciens blocs', 'logiadmin' ) . '</button></p></form>';
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Contenu', 'logiadmin' ) . '</th><th>' . esc_html__( 'Type', 'logiadmin' ) . '</th><th>' . esc_html__( 'PDF', 'logiadmin' ) . '</th><th>' . esc_html__( 'Fichier', 'logiadmin' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $inv ) {
			echo '<tr><td colspan="5">' . esc_html__( 'Aucun contenu n’affiche de PDF.', 'logiadmin' ) . '</td></tr>';
		}
		foreach ( $inv as $row ) {
			$p     = $row['post'];
			$type  = get_post_type_object( $p->post_type );
			$first = true;
			foreach ( $row['items'] ?: array( array( 'via' => '', 'url' => '', 'id' => 0, 'ok' => false ) ) as $it ) {
				$file = $it['url'] ? wp_basename( (string) wp_parse_url( $it['url'], PHP_URL_PATH ) ) : ( $it['id'] ? get_the_title( $it['id'] ) : '—' );
				echo '<tr><td>' . ( $first ? '<a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html( $p->post_title ?: '#' . $p->ID ) . '</a> · <a href="' . esc_url( (string) get_permalink( $p->ID ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'voir', 'logiadmin' ) . '</a>' : '' ) . '</td>';
				echo '<td>' . ( $first ? esc_html( $type ? $type->labels->singular_name : $p->post_type ) . ( 'publish' !== $p->post_status ? ' · ' . esc_html( $p->post_status ) : '' ) : '' ) . '</td>';
				echo '<td>' . esc_html( $file ) . ' <span class="description">(' . esc_html( $it['via'] ) . ')</span></td>';
				echo '<td>' . ( true === $it['ok'] ? '<span style="color:#067030">✓ ' . esc_html__( 'présent', 'logiadmin' ) . '</span>' : ( null === $it['ok'] ? esc_html__( 'hébergé ailleurs', 'logiadmin' ) : '<strong style="color:#b32d2e">✗ ' . esc_html__( 'introuvable', 'logiadmin' ) . '</strong>' ) ) . '</td><td>';
				if ( $first && current_user_can( 'edit_post', $p->ID ) && ( 0 === strpos( $it['via'], 'Bloc PDF' ) || '[pdf-embedder]' === $it['via'] ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0"><input type="hidden" name="action" value="logipdf_convert"><input type="hidden" name="post_id" value="' . (int) $p->ID . '">';
					wp_nonce_field( 'logipdf_convert' );
					echo '<button class="button button-small">' . esc_html__( 'Convertir en LogiPDF', 'logiadmin' ) . '</button></form>';
				}
				echo '</td></tr>';
				$first = false;
			}
		}
		echo '</tbody></table></div>';
	}
}

LogiAdmin_LogiPDF::init();
