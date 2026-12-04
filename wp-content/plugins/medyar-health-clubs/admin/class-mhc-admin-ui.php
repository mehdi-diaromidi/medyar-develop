<?php
/**
 * Shared admin UI bits (MNS-style helpers).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_UI {

	/** Small hint under a title. */
	public static function hint( string $text ): string {
		return '<p class="mhc-hint"><span class="dashicons dashicons-info" aria-hidden="true"></span> ' . esc_html( $text ) . '</p>';
	}

	/**
	 * Persian label for a known domain group.
	 *
	 * @param string $group course_status|doctor_status|earning_status|result
	 */
	public static function label( string $group, string $key ): string {
		$group = sanitize_key( $group );
		$key   = sanitize_key( $key );
		if ( 'course_status' === $group ) {
			return MHC_Labels::course_status( $key );
		}
		if ( 'result' === $group && class_exists( 'MHC_Course_Close' ) ) {
			return MHC_Course_Close::RESULTS[ $key ] ?? $key;
		}
		if ( 'earning_status' === $group ) {
			$map = array(
				'paid'    => 'واریز شد',
				'pending' => 'در انتظار',
				'failed'  => 'ناموفق',
			);
			return $map[ $key ] ?? $key;
		}
		if ( 'doctor_status' === $group ) {
			$map = array(
				'pending'  => 'در انتظار بررسی',
				'approved' => 'تأییدشده',
				'rejected' => 'ردشده',
				'suspended'=> 'تعلیق',
			);
			return $map[ $key ] ?? $key;
		}
		return $key;
	}

	/** Jalali date from MySQL/UTC string or timestamp. */
	public static function jdate( $mysql_or_ts, bool $with_time = false ): string {
		if ( null === $mysql_or_ts || '' === $mysql_or_ts ) {
			return '—';
		}
		if ( is_numeric( $mysql_or_ts ) ) {
			$ts = (int) $mysql_or_ts;
		} else {
			$ts = strtotime( (string) $mysql_or_ts );
		}
		if ( ! $ts ) {
			return '—';
		}
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
			$d = MNS_Format::jdate_short( gmdate( 'Y-m-d H:i:s', $ts ) );
			if ( $with_time && is_callable( array( 'MNS_Format', 'time' ) ) ) {
				$d .= ' · ' . MNS_Format::time( gmdate( 'Y-m-d H:i:s', $ts ) );
			}
			return $d ?: '—';
		}
		return gmdate( $with_time ? 'Y-m-d H:i' : 'Y-m-d', $ts );
	}

	/** Specialty may be string or list — never echo Array. */
	public static function specialty_text( $raw ): string {
		if ( is_array( $raw ) ) {
			$parts = array();
			foreach ( $raw as $item ) {
				$item = trim( (string) $item );
				if ( '' !== $item && 'Array' !== $item ) {
					$parts[] = $item;
				}
			}
			return implode( '، ', $parts );
		}
		$s = trim( (string) $raw );
		return ( 'Array' === $s ) ? '' : $s;
	}

	/** Province/city codes → Persian place label. */
	public static function place_text( string $province, $city_id ): string {
		$province = strtoupper( trim( $province ) );
		$cid      = absint( $city_id );
		if ( class_exists( 'MNS_Locations', false ) ) {
			if ( is_callable( array( 'MNS_Locations', 'place_label' ) ) ) {
				$label = MNS_Locations::place_label( $province, $cid, 0 );
				if ( is_string( $label ) && '' !== $label && '—' !== $label ) {
					return $label;
				}
			}
			$city = is_callable( array( 'MNS_Locations', 'city_name' ) ) ? MNS_Locations::city_name( $province, $cid ) : '';
			$prov = is_callable( array( 'MNS_Locations', 'province' ) ) ? MNS_Locations::province( $province ) : null;
			$pname = is_array( $prov ) ? (string) ( $prov['name'] ?? '' ) : '';
			if ( '' !== $city && '*' !== $city ) {
				return '' !== $pname ? ( $pname . ' / ' . $city ) : $city;
			}
			if ( '' !== $pname ) {
				return $pname;
			}
		}
		$place = MHC_Doctor_Fields::place_labels( $province, (string) $cid );
		if ( is_array( $place ) ) {
			$a = trim( (string) ( $place[0] ?? '' ) );
			$b = trim( (string) ( $place[1] ?? '' ) );
			return trim( $a . ( '' !== $a && '' !== $b ? ' / ' : '' ) . $b );
		}
		return '';
	}

	public static function empty_state( string $title, string $text = '' ): string {
		$out = '<div class="mhc-empty"><p class="mhc-empty__title">' . esc_html( $title ) . '</p>';
		if ( '' !== $text ) {
			$out .= '<p class="mhc-empty__text">' . esc_html( $text ) . '</p>';
		}
		$out .= '</div>';
		return $out;
	}

	public static function enqueue_hint_css(): void {
		$css  = '.mhc-hint{display:flex;align-items:flex-start;gap:6px;margin:6px 0 14px;color:#646970;font-size:13px;line-height:1.5}.mhc-hint .dashicons{width:18px;height:18px;font-size:18px;color:#2271b1;margin-top:1px}';
		$css .= '.mhc-kpi{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:16px 0 24px}.mhc-kpi a{display:block;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:16px 18px;text-decoration:none;color:inherit}.mhc-kpi a:hover{border-color:#2271b1}.mhc-kpi__n{display:block;font-size:1.75rem;font-weight:700;line-height:1.2;color:#1d2327}.mhc-kpi__l{display:block;margin-top:6px;color:#646970;font-size:13px}.mhc-kpi__sub{display:block;margin-top:8px;color:#50575e;font-size:12px}';
		$css .= '.mhc-empty{padding:28px;text-align:center;background:#fff;border:1px solid #c3c4c7;border-radius:8px}.mhc-empty__title{margin:0;font-weight:600}.mhc-empty__text{margin:8px 0 0;color:#646970}';
		$css .= '.mhc-admin-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(280px,1fr);gap:20px}.mhc-admin-card{background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:16px 18px;margin-bottom:16px}.mhc-admin-card h2{margin:0 0 12px;font-size:1rem}.mhc-admin-card table{margin:0}';
		$css .= '@media (max-width:900px){.mhc-admin-grid{grid-template-columns:1fr}}';
		$css .= '.mhc-filters{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;float:none!important;margin:0 0 8px!important;width:100%;max-width:100%}.mhc-filters select{max-width:180px}.mhc-filters__date{display:inline-flex;align-items:center;gap:6px;white-space:nowrap}.mhc-date-input{width:128px!important;max-width:128px}.wp-list-table.courses .column-id{width:64px}.wp-list-table.courses .column-phone{width:120px}.wp-list-table.courses .column-paid_amount,.wp-list-table.courses .column-created_at{width:140px}.wp-list-table.courses .column-detail{width:72px}';
		$css .= '.mhc-pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;line-height:1.5}.mhc-pill--ok{background:#edfaef;color:#007017}.mhc-pill--miss{background:#fcf0f1;color:#b32d2e}';
		$css .= '.mhc-code{font-family:ui-monospace,Menlo,Consolas,"Courier New",monospace;font-variant-numeric:lining-nums tabular-nums;letter-spacing:.02em}';
		wp_register_style( 'mhc-admin-hint', false, array(), MHC_VERSION );
		wp_enqueue_style( 'mhc-admin-hint' );
		wp_add_inline_style( 'mhc-admin-hint', $css );
	}
}
