<?php
/**
 * «پرستاران هر منطقه» tab of the coverage screen: country → province → city (districts), plus CSV.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Nurse_Areas {

	public const TAB = 'areas';

	/** Body of the tab (the coverage screen prints the page header, tabs and footer). */
	public static function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$prov = isset( $_GET['province'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_GET['province'] ) ) ) : '';
		$city = isset( $_GET['city_id'] ) ? absint( $_GET['city_id'] ) : 0;
		// phpcs:enable
		if ( '' !== $prov && ! MNS_Locations::province( $prov ) ) {
			$prov = '';
		}
		$city_name = ( '' !== $prov && $city > 0 ) ? MNS_Locations::city_name( $prov, $city ) : '';
		if ( '' === $city_name ) {
			$city = 0;
		}

		$data = MNS_Nurse_Area_Stats::load();
		MNS_Admin_Ui::lead( 'تعداد پرستاران تأییدشده در هر استان، شهر و منطقه. هر پرستار می‌تواند چند منطقه داشته باشد، پس جمع ردیف‌ها می‌تواند از تعداد کل بیشتر باشد.' );
		self::cards( $data );
		self::toolbar( $prov, $city, $city_name );

		if ( '' === $prov ) {
			self::country( $data );
		} elseif ( ! $city ) {
			self::province( $data, $prov );
		} else {
			self::city( $data, $prov, $city, $city_name );
		}
	}

	private static function cards( array $data ): void {
		$all    = MNS_Nurse_Area_Stats::count( $data, $data['nurses'] );
		$cities = 0;
		foreach ( $data['provinces'] as $p ) {
			$cities += count( $p['cities'] );
		}
		MNS_Admin_Ui::stats(
			array(
				array(
					'label' => 'پرستار فعال',
					'value' => MNS_Admin_Ui::fa_n( $all['active'] ),
					'unit'  => 'نفر',
					'meta'  => 'زن ' . MNS_Admin_Ui::fa_n( $all['female'] ) . ' · مرد ' . MNS_Admin_Ui::fa_n( $all['male'] ),
					'url'   => self::nurses_url( 'approved' ),
				),
				array(
					'label' => 'در حال پذیرش',
					'value' => MNS_Admin_Ui::fa_n( $all['accepting'] ),
					'unit'  => 'نفر',
					'url'   => self::nurses_url( 'accepting' ),
				),
				array(
					'label' => 'استان‌های دارای پرستار',
					'value' => MNS_Admin_Ui::fa_n( count( $data['provinces'] ) ),
					'meta'  => 'از ' . MNS_Admin_Ui::fa_n( count( MNS_Locations::provinces() ) ) . ' استان',
				),
				array(
					'label' => 'شهرهای انتخاب‌شده',
					'value' => MNS_Admin_Ui::fa_n( $cities ),
					'meta'  => 'بدون احتساب «همه‌ی شهرهای استان»',
				),
			)
		);
	}

	private static function toolbar( string $prov, int $city, string $city_name ): void {
		$crumbs = array( array( 'همه‌ی استان‌ها', '' !== $prov ? self::url() : '' ) );
		if ( '' !== $prov ) {
			$crumbs[] = array( 'استان ' . MNS_Admin_Ui::province_name( $prov ), $city ? self::url( array( 'province' => $prov ) ) : '' );
		}
		if ( $city ) {
			$crumbs[] = array( 'شهر ' . $city_name, '' );
		}
		echo '<div class="mns-areas-bar"><nav class="mns-crumbs" aria-label="مسیر">';
		foreach ( $crumbs as $i => $c ) {
			if ( $i ) {
				echo '<span class="mns-crumbs__sep" aria-hidden="true">‹</span>';
			}
			if ( '' !== $c[1] ) {
				echo '<a href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a>';
			} else {
				echo '<strong aria-current="page">' . esc_html( $c[0] ) . '</strong>';
			}
		}
		echo '</nav>';
		$export = wp_nonce_url( self::url( array( 'mns_dl' => 'areas' ) ), 'mns_export_areas' );
		echo '<a class="button" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> خروجی CSV (همه‌ی مناطق)</a>';
		echo '</div>';
	}

	private static function country( array $data ): void {
		$names = array();
		foreach ( MNS_Locations::provinces() as $p ) {
			$names[ (string) $p['code'] ] = (string) $p['name'];
		}
		foreach ( array_keys( $data['provinces'] ) as $code ) {
			if ( ! isset( $names[ $code ] ) ) {
				$names[ $code ] = MNS_Admin_Ui::province_name( (string) $code );
			}
		}
		$rows = array();
		foreach ( $names as $code => $name ) {
			$code   = (string) $code;
			$rows[] = array(
				'name'   => $name,
				'url'    => isset( $data['provinces'][ $code ] ) ? self::url( array( 'province' => $code ) ) : '',
				'counts' => MNS_Nurse_Area_Stats::count( $data, MNS_Nurse_Area_Stats::province_set( $data, $code ) ),
				'filter' => array( 'province' => $code ),
			);
		}
		self::table( 'پرستاران هر استان', 'استان', self::by_count( $rows ) );
	}

	private static function province( array $data, string $prov ): void {
		$rows = array();
		foreach ( array_keys( $data['provinces'][ $prov ]['cities'] ?? array() ) as $cid ) {
			$cid    = (int) $cid;
			$name   = MNS_Locations::city_name( $prov, $cid );
			$rows[] = array(
				'name'   => '' !== $name ? $name : 'شهر ' . MNS_Admin_Ui::fa_n( $cid ),
				'url'    => '' !== $name && MNS_Locations::districts_for( $prov, $name ) ? self::url( array( 'province' => $prov, 'city_id' => $cid ) ) : '',
				'counts' => MNS_Nurse_Area_Stats::count( $data, MNS_Nurse_Area_Stats::city_set( $data, $prov, $cid ) ),
				'filter' => array( 'province' => $prov, 'city_id' => $cid ),
			);
		}
		$rows  = self::by_count( $rows );
		$whole = $data['provinces'][ $prov ]['whole'] ?? array();
		if ( $whole ) {
			$rows[] = array(
				'name'   => 'سایر شهرهای استان',
				'note'   => 'پرستارانی که «همه‌ی شهرها» را انتخاب کرده‌اند؛ در شهرهای بالا هم شمرده شده‌اند.',
				'url'    => '',
				'counts' => MNS_Nurse_Area_Stats::count( $data, $whole ),
				'filter' => null,
			);
		}
		self::table( 'پرستاران هر شهر', 'شهر', $rows );
	}

	private static function city( array $data, string $prov, int $city, string $city_name ): void {
		$labels = MNS_Locations::districts_for( $prov, $city_name );
		if ( ! $labels ) {
			$row = array(
				'name'   => $city_name,
				'url'    => '',
				'counts' => MNS_Nurse_Area_Stats::count( $data, MNS_Nurse_Area_Stats::city_set( $data, $prov, $city ) ),
				'filter' => array( 'province' => $prov, 'city_id' => $city ),
			);
			self::table( 'پرستاران شهر', 'شهر', array( $row ) );
			return;
		}
		// Districts stay in their own order so gaps are easy to spot.
		$rows = array();
		foreach ( array_values( $labels ) as $i => $label ) {
			$rows[] = array(
				'name'   => MNS_Format::digits( $label ),
				'url'    => '',
				'counts' => MNS_Nurse_Area_Stats::count( $data, MNS_Nurse_Area_Stats::district_set( $data, $prov, $city, $i + 1 ) ),
				'filter' => array( 'province' => $prov, 'city_id' => $city, 'district_no' => $i + 1 ),
			);
		}
		self::table( 'پرستاران هر منطقه', 'منطقه', $rows );
	}

	/** Most nurses first, then by name. */
	private static function by_count( array $rows ): array {
		usort(
			$rows,
			static function ( $a, $b ) {
				return array( $b['counts']['active'], $a['name'] ) <=> array( $a['counts']['active'], $b['name'] );
			}
		);
		return $rows;
	}

	private static function table( string $title, string $first, array $rows ): void {
		echo '<div class="postbox mns-box mns-box--spaced"><div class="postbox-header"><h2>' . esc_html( $title ) . '</h2></div><div class="inside">';
		if ( ! $rows ) {
			echo '<p class="mns-muted">هنوز پرستار فعالی در این محدوده ثبت نشده است.</p></div></div>';
			return;
		}
		// Column => nurse list view + extra filter.
		$cells = array(
			'active'    => array( 'approved', array() ),
			'accepting' => array( 'accepting', array() ),
			'female'    => array( 'approved', array( 'gender' => 'female' ) ),
			'male'      => array( 'approved', array( 'gender' => 'male' ) ),
		);
		echo '<table class="widefat striped mns-areas"><thead><tr><th>' . esc_html( $first ) . '</th><th>پرستار فعال</th><th>در حال پذیرش</th><th>زن</th><th>مرد</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$c = $row['counts'];
			echo '<tr' . ( $c['active'] ? '' : ' class="mns-areas__zero"' ) . '><th scope="row">';
			if ( '' !== $row['url'] ) {
				echo '<a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['name'] ) . '</a>';
			} else {
				echo esc_html( $row['name'] );
			}
			if ( ! empty( $row['note'] ) ) {
				echo '<span class="mns-muted mns-areas__note">' . esc_html( $row['note'] ) . '</span>';
			}
			echo '</th>';
			foreach ( $cells as $key => $cell ) {
				echo '<td>';
				if ( $c[ $key ] && null !== $row['filter'] ) {
					echo '<a href="' . esc_url( self::nurses_url( $cell[0], $row['filter'] + $cell[1] ) ) . '" title="دیدن فهرست">' . esc_html( MNS_Admin_Ui::fa_n( $c[ $key ] ) ) . '</a>';
				} else {
					echo esc_html( MNS_Admin_Ui::fa_n( $c[ $key ] ) );
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div></div>';
	}

	private static function url( array $args = array() ): string {
		return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_COVERAGE, array( 'tab' => self::TAB ) + $args );
	}

	private static function nurses_url( string $view, array $args = array() ): string {
		return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'view' => $view ) + $args );
	}

	/** One line per province, city and district that has at least one active nurse. */
	public static function stream_csv(): void {
		$data = MNS_Nurse_Area_Stats::load();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-nurses-by-area.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'سطح', 'استان', 'شهر', 'منطقه', 'پرستار فعال', 'در حال پذیرش', 'زن', 'مرد' ) );
		$line = static function ( string $level, string $prov, string $city, string $district, array $set ) use ( $out, $data ) {
			$c = MNS_Nurse_Area_Stats::count( $data, $set );
			if ( $c['active'] ) {
				fputcsv( $out, array( $level, $prov, $city, $district, $c['active'], $c['accepting'], $c['female'], $c['male'] ) );
			}
		};
		foreach ( $data['provinces'] as $code => $p ) {
			$code  = (string) $code;
			$pname = MNS_Admin_Ui::province_name( $code );
			$line( 'استان', $pname, '', '', $p['any'] );
			$line( 'همه‌ی شهرهای استان', $pname, '', '', $p['whole'] );
			foreach ( array_keys( $p['cities'] ) as $cid ) {
				$cname = MNS_Locations::city_name( $code, (int) $cid );
				$line( 'شهر', $pname, $cname, '', MNS_Nurse_Area_Stats::city_set( $data, $code, (int) $cid ) );
				foreach ( array_values( (array) MNS_Locations::districts_for( $code, $cname ) ) as $i => $label ) {
					$line( 'منطقه', $pname, $cname, (string) $label, MNS_Nurse_Area_Stats::district_set( $data, $code, (int) $cid, $i + 1 ) );
				}
			}
		}
		fclose( $out );
		exit;
	}
}
