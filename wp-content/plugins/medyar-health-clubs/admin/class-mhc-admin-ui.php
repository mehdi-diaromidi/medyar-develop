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
		$css .= '.mhc-filters{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;float:none!important;margin:0 0 8px!important;width:100%;max-width:100%}.mhc-filters select{max-width:180px}.mhc-filters__date{display:inline-flex;align-items:center;gap:6px;white-space:nowrap}.mhc-date-input{width:128px!important;max-width:128px}.wp-list-table.courses .column-number{width:80px}.wp-list-table.courses .column-status{width:150px}.wp-list-table.courses .column-progress{width:150px}.wp-list-table.courses .column-paid_amount{width:120px}.wp-list-table.courses .column-created_at{width:130px}.wp-list-table.courses .column-pdf{width:90px}.mhc-muted{color:#646970}.mhc-progress{display:block;height:6px;border-radius:3px;background:#e2e8f0;overflow:hidden;margin:4px 0 6px}.mhc-progress__bar{display:block;height:100%;background:#2271b1;border-radius:3px}.mhc-progress__txt{font-size:12px;color:#1d2327}.mhc-progress__last{display:inline-block;margin-inline-start:8px;font-size:12px;color:#646970}';
		$css .= '.mhc-pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;line-height:1.5}.mhc-pill--ok{background:#edfaef;color:#007017}.mhc-pill--miss{background:#fcf0f1;color:#b32d2e}';
		$css .= '.mhc-code{font-family:ui-monospace,Menlo,Consolas,"Courier New",monospace;font-variant-numeric:lining-nums tabular-nums;letter-spacing:.02em}';
		$css .= '.mns-n360.mhc-d360 .mns-n360-id{margin-bottom:16px}.mhc-d360 .mhc-d360-avatar{flex:none;width:48px;height:48px;border-radius:50%;background:#f0f6fc;color:#2271b1;font-size:26px;display:inline-flex;align-items:center;justify-content:center}';
		$css .= '.wp-list-table.mhc_doctors .column-status,.wp-list-table.mhc_doctors .column-available{width:110px}.wp-list-table.mhc_doctors .column-rating,.wp-list-table.mhc_doctors .column-courses{width:80px}.wp-list-table.mhc_doctors .column-created_at{width:120px}';
		$css .= '.mhc-today{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px}.mhc-today__cell{display:flex;flex-direction:column;justify-content:center;gap:4px;padding:12px;border:1px solid #dcdcde;border-radius:4px;background:#f6f7f7}.mhc-today__cell.is-ok .mhc-today__n{color:#16a34a}.mhc-today__cell.is-danger{background:#fcf0f1;border-color:#f0c5c7}.mhc-today__cell.is-danger .mhc-today__n{color:#b32d2e}.mhc-today__n{font-size:22px;font-weight:600;line-height:1.2;color:#1d2327}.mhc-today__l{font-size:12px;color:#646970}.mhc-today__bar{display:flex;align-items:center;gap:10px;margin:12px 0 0}.mhc-today__bar .mhc-progress{flex:1;margin:0}';
		$css .= '.mhc-trend{display:grid;grid-template-columns:repeat(14,minmax(0,1fr));gap:6px;align-items:end;height:160px;padding-top:8px}.mhc-trend__day{display:flex;flex-direction:column;align-items:center;gap:6px;height:100%}.mhc-trend__bars{flex:1;width:100%;display:flex;align-items:flex-end;justify-content:center;gap:2px;border-bottom:1px solid #dcdcde}.mhc-trend__bar{display:block;width:40%;max-width:12px;min-height:1px;border-radius:2px 2px 0 0}.mhc-trend__bar--paid,.mhc-trend__key--paid{background:#2271b1}.mhc-trend__bar--rec,.mhc-trend__key--rec{background:#9ec2e6}.mhc-trend__lab{font-size:11px;color:#646970}.mhc-trend__legend{display:flex;align-items:center;gap:6px;margin:12px 0 0;color:#50575e}.mhc-trend__key{display:inline-block;width:10px;height:10px;border-radius:2px;margin-inline-start:10px}';
		$css .= '.mhc-side-list{margin:0}.mhc-side-list li{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0;padding:8px 0;border-bottom:1px solid #f0f0f1}.mhc-side-list li:last-child{border-bottom:0}.mhc-status-bars{margin:0}.mhc-status-bars li{margin:0 0 10px}.mhc-status-bars a{display:flex;justify-content:space-between;text-decoration:none;color:#1d2327}.mhc-status-bars .mhc-progress{margin:4px 0 0}.mhc-dash{margin-top:16px}.mhc-dash__foot{margin-top:16px;font-size:12px}';
		$css .= '.mhc-round-switch{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px}.mhc-round-meta{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:0 0 12px}.mhc-chart-hr{margin-top:12px}.mhc-slots-table{margin-top:12px}.mhc-nurse-now{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0 0 8px}.mhc-link-danger.button-link{color:#b32d2e;text-decoration:none}.mhc-link-danger.button-link:hover{color:#8a2424;text-decoration:underline}';
		$css .= '.mhc-doc-photo{display:block;flex:none;border-radius:50%;object-fit:cover;background:#f0f6fc;border:1px solid #dcdcde}.mhc-d360 img.mhc-d360-photo{width:48px;height:48px}.mhc-mini-photo{display:inline-block;vertical-align:middle}.mns-assign-suggestion__head .mhc-mini-photo{width:28px;height:28px;margin-inline-end:8px}.mhc-doc-line{display:flex;align-items:center;gap:12px}.mhc-doc-line .mhc-mini-photo{width:44px;height:44px}';
		$css .= '.column-progress .mhc-progress{width:100%;margin:2px 0 6px}.mhc-progress__row{display:flex;align-items:center;justify-content:space-between;gap:8px;white-space:nowrap;line-height:1.5}.mhc-progress__row .mhc-progress__txt,.mhc-progress__row .mhc-progress__last{display:inline-block;margin:0;overflow-wrap:normal;word-break:keep-all;font-variant-numeric:tabular-nums}';
		$css .= '.mhc-d360 .mns-details th,.mhc-d360 .mns-details td{text-align:right}.mns-nurse-picker.mhc-side-picker{display:block;min-width:0;max-width:none;margin-top:4px}.mhc-side-picker .mns-picker-list{left:0;right:0;width:auto}.mns-box .mhc-field{margin:0 0 12px}';
		$css .= '.mhc-dform{display:flex;flex-direction:column;gap:20px}.mhc-dform__group{margin:0;padding:0 0 20px;border:0;border-bottom:1px solid #f0f0f1;min-width:0}.mhc-dform__group:last-of-type{padding-bottom:0;border-bottom:0}.mhc-dform__title{float:right;width:100%;margin:0 0 12px;padding:0;font-size:13px;font-weight:600;color:#1d2327}.mhc-dform__grid{clear:both;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 16px}.mhc-dform__field{display:flex;flex-direction:column;gap:6px;margin:0;min-width:0}.mhc-dform__field--wide{grid-column:1/-1}.mhc-dform__field>label,.mhc-dform__label{font-size:13px;font-weight:500;color:#50575e}';
		$css .= '.mhc-dform input[type=text],.mhc-dform select,.mhc-dform textarea{width:100%;max-width:none;min-height:40px;margin:0;padding:6px 12px;border:1px solid #c3c4c7;border-radius:6px;background-color:#fff;font-size:14px;line-height:1.6;color:#1d2327;box-shadow:none}.mhc-dform select{padding-inline-end:32px;background-position:left 10px center}.mhc-dform textarea{min-height:64px;resize:vertical}.mhc-dform input[type=text]:focus,.mhc-dform select:focus,.mhc-dform textarea:focus{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;outline:0}.mhc-dform input[dir=ltr]{text-align:right}.mhc-dform select:disabled{background-color:#f6f7f7;color:#a7aaad}';
		$css .= '.mhc-dform__hint{font-size:12px;line-height:1.6;color:#646970}.mhc-dform__code{display:flex;align-items:center;justify-content:flex-end;min-height:40px;padding:0 12px;border:1px dashed #c3c4c7;border-radius:6px;background:#f6f7f7;font-size:14px}.mhc-dform__check{display:flex;align-items:center;gap:8px;min-height:40px;font-size:13px;color:#1d2327}.mhc-dform__check input{margin:0}.mhc-dform__foot{display:flex;justify-content:flex-start;padding-top:4px}.mhc-dform__foot .button{min-height:40px;padding:0 20px}';
		$css .= '@media (max-width:782px){.mhc-dform__grid{grid-template-columns:minmax(0,1fr)}.mhc-dform input[type=text],.mhc-dform select,.mhc-dform textarea{font-size:16px}.mhc-dform__foot .button{width:100%}}';
		$css .= '.mhc-phase-head{display:flex;align-items:center;justify-content:space-between;margin:14px 0 8px;padding-bottom:6px;border-bottom:1px solid #f0f0f1;font-size:13px}.mhc-phase-head:first-child{margin-top:0}.mhc-phase-head a{text-decoration:none;color:#1d2327}.mhc-phase-head a:hover{color:#2271b1}.mhc-phase-head span{font-weight:600}.mhc-steps-row{clear:both;float:none;margin:-4px 0 8px;font-size:12px}';
		$css .= '.column-progress .mhc-progress__line{display:block;margin:0;line-height:1.7;white-space:nowrap}.column-progress .mhc-progress__last{font-size:12px;color:#646970}.wp-list-table.courses .column-progress{width:170px}';
		$css .= '.mhc-dash-stats .mns-stats{grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}.mhc-dash-stats .mns-stat{min-width:0}.mhc-dash-stats .mns-stat__value{font-size:20px;white-space:nowrap}.mhc-dash-stats .mns-stat__value small{font-size:12px}.mhc-dash-stats .mns-stat__meta{white-space:normal}@media (max-width:1280px){.mhc-dash-stats .mns-stats{grid-template-columns:repeat(3,minmax(0,1fr))}}@media (max-width:600px){.mhc-dash-stats .mns-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}';
		$css .= '.mhc-stage-board{display:grid;grid-template-columns:1fr 2fr 1fr;gap:16px}.mhc-stage-board__col{min-width:0;padding-inline-start:16px;border-inline-start:1px solid #f0f0f1}.mhc-stage-board__col:first-child{padding-inline-start:0;border-inline-start:0}.mhc-stage-board__title{margin:0 0 10px;font-size:13px}.mhc-stage-board__title a{color:#1d2327;text-decoration:none}.mhc-stage-board__title a:hover{color:#2271b1}.mhc-stage-board__cells{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px}@media (max-width:960px){.mhc-stage-board{grid-template-columns:minmax(0,1fr)}.mhc-stage-board__col{padding:0;border:0}}';
		$css .= '.mhc-trend--group .mhc-trend__bars{gap:1px}.mhc-trend--group .mhc-trend__bar{width:28%;max-width:10px}.mhc-trend__bar--paid,.mhc-trend__key--paid{background:#0ea5e9}.mhc-trend__bar--rec,.mhc-trend__key--rec{background:#2271b1}.mhc-trend__bar--closed,.mhc-trend__key--closed{background:#16a34a}.mhc-trend__legend{display:flex;flex-wrap:wrap;gap:6px 18px}.mhc-trend__item{display:inline-flex;align-items:center;gap:6px}';
		$css .= '.column-progress .mhc-progress__phase{display:block;margin:0 0 6px}.column-progress .mhc-progress__phase .mhc-progress{margin:2px 0 0}';
		$css .= '.mhc-dadd .mns-set-card+.mns-set-card{margin-top:20px}.mhc-dadd__filter{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 12px}.mhc-dadd__filter input{flex:1 1 220px;max-width:360px}.mhc-dadd__filter select{flex:none;width:auto;max-width:100%}.mhc-dadd .mns-nadd__field select{align-self:flex-start;width:auto;max-width:100%;min-height:40px}.mhc-dadd__spin{display:inline-block;width:18px;height:18px;margin-inline-start:10px;vertical-align:middle;border:2px solid #c3c4c7;border-top-color:#2271b1;border-radius:50%;animation:mhc-spin .7s linear infinite}.mhc-dadd__spin[hidden]{display:none}@keyframes mhc-spin{to{transform:rotate(360deg)}}@media (prefers-reduced-motion:reduce){.mhc-dadd__spin{animation-duration:1.6s}}.mhc-dadd__acts{display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end;white-space:nowrap}.mhc-dadd__acts form{margin:0}.mhc-dadd .mns-nadd__users td{vertical-align:middle}.mhc-dadd select[data-mhc-city]:disabled{background-color:#f6f7f7;color:#a7aaad}';
		$css .= '.mhc-cpn__head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin:0 0 12px}.mhc-cpn__head .title{margin:0}.mhc-cpn__head .mns-set-card__lead{margin:4px 0 0}.mhc-cpn__table td{vertical-align:middle}.mhc-cpn__code{font-weight:600;letter-spacing:.04em;text-decoration:none}.mhc-cpn__state{display:inline-block;padding:2px 8px;border-radius:4px;font-size:12px;background:#f0f0f1;color:#50575e}.mhc-cpn__state.is-on{background:#edfaef;color:#00704a}.mhc-cpn__acts{white-space:nowrap}.mhc-cpn__inline{display:inline;margin:0}.mhc-cpn__del{color:#b32d2e!important;border-color:#b32d2e!important}.mhc-cpn__back{margin:0 0 12px}.mhc-cpn__back a{text-decoration:none}.mhc-cpn__codeinput{text-transform:uppercase;letter-spacing:.04em;text-align:left}.mhc-cpn__types label{margin-inline-end:16px}.mhc-cpn__date{width:140px;text-align:left}.mns-set-card+.mns-set-card,.mhc-cpn+.mns-set-card{margin-top:20px}.mhc-cpn__preview{margin:0 0 16px;padding:12px 14px;border:1px solid #dcdcde;border-radius:4px;background:#f6f7f7}.mhc-cpn__preview p{margin:6px 0 0;line-height:1.9}.mhc-cpn__filters{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 12px}.mhc-cpn__filters select{flex:none;width:auto;max-width:100%}.mhc-cpn__people td,.mhc-cpn__people th{vertical-align:middle}.mhc-cpn__people tbody tr[hidden]{display:none}.mhc-cpn__phone{text-align:right}.mhc-sms-old{display:flex;align-items:center;gap:6px;margin:6px 0 4px;padding:8px 10px;border-inline-start:3px solid #dba617;background:#fcf9e8;color:#50575e;font-size:13px}.mhc-sms-old .dashicons{flex:none;color:#996800}';
		wp_register_style( 'mhc-admin-hint', false, array(), MHC_VERSION );
		wp_enqueue_style( 'mhc-admin-hint' );
		wp_add_inline_style( 'mhc-admin-hint', $css );
	}
}
