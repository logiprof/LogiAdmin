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

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 30 );
		add_filter( 'render_block', array( __CLASS__, 'render_legacy_block' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_file' ), 0 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'print_assets' ), 5 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_assets' ) );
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
			register_block_type(
				'logiadmin/pdf',
				array(
					'api_version'     => 2,
					'editor_script'   => self::SCRIPT . '-editor',
					'render_callback' => array( __CLASS__, 'render_block_logipdf' ),
					'attributes'      => array(
						'id'       => array( 'type' => 'number', 'default' => 0 ),
						'url'      => array( 'type' => 'string', 'default' => '' ),
						'height'   => array( 'type' => 'number', 'default' => 0 ),
						'download' => array( 'type' => 'boolean', 'default' => true ),
						'title'    => array( 'type' => 'string', 'default' => '' ),
					),
				)
			);
		}
	}

	/* ------------------------------------------------------------------
	 * Rendu
	 * ------------------------------------------------------------------ */

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'url'      => '',
				'id'       => 0,
				'height'   => '',
				'title'    => '',
				'download' => '',
			),
			(array) $atts
		);
		$download = '' === $atts['download'] ? null : in_array( strtolower( (string) $atts['download'] ), array( '1', 'on', 'yes', 'true', 'oui' ), true );
		return self::viewer( (string) $atts['url'], (int) $atts['id'], (string) $atts['height'], (string) $atts['title'], $download );
	}

	public static function render_block_logipdf( $attrs ) {
		return self::viewer( (string) ( $attrs['url'] ?? '' ), (int) ( $attrs['id'] ?? 0 ), (string) ( $attrs['height'] ?? '' ), (string) ( $attrs['title'] ?? '' ), ! empty( $attrs['download'] ) );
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
		$height = (string) ( $a['height'] ?? '' );
		return self::viewer( $url, $id, $height, (string) ( $a['title'] ?? '' ), null );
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

	public static function viewer( $url, $id = 0, $height = '', $title = '', $download = null ) {
		list( $src, $secure ) = self::resolve( $url, $id );
		if ( '' === $src ) {
			return current_user_can( 'edit_posts' ) ? '<p class="logipdf-missing">' . esc_html__( 'LogiPDF : aucun fichier PDF choisi.', 'logiadmin' ) . '</p>' : '';
		}
		$h = (int) $height;
		$h = ( $h >= 200 && $h <= 3000 ) ? $h . 'px' : '';
		if ( null === $download ) {
			$download = ! $secure;
		}
		self::$needs_assets = true;
		$label = '' !== $title ? $title : wp_basename( (string) wp_parse_url( $url ?: $src, PHP_URL_PATH ) );
		ob_start();
		?>
		<div class="logipdf" data-logipdf data-src="<?php echo esc_url( $src ); ?>" data-download="<?php echo $download ? '1' : '0'; ?>"<?php echo $h ? ' style="--logipdf-h:' . esc_attr( $h ) . '"' : ''; ?>>
			<div class="logipdf-bar" role="toolbar" aria-label="<?php esc_attr_e( 'Lecteur PDF', 'logiadmin' ); ?>">
				<span class="logipdf-name" title="<?php echo esc_attr( $label ); ?>"><?php echo esc_html( $label ); ?></span>
				<span class="logipdf-pages"><button type="button" data-act="prev" aria-label="<?php esc_attr_e( 'Page précédente', 'logiadmin' ); ?>">‹</button><span data-page>–</span><button type="button" data-act="next" aria-label="<?php esc_attr_e( 'Page suivante', 'logiadmin' ); ?>">›</button></span>
				<span class="logipdf-zoom"><button type="button" data-act="out" aria-label="<?php esc_attr_e( 'Réduire', 'logiadmin' ); ?>">−</button><button type="button" data-act="in" aria-label="<?php esc_attr_e( 'Agrandir', 'logiadmin' ); ?>">+</button></span>
				<button type="button" data-act="full" aria-label="<?php esc_attr_e( 'Plein écran', 'logiadmin' ); ?>">⛶</button>
				<?php if ( $download ) : ?><a class="logipdf-dl" href="<?php echo esc_url( $src ); ?>" download aria-label="<?php esc_attr_e( 'Télécharger le PDF', 'logiadmin' ); ?>">⤓</a><?php endif; ?>
			</div>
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
		echo '<div class="wrap logiadmin-wrap"><h1>' . esc_html__( 'LogiPDF', 'logiadmin' ) . '</h1>';
		echo '<p>' . esc_html__( 'LogiPDF affiche les PDF de vos leçons et pages sans l’extension PDF Embedder. Les PDF déjà publiés avec PDF Embedder sont repris tels quels : rien n’est modifié dans vos contenus.', 'logiadmin' ) . '</p>';
		if ( $embedder ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'PDF Embedder est encore actif.', 'logiadmin' ) . '</strong> ' . esc_html__( 'Tant qu’il est actif, c’est lui qui affiche les PDF. Quand tout est vert ci-dessous, vous pouvez désactiver PDF Embedder et PDF Embedder Premium (Extensions) : LogiPDF prend le relais immédiatement. Pour revenir en arrière, il suffit de les réactiver.', 'logiadmin' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html__( 'LogiPDF affiche vos PDF.', 'logiadmin' ) . '</strong> ' . esc_html__( 'PDF Embedder n’est plus actif.', 'logiadmin' ) . '</p></div>';
		}
		echo '<p><strong>' . esc_html( sprintf( _n( '%d contenu', '%d contenus', count( $inv ), 'logiadmin' ), count( $inv ) ) ) . '</strong> · ' . esc_html( sprintf( _n( '%d PDF', '%d PDF', $nb_pdf, 'logiadmin' ), $nb_pdf ) ) . ( $missing ? ' · <strong style="color:#b32d2e">' . esc_html( sprintf( _n( '%d fichier introuvable', '%d fichiers introuvables', $missing, 'logiadmin' ), $missing ) ) . '</strong>' : ' · <span style="color:#067030">✓ ' . esc_html__( 'tous les fichiers sont présents', 'logiadmin' ) . '</span>' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Pour un nouveau PDF : bloc « PDF (LogiPDF) » dans l’éditeur, ou code court [logipdf url="adresse du PDF"].', 'logiadmin' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Contenu', 'logiadmin' ) . '</th><th>' . esc_html__( 'Type', 'logiadmin' ) . '</th><th>' . esc_html__( 'PDF', 'logiadmin' ) . '</th><th>' . esc_html__( 'Fichier', 'logiadmin' ) . '</th></tr></thead><tbody>';
		if ( ! $inv ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Aucun contenu n’affiche de PDF.', 'logiadmin' ) . '</td></tr>';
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
				echo '<td>' . ( true === $it['ok'] ? '<span style="color:#067030">✓ ' . esc_html__( 'présent', 'logiadmin' ) . '</span>' : ( null === $it['ok'] ? esc_html__( 'hébergé ailleurs', 'logiadmin' ) : '<strong style="color:#b32d2e">✗ ' . esc_html__( 'introuvable', 'logiadmin' ) . '</strong>' ) ) . '</td></tr>';
				$first = false;
			}
		}
		echo '</tbody></table></div>';
	}
}

LogiAdmin_LogiPDF::init();
