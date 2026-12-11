<?php
/**
 * Front pages, templates map, URL helpers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Pages {

	public const QV_PANEL = 'mhc_panel';
	public const QV_PAGE  = 'mhc_page';

	public const OPT_PAGE_IDS = 'mhc_page_ids';

	public static function boot(): void {
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
	}

	/**
	 * @param array<int,string> $vars Query vars.
	 * @return array<int,string>
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = self::QV_PANEL;
		$vars[] = self::QV_PAGE;
		$vars[] = 'mhc_bp_code';
		return $vars;
	}

	/**
	 * @return array<string,string>
	 */
	public static function templates(): array {
		return array(
			'mhc-club.php'         => __( 'MHC — باشگاه فشار خون (ورود و پنل‌ها)', 'medyar-health-clubs' ),
			'mhc-landing.php'      => __( 'MHC — لندینگ باشگاه فشار خون', 'medyar-health-clubs' ),
			'mhc-rules.php'        => __( 'MHC — قوانین بیمار', 'medyar-health-clubs' ),
			'mhc-doctor-rules.php' => __( 'MHC — قوانین پزشکان', 'medyar-health-clubs' ),
		);
	}

	public static function is_mhc_template( string $slug ): bool {
		return isset( self::templates()[ $slug ] );
	}

	/**
	 * Create required pages on activation (idempotent).
	 */
	public static function ensure_pages(): void {
		$defs = array(
			'bp-club'               => array(
				'title'    => 'باشگاه فشار خون',
				'template' => 'mhc-club.php',
			),
			'blood-pressure-club'   => array(
				'title'    => 'باشگاه فشار خون مدیار',
				'template' => 'mhc-landing.php',
			),
			'bp-club-rules'         => array(
				'title'    => 'قوانین باشگاه فشار خون',
				'template' => 'mhc-rules.php',
			),
			'bp-club-doctor-rules'  => array(
				'title'    => 'قوانین همکاری پزشکان باشگاه فشار خون',
				'template' => 'mhc-doctor-rules.php',
			),
		);

		$ids = get_option( self::OPT_PAGE_IDS, array() );
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}

		$conflicts = array();

		foreach ( $defs as $slug => $def ) {
			$existing = get_page_by_path( $slug );
			if ( $existing instanceof WP_Post ) {
				$ids[ $slug ] = (int) $existing->ID;
				$current      = (string) get_page_template_slug( $existing->ID );
				$ours         = self::is_mhc_template( $current );
				$empty        = ( '' === $current || 'default' === $current );
				if ( $ours || $empty ) {
					update_post_meta( $existing->ID, '_wp_page_template', $def['template'] );
				} else {
					$conflicts[] = sprintf(
						/* translators: 1: page title, 2: slug, 3: current template */
						'برگه‌ی «%1$s» (/%2$s/) از قبل با قالب دیگری (%3$s) وجود دارد؛ قالب باشگاه اعمال نشد.',
						$existing->post_title,
						$slug,
						$current
					);
				}
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_title'   => $def['title'],
					'post_name'    => $slug,
					'post_status'  => 'publish',
					'post_type'    => 'page',
					'post_content' => '',
				),
				true
			);
			if ( ! is_wp_error( $id ) && $id > 0 ) {
				update_post_meta( $id, '_wp_page_template', $def['template'] );
				$ids[ $slug ] = (int) $id;
			}
		}

		update_option( self::OPT_PAGE_IDS, $ids, false );
		if ( $conflicts ) {
			set_transient( 'mhc_page_template_conflicts', $conflicts, DAY_IN_SECONDS );
		}
	}

	/** Admin notices for page template conflicts. */
	public static function maybe_conflict_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$msgs = get_transient( 'mhc_page_template_conflicts' );
		if ( ! is_array( $msgs ) || empty( $msgs ) ) {
			return;
		}
		delete_transient( 'mhc_page_template_conflicts' );
		echo '<div class="notice notice-warning"><p>';
		echo esc_html( implode( ' ', $msgs ) );
		echo '</p></div>';
	}

	public static function club_url(): string {
		return self::page_url( 'bp-club' );
	}

	public static function landing_url(): string {
		return self::page_url( 'blood-pressure-club' );
	}

	public static function rules_url(): string {
		return self::page_url( 'bp-club-rules' );
	}

	public static function course_url( int $course_id = 0 ): string {
		$url = self::panel_url( 'patient', 'course' );
		if ( $course_id > 0 ) {
			$url = add_query_arg( 'course', $course_id, $url );
		}
		return $url;
	}

	public static function page_url( string $slug ): string {
		$page = get_page_by_path( $slug );
		if ( $page instanceof WP_Post ) {
			$link = get_permalink( $page );
			if ( is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}
		return home_url( '/' . $slug . '/' );
	}

	/**
	 * @return string[]
	 */
	public static function patient_slugs(): array {
		return array( 'course', 'courses', 'patients', 'rx', 'signup', 'soon' );
	}

	/**
	 * @return string[]
	 */
	public static function doctor_slugs(): array {
		return array( 'dashboard', 'patients', 'course', 'rx', 'invite', 'ratings', 'finance', 'profile', 'signup', 'soon' );
	}

	public static function current_panel(): string {
		$panel = isset( $_GET[ self::QV_PANEL ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::QV_PANEL ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $panel, array( 'patient', 'doctor' ), true ) ? $panel : '';
	}

	public static function current_page( string $panel ): string {
		$page    = isset( $_GET[ self::QV_PAGE ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::QV_PAGE ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $page || 'dashboard' === $page ) {
			// The patient panel has no dashboard: «دوره‌ی فعلی» is its home page.
			$page = 'patient' === $panel ? 'course' : 'dashboard';
		}
		$allowed = 'doctor' === $panel ? self::doctor_slugs() : self::patient_slugs();
		return in_array( $page, $allowed, true ) ? $page : 'soon';
	}

	public static function panel_url( string $panel, string $page = 'dashboard' ): string {
		$panel = in_array( $panel, array( 'patient', 'doctor' ), true ) ? $panel : 'patient';
		if ( 'patient' === $panel && 'dashboard' === $page ) {
			$page = 'course';
		}
		$base  = self::club_url();
		return add_query_arg(
			array(
				self::QV_PANEL => $panel,
				self::QV_PAGE  => $page,
			),
			$base
		);
	}

	public static function invite_url( string $code ): string {
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', $code ) ?? '' );
		return home_url( '/bp/' . rawurlencode( $code ) . '/' );
	}
}
