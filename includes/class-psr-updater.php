<?php
/**
 * Presellia Renewals — GitHub Auto-Updater
 *
 * Hooks into the WordPress plugin update system to check for new releases
 * on github.com/tedisun/presellia-renewals. Same mechanism as LicenceFlow's
 * updater — kept as a distinct class (not shared) so each plugin's update
 * cycle stays independent.
 *
 * How it works:
 *  1. WordPress periodically checks for plugin updates.
 *  2. This class intercepts that check and calls the GitHub Releases API.
 *  3. If a newer tag exists (e.g. v1.1.0 > 1.0.0), WordPress shows the
 *     update notice in Tableau de bord → Mises à jour.
 *  4. The admin clicks "Mettre à jour" — WordPress downloads the ZIP from
 *     GitHub and installs it automatically.
 *
 * Publish a new release:
 *  1. Bump PSR_VERSION in presellia-renewals.php.
 *  2. Push to GitHub.
 *  3. Push a tag vX.Y.Z — the GitHub Action builds and attaches the ZIP.
 *  4. WordPress sites pick it up on their next update check (or force-check
 *     via the button in Réglages → Mises à jour).
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

class PSR_Updater {

	const GITHUB_USER     = 'tedisun';
	const GITHUB_REPO     = 'presellia-renewals';
	const PLUGIN_SLUG     = 'presellia-renewals';
	const PLUGIN_BASENAME = 'presellia-renewals/presellia-renewals.php';
	const TRANSIENT_KEY   = 'psr_update_data';
	const CACHE_TTL       = 43200; // 12h

	/** @var self|null */
	private static $instance = null;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_dir' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( $this, 'clear_cache' ), 10, 2 );
	}

	// ── Core update check ────────────────────────────────────────────────

	public function check_for_update( object $transient ): object {
		if ( empty( $transient->checked ) ) {
			return $transient;
		}

		$release = $this->get_latest_release();
		if ( ! $release ) {
			return $transient;
		}

		$latest_version = $this->parse_version( $release->tag_name );

		if ( version_compare( $latest_version, PSR_VERSION, '>' ) ) {
			$transient->response[ self::PLUGIN_BASENAME ] = $this->build_update_object( $release, $latest_version );
		} else {
			$transient->no_update[ self::PLUGIN_BASENAME ] = $this->build_no_update_object( $latest_version );
		}

		return $transient;
	}

	public function plugin_info( $result, string $action, object $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::PLUGIN_SLUG !== $args->slug ) {
			return $result;
		}

		$release = $this->get_latest_release();
		if ( ! $release ) {
			return $result;
		}

		$latest_version = $this->parse_version( $release->tag_name );

		$info                = new stdClass();
		$info->name          = 'Presellia Renewals';
		$info->slug          = self::PLUGIN_SLUG;
		$info->version       = $latest_version;
		$info->author        = '<a href="https://tedisun.com">Tedisun SARL</a>';
		$info->homepage      = 'https://github.com/' . self::GITHUB_USER . '/' . self::GITHUB_REPO;
		$info->requires      = '6.0';
		$info->requires_php  = '8.0';
		$info->last_updated  = $release->published_at ?? '';
		$info->download_link = $this->get_download_url( $release );
		$info->sections      = array(
			'description' => 'Configuration des produits WooCommerce renouvelables et API REST pour l\'automatisation n8n de relance de renouvellement Presellia.',
			'changelog'   => $this->format_changelog( $release->body ?? '' ),
		);

		return $info;
	}

	/**
	 * GitHub's source ZIP extracts as "presellia-renewals-1.0.1" (tag-based);
	 * WordPress expects the folder to match the plugin slug. Only needed as
	 * a fallback — the Action-built asset already has the right folder name.
	 */
	public function fix_source_dir( string $source, string $remote_source, $upgrader, array $hook_extra = array() ): string {
		global $wp_filesystem;

		if ( ! isset( $hook_extra['plugin'] ) || self::PLUGIN_BASENAME !== $hook_extra['plugin'] ) {
			return $source;
		}

		$expected = trailingslashit( $remote_source ) . self::PLUGIN_SLUG . '/';

		if ( $source === $expected ) {
			return $source;
		}

		if ( $wp_filesystem->move( $source, $expected ) ) {
			return $expected;
		}

		return $source;
	}

	public function clear_cache( WP_Upgrader $upgrader, array $hook_extra ): void {
		if (
			isset( $hook_extra['action'], $hook_extra['type'], $hook_extra['plugins'] ) &&
			'update' === $hook_extra['action'] &&
			'plugin' === $hook_extra['type'] &&
			in_array( self::PLUGIN_BASENAME, $hook_extra['plugins'], true )
		) {
			delete_transient( self::TRANSIENT_KEY );
		}
	}

	// ── GitHub API ───────────────────────────────────────────────────────

	private function get_latest_release(): ?object {
		$cached = get_transient( self::TRANSIENT_KEY );
		if ( false !== $cached ) {
			return $cached ?: null;
		}

		$url      = sprintf( 'https://api.github.com/repos/%s/%s/releases/latest', self::GITHUB_USER, self::GITHUB_REPO );
		$response = wp_remote_get( $url, array(
			'timeout' => 10,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'Presellia-Renewals-Updater/' . PSR_VERSION . ' (WordPress/' . get_bloginfo( 'version' ) . ')',
			),
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_transient( self::TRANSIENT_KEY, false, 300 );
			return null;
		}

		$release = json_decode( wp_remote_retrieve_body( $response ) );

		if ( empty( $release->tag_name ) ) {
			set_transient( self::TRANSIENT_KEY, false, 300 );
			return null;
		}

		set_transient( self::TRANSIENT_KEY, $release, self::CACHE_TTL );
		return $release;
	}

	/**
	 * Prefers the Action-built "presellia-renewals.zip" asset (correct folder
	 * structure). Falls back to GitHub's auto-generated source archive.
	 */
	private function get_download_url( object $release ): string {
		if ( ! empty( $release->assets ) ) {
			foreach ( $release->assets as $asset ) {
				if ( 'presellia-renewals.zip' === $asset->name && ! empty( $asset->browser_download_url ) ) {
					return $asset->browser_download_url;
				}
			}
		}

		return sprintf(
			'https://github.com/%s/%s/archive/refs/tags/%s.zip',
			self::GITHUB_USER,
			self::GITHUB_REPO,
			$release->tag_name
		);
	}

	// ── Helpers ──────────────────────────────────────────────────────────

	private function parse_version( string $tag ): string {
		return ltrim( $tag, 'vV' );
	}

	private function build_update_object( object $release, string $version ): object {
		return (object) array(
			'id'            => self::GITHUB_USER . '/' . self::GITHUB_REPO,
			'slug'          => self::PLUGIN_SLUG,
			'plugin'        => self::PLUGIN_BASENAME,
			'new_version'   => $version,
			'url'           => 'https://github.com/' . self::GITHUB_USER . '/' . self::GITHUB_REPO,
			'package'       => $this->get_download_url( $release ),
			'icons'         => array(),
			'banners'       => array(),
			'banners_rtl'   => array(),
			'requires'      => '6.0',
			'tested'        => get_bloginfo( 'version' ),
			'requires_php'  => '8.0',
			'compatibility' => new stdClass(),
		);
	}

	private function build_no_update_object( string $version ): object {
		return (object) array(
			'id'           => self::GITHUB_USER . '/' . self::GITHUB_REPO,
			'slug'         => self::PLUGIN_SLUG,
			'plugin'       => self::PLUGIN_BASENAME,
			'new_version'  => $version,
			'url'          => 'https://github.com/' . self::GITHUB_USER . '/' . self::GITHUB_REPO,
			'package'      => '',
			'icons'        => array(),
			'banners'      => array(),
			'requires'     => '6.0',
			'requires_php' => '8.0',
		);
	}

	private function format_changelog( string $body ): string {
		if ( empty( $body ) ) {
			return '<p>' . esc_html__( 'Voir les notes de version sur GitHub.', 'presellia-renewals' ) . '</p>';
		}
		$body = esc_html( $body );
		$body = preg_replace( '/^### (.+)$/m', '<h4>$1</h4>', $body );
		$body = preg_replace( '/^## (.+)$/m', '<h3>$1</h3>', $body );
		$body = preg_replace( '/^# (.+)$/m', '<h2>$1</h2>', $body );
		$body = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $body );
		$body = preg_replace( '/^- (.+)$/m', '<li>$1</li>', $body );
		$body = preg_replace( '/(<li>.*<\/li>)/s', '<ul>$1</ul>', $body );
		return nl2br( $body );
	}

	// ── Admin: force check ───────────────────────────────────────────────

	/**
	 * Fetch a fresh update status from GitHub and return structured data.
	 * Used by the AJAX "check for update" button in the settings page.
	 */
	public function fetch_update_status(): array {
		delete_transient( self::TRANSIENT_KEY );

		$release = $this->get_latest_release();
		if ( ! $release ) {
			return array( 'error' => true, 'message' => __( 'Impossible de contacter GitHub. Vérifiez votre connexion et réessayez.', 'presellia-renewals' ) );
		}

		$latest     = $this->parse_version( $release->tag_name );
		$current    = PSR_VERSION;
		$has_update = version_compare( $latest, $current, '>' );

		$result = array(
			'error'      => false,
			'current'    => $current,
			'latest'     => $latest,
			'has_update' => $has_update,
		);

		if ( $has_update ) {
			$site_transient = get_site_transient( 'update_plugins' );
			if ( ! is_object( $site_transient ) ) {
				$site_transient = new stdClass();
			}
			if ( ! isset( $site_transient->checked ) ) {
				$site_transient->checked = array();
			}
			$site_transient->checked[ self::PLUGIN_BASENAME ]  = $current;
			$site_transient->response[ self::PLUGIN_BASENAME ] = $this->build_update_object( $release, $latest );
			set_site_transient( 'update_plugins', $site_transient );

			$result['update_url']    = wp_nonce_url(
				admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( self::PLUGIN_BASENAME ) ),
				'upgrade-plugin_' . self::PLUGIN_BASENAME
			);
			$result['changelog_url'] = 'https://github.com/' . self::GITHUB_USER . '/' . self::GITHUB_REPO . '/releases/tag/' . $release->tag_name;
		}

		return $result;
	}
}
