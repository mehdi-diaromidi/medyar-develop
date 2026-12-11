<?php
/**
 * Services catalog (T-3.1 / RUN-G).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Services {

	/**
	 * @param int|string $id_or_slug Id or slug.
	 * @return array<string,mixed>|null
	 */
	public static function get( $id_or_slug ): ?array {
		global $wpdb;
		$table = MNS_DB::table( 'services' );
		if ( is_numeric( $id_or_slug ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", (int) $id_or_slug ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s LIMIT 1", sanitize_title( (string) $id_or_slug ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return self::normalize( $row );
	}

	/**
	 * Active patient-facing catalog (excludes self-test fixtures).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_active(): array {
		global $wpdb;
		$table = MNS_DB::table( 'services' );
		$alive = class_exists( 'MNS_Trash', true ) ? ' AND ' . MNS_Trash::alive_sql() : '';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} WHERE active = 1{$alive} ORDER BY sort ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( 0 === strpos( (string) $row['slug'], 'mns_selftest' ) ) {
					continue;
				}
				$n = self::normalize( $row );
				if ( $n ) {
					$out[] = $n;
				}
			}
		}
		return $out;
	}

	/**
	 * Categories with nested active subservices (patient UI).
	 *
	 * @return array<int,array{slug:string,label:string,manual_assign:bool,services:array<int,array<string,mixed>>}>
	 */
	/**
	 * One icon per category (same set the dashboard tiles and the order page chip use).
	 */
	public static function category_icon( string $slug ): string {
		/* One designed icon per category (defined in public/views/partials/icons.php as "cat-<slug>"). */
		$map = array(
			'inj_serum'   => 'cat-inj_serum',
			'wound'       => 'cat-wound',
			'catheter'    => 'cat-catheter',
			'tube_stoma'  => 'cat-tube_stoma',
			'vitals'      => 'cat-vitals',
			'post_dis'    => 'cat-post_dis',
			'hourly'      => 'cat-hourly',
			'respiratory' => 'cat-respiratory',
			'education'   => 'cat-education',
			'other'       => 'cat-other',
		);
		return $map[ $slug ] ?? 'orders';
	}

	/**
	 * Everyday words people type for a service, besides its official name (feeds the quick-order search).
	 */
	public static function search_words( string $slug ): string {
		static $map = array(
			'im_injection'     => 'آمپول سوزن',
			'sc_injection'     => 'آمپول انسولین',
			'iv_injection'     => 'آمپول رگ',
			'iv_infusion'      => 'سرم دارو',
			'iv_cannula'       => 'آنژیوکت رگ سرم',
			'wound_surg_dress' => 'پانسمان عمل بخیه',
			'wound_pressure'   => 'زخم بستر',
			'wound_diabetic'   => 'زخم پا دیابت',
			'suture_removal'   => 'بخیه کشیدن',
			'foley_manage'     => 'سوند فولی ادرار',
			'urine_bag'        => 'کیسه ادرار سوند',
			'ng_tube_care'     => 'سوند معده NG',
			'peg_site_care'    => 'PEG گاستروستومی',
			'stoma_care'       => 'کولوستومی ایلئوستومی کیسه',
			'bp_check'         => 'فشارخون فشار',
			'bg_check'         => 'قند دیابت گلوکز',
			'pulse_rr_temp'    => 'تب نبض',
			'spo2_check'       => 'اکسیژن پالس اکسیمتر',
			'post_dis_assess'  => 'ترخیص بیمارستان',
			'o2_therapy'       => 'اکسیژن کپسول',
			'nebulizer'        => 'بخور اسپری',
			'suction'          => 'ساکشن ترشح',
			'tracheostomy'     => 'تراکیوستومی',
			'hourly_elder'     => 'سالمند پرستار شبانه روزی',
			'hourly_bed'       => 'بیمار تخت پرستار',
			'edu_sc_inject'    => 'انسولین قلم',
		);
		return $map[ $slug ] ?? '';
	}

	/**
	 * Icon key for a category or service name (used where only the text is known, e.g. the admin preview samples).
	 * '' when nothing matches.
	 */
	public static function category_icon_for_label( string $label ): string {
		$label = trim( $label );
		if ( '' === $label ) {
			return '';
		}
		foreach ( self::categories() as $cat ) {
			if ( (string) ( $cat['label'] ?? '' ) === $label ) {
				return self::category_icon( (string) ( $cat['slug'] ?? '' ) );
			}
		}
		$words = array(
			'سرم'     => 'inj_serum',
			'تزریق'   => 'inj_serum',
			'پانسمان' => 'wound',
			'زخم'     => 'wound',
			'سوند'    => 'catheter',
			'لوله'    => 'tube_stoma',
			'استوما'  => 'tube_stoma',
			'علائم'   => 'vitals',
			'پایش'    => 'vitals',
			'ترخیص'   => 'post_dis',
			'جراحی'   => 'post_dis',
			'ساعتی'   => 'hourly',
			'تنفس'    => 'respiratory',
			'آموزش'   => 'education',
		);
		foreach ( $words as $word => $slug ) {
			if ( false !== mb_strpos( $label, $word ) ) {
				return self::category_icon( $slug );
			}
		}
		return '';
	}

	public static function categories(): array {
		$grouped = array();
		foreach ( self::list_active() as $svc ) {
			$cat = (string) ( $svc['category'] ?? '' );
			if ( '' === $cat ) {
				$cat = 'other';
			}
			if ( ! isset( $grouped[ $cat ] ) ) {
				$grouped[ $cat ] = array(
					'slug'          => $cat,
					'label'         => (string) ( $svc['category_label'] !== '' ? $svc['category_label'] : $cat ),
					'manual_assign' => false,
					'services'      => array(),
				);
			}
			if ( ! empty( $svc['manual_assign'] ) ) {
				$grouped[ $cat ]['manual_assign'] = true;
			}
			if ( '' === $grouped[ $cat ]['label'] && ! empty( $svc['category_label'] ) ) {
				$grouped[ $cat ]['label'] = (string) $svc['category_label'];
			}
			$grouped[ $cat ]['services'][] = $svc;
		}
		return array_values( $grouped );
	}

	/**
	 * Unique category key+label pairs for admin pickers (includes inactive services).
	 *
	 * @return array<int,array{key:string,label:string}>
	 */
	public static function category_choices(): array {
		$map = array();
		foreach ( self::list_all() as $svc ) {
			$key = sanitize_key( (string) ( $svc['category'] ?? '' ) );
			if ( '' === $key ) {
				$key = 'other';
			}
			$lab = (string) ( $svc['category_label'] !== '' ? $svc['category_label'] : $key );
			if ( ! isset( $map[ $key ] ) ) {
				$map[ $key ] = array(
					'key'   => $key,
					'label' => $lab,
				);
				continue;
			}
			if ( '' === (string) ( $map[ $key ]['label'] ?? '' ) || $key === (string) ( $map[ $key ]['label'] ?? '' ) ) {
				$map[ $key ]['label'] = $lab;
			}
		}
		$out = array_values( $map );
		usort(
			$out,
			static function ( $a, $b ) {
				return strcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
			}
		);
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_all(): array {
		global $wpdb;
		$table = MNS_DB::table( 'services' );
		$alive = class_exists( 'MNS_Trash', true ) ? ' WHERE ' . MNS_Trash::alive_sql() : '';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table}{$alive} ORDER BY category ASC, sort ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$n = self::normalize( $row );
				if ( $n ) {
					$out[] = $n;
				}
			}
		}
		return $out;
	}

	/**
	 * Preferred default active service for fixtures/E2E (replaces hard-coded serum).
	 */
	public static function default_active_slug(): string {
		foreach ( array( 'im_injection', 'iv_infusion', 'sc_injection' ) as $slug ) {
			$s = self::get( $slug );
			if ( $s && ! empty( $s['active'] ) ) {
				return $slug;
			}
		}
		$all = self::list_active();
		return ! empty( $all[0]['slug'] ) ? (string) $all[0]['slug'] : 'serum';
	}

	/**
	 * Admin update (minimal fields).
	 *
	 * @param int                 $id   Service id.
	 * @param array<string,mixed> $data Fields.
	 * @throws MNS_Error On failure.
	 */
	public static function update_admin( int $id, array $data ): array {
		if ( $id <= 0 ) {
			throw MNS_Error::validation( 'خدمت نامعتبر است.' );
		}
		$existing = self::get( $id );
		if ( ! $existing ) {
			throw MNS_Error::not_found( 'خدمت یافت نشد.' );
		}
		$fields  = array();
		$formats = array();
		if ( isset( $data['name'] ) ) {
			$name = sanitize_text_field( (string) $data['name'] );
			if ( '' === $name ) {
				throw MNS_Error::validation( 'نام الزامی است.', 'name' );
			}
			$fields['name'] = $name;
			$formats[]      = '%s';
		}
		if ( isset( $data['category_label'] ) ) {
			$fields['category_label'] = sanitize_text_field( (string) $data['category_label'] );
			$formats[]                = '%s';
		}
		if ( isset( $data['category'] ) ) {
			$cat = sanitize_key( (string) $data['category'] );
			if ( '' !== $cat ) {
				$fields['category'] = $cat;
				$formats[]          = '%s';
			}
		}
		if ( isset( $data['sort'] ) ) {
			$fields['sort'] = max( 0, (int) $data['sort'] );
			$formats[]      = '%d';
		}
		if ( isset( $data['active'] ) ) {
			$fields['active'] = $data['active'] ? 1 : 0;
			$formats[]        = '%d';
		}
		if ( isset( $data['price_from'] ) ) {
			$fields['price_from'] = max( 0, (int) $data['price_from'] );
			$formats[]            = '%d';
		}
		if ( isset( $data['price_to'] ) ) {
			$fields['price_to'] = max( 0, (int) $data['price_to'] );
			$formats[]          = '%d';
		}
		if ( isset( $data['has_drug_step'] ) ) {
			$fields['has_drug_step'] = $data['has_drug_step'] ? 1 : 0;
			$formats[]              = '%d';
		}
		if ( isset( $data['requires_rx'] ) ) {
			$fields['requires_rx'] = $data['requires_rx'] ? 1 : 0;
			$formats[]             = '%d';
		}
		if ( isset( $data['needs_explicit_nurse'] ) ) {
			$fields['needs_explicit_nurse'] = $data['needs_explicit_nurse'] ? 1 : 0;
			$formats[]                     = '%d';
		}
		if ( isset( $data['manual_assign'] ) ) {
			$fields['manual_assign'] = $data['manual_assign'] ? 1 : 0;
			$formats[]               = '%d';
		}
		if ( isset( $data['checklist_draft'] ) ) {
			$fields['checklist_draft'] = $data['checklist_draft'] ? 1 : 0;
			$formats[]                 = '%d';
		}
		if ( array_key_exists( 'checklist', $data ) ) {
			$items = $data['checklist'];
			if ( is_string( $items ) ) {
				$trim = trim( $items );
				if ( '' !== $trim && ( '{' === $trim[0] || '[' === $trim[0] ) ) {
					$decoded = json_decode( $trim, true );
					if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
						$items = $decoded;
					} else {
						$lines = preg_split( '/\r\n|\r|\n/', $items );
						$items = array();
						if ( is_array( $lines ) ) {
							foreach ( $lines as $line ) {
								$line = trim( (string) $line );
								if ( '' !== $line ) {
									$items[] = sanitize_text_field( $line );
								}
							}
						}
					}
				} else {
					$lines = preg_split( '/\r\n|\r|\n/', $items );
					$items = array();
					if ( is_array( $lines ) ) {
						foreach ( $lines as $line ) {
							$line = trim( (string) $line );
							if ( '' !== $line ) {
								$items[] = sanitize_text_field( $line );
							}
						}
					}
				}
			}
			if ( ! is_array( $items ) ) {
				throw MNS_Error::validation( 'چک‌لیست نامعتبر است.', 'checklist' );
			}
			// v2 structured template.
			if ( isset( $items['v'] ) || isset( $items['mode'] ) || isset( $items['steps'] ) || isset( $items['builtin'] ) ) {
				if ( ! class_exists( 'MNS_Checklist', true ) ) {
					throw MNS_Error::validation( 'موتور چک‌لیست در دسترس نیست.', 'checklist' );
				}
				$prev = is_array( $existing['checklist'] ?? null ) ? $existing['checklist'] : array();
				$items = MNS_Checklist::merge_keys( $items, $prev );
				$items = MNS_Checklist::validate_template( $items, $existing );
				$fields['checklist'] = wp_json_encode( $items );
			} elseif ( array() === $items || ( class_exists( 'MNS_Checklist', true ) && MNS_Checklist::is_legacy_string_list( $items ) ) ) {
				$clean = array();
				foreach ( $items as $line ) {
					$line = sanitize_text_field( (string) $line );
					if ( '' !== $line ) {
						$clean[] = $line;
					}
				}
				$fields['checklist'] = wp_json_encode( array_values( $clean ) );
			} else {
				throw MNS_Error::validation( 'چک‌لیست نامعتبر است.', 'checklist' );
			}
			$formats[] = '%s';
		}
		if ( array_key_exists( 'config', $data ) ) {
			$cfg = $data['config'];
			if ( is_string( $cfg ) ) {
				$decoded = json_decode( $cfg, true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					throw MNS_Error::validation( 'JSON پیکربندی نامعتبر است.', 'config' );
				}
				$cfg = $decoded;
			}
			if ( ! is_array( $cfg ) ) {
				throw MNS_Error::validation( 'پیکربندی نامعتبر است.', 'config' );
			}
			$fields['config'] = wp_json_encode( $cfg );
			$formats[]        = '%s';
		}
		if ( empty( $fields ) ) {
			return $existing;
		}
		$fields['updated_at'] = MNS_Time::now_utc();
		$formats[]            = '%s';
		global $wpdb;
		$r = $wpdb->update( MNS_DB::table( 'services' ), $fields, array( 'id' => $id ), $formats, array( '%d' ) );
		if ( false === $r ) {
			throw MNS_Error::server( 'ذخیره‌ی خدمت ناموفق بود.' );
		}
		$fresh = self::get( $id );
		if ( ! $fresh ) {
			throw MNS_Error::server();
		}
		return $fresh;
	}

	/**
	 * Create service (slug only at create). Deletion is forbidden — deactivate instead.
	 *
	 * @param array<string,mixed> $data Fields.
	 * @throws MNS_Error On failure.
	 */
	public static function create_admin( array $data ): array {
		$name = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$slug = sanitize_title( (string) ( $data['slug'] ?? '' ) );
		if ( '' === $name ) {
			throw MNS_Error::validation( 'نام الزامی است.', 'name' );
		}
		if ( '' === $slug ) {
			$slug = sanitize_title( $name );
		}
		if ( '' === $slug ) {
			throw MNS_Error::validation( 'شناسه‌ی انگلیسی الزامی است.', 'slug' );
		}
		if ( self::get( $slug ) ) {
			throw MNS_Error::validation( 'این شناسه قبلاً استفاده شده.', 'slug' );
		}
		$cat       = sanitize_key( (string) ( $data['category'] ?? 'other' ) );
		$cat_label = sanitize_text_field( (string) ( $data['category_label'] ?? $cat ) );
		$now       = MNS_Time::now_utc();
		$row       = array(
			'slug'                 => $slug,
			'category'             => $cat ?: 'other',
			'category_label'       => $cat_label,
			'name'                 => $name,
			'active'               => ! empty( $data['active'] ) ? 1 : 0,
			'price_from'           => max( 0, (int) ( $data['price_from'] ?? 0 ) ),
			'price_to'             => max( 0, (int) ( $data['price_to'] ?? 0 ) ),
			'has_drug_step'        => ! empty( $data['has_drug_step'] ) ? 1 : 0,
			'requires_rx'          => ! empty( $data['requires_rx'] ) ? 1 : 0,
			'needs_explicit_nurse' => ! empty( $data['needs_explicit_nurse'] ) ? 1 : 0,
			'manual_assign'        => ! empty( $data['manual_assign'] ) ? 1 : 0,
			'checklist_draft'      => array_key_exists( 'checklist_draft', $data ) ? ( $data['checklist_draft'] ? 1 : 0 ) : 1,
			'checklist'            => wp_json_encode( array() ),
			'sort'                 => max( 0, (int) ( $data['sort'] ?? 999 ) ),
			'config'               => wp_json_encode(
				array(
					'order_fields' => array(),
					'tokens'       => array(),
					'consumables'  => array(),
				)
			),
			'created_at'           => $now,
			'updated_at'           => $now,
		);
		global $wpdb;
		$ok = $wpdb->insert( MNS_DB::table( 'services' ), $row );
		if ( ! $ok ) {
			throw MNS_Error::server( 'ساخت خدمت ناموفق بود.' );
		}
		$fresh = self::get( (int) $wpdb->insert_id );
		if ( ! $fresh ) {
			throw MNS_Error::server();
		}
		return $fresh;
	}

	/**
	 * Rename category_label for all services sharing old label (and optional category key).
	 *
	 * @throws MNS_Error On failure.
	 */
	public static function rename_category( string $old_label, string $new_label, string $category_key = '' ): int {
		$old_label = sanitize_text_field( $old_label );
		$new_label = sanitize_text_field( $new_label );
		if ( '' === $old_label || '' === $new_label ) {
			throw MNS_Error::validation( 'نام دسته الزامی است.' );
		}
		global $wpdb;
		$t = MNS_DB::table( 'services' );
		if ( '' !== $category_key ) {
			$n = $wpdb->update(
				$t,
				array(
					'category_label' => $new_label,
					'updated_at'     => MNS_Time::now_utc(),
				),
				array(
					'category_label' => $old_label,
					'category'       => sanitize_key( $category_key ),
				),
				array( '%s', '%s' ),
				array( '%s', '%s' )
			);
		} else {
			$n = $wpdb->update(
				$t,
				array(
					'category_label' => $new_label,
					'updated_at'     => MNS_Time::now_utc(),
				),
				array( 'category_label' => $old_label ),
				array( '%s', '%s' ),
				array( '%s' )
			);
		}
		return false === $n ? 0 : (int) $n;
	}

	/**
	 * Deactivate all services in a category_label group.
	 */
	public static function deactivate_category( string $label ): int {
		$label = sanitize_text_field( $label );
		if ( '' === $label ) {
			return 0;
		}
		global $wpdb;
		$n = $wpdb->update(
			MNS_DB::table( 'services' ),
			array(
				'active'     => 0,
				'updated_at' => MNS_Time::now_utc(),
			),
			array( 'category_label' => $label ),
			array( '%d', '%s' ),
			array( '%s' )
		);
		return false === $n ? 0 : (int) $n;
	}

	/**
	 * Reorder services by id => sort map.
	 *
	 * @param array<int,int> $id_to_sort Map.
	 */
	public static function reorder( array $id_to_sort ): void {
		global $wpdb;
		$t   = MNS_DB::table( 'services' );
		$now = MNS_Time::now_utc();
		foreach ( $id_to_sort as $id => $sort ) {
			$id = (int) $id;
			if ( $id <= 0 ) {
				continue;
			}
			$wpdb->update(
				$t,
				array(
					'sort'       => max( 0, (int) $sort ),
					'updated_at' => $now,
				),
				array( 'id' => $id ),
				array( '%d', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * True if service appears on any order_items row.
	 */
	public static function used_on_orders( int $service_id ): bool {
		if ( $service_id <= 0 ) {
			return false;
		}
		global $wpdb;
		$n = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . MNS_DB::table( 'order_items' ) . ' WHERE service_id = %d LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL
				$service_id
			)
		);
		return $n > 0;
	}

	/**
	 * Default order_fields config for slice-1 services.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_config_for_slug( string $slug ): array {
		$base = array(
			'order_fields' => array(
				'serum_types' => array( 'نرمال سالین', 'دکستروز', 'رینگر', 'تقویتی و ویتامین', 'طبق نسخه پزشک' ),
				'rx_types'    => array( 'طبق نسخه پزشک' ),
				'vein_access' => array(
					array( 'value' => 'normal', 'label' => 'معمولی' ),
					array( 'value' => 'hard', 'label' => 'دشوار' ),
					array( 'value' => 'unknown', 'label' => 'نمی‌دانم' ),
				),
				'allergy'     => array(
					array( 'value' => 'no', 'label' => 'ندارد' ),
					array( 'value' => 'yes', 'label' => 'دارد' ),
					array( 'value' => 'unknown', 'label' => 'نمی‌دانم' ),
				),
			),
			'tokens'       => array(),
			'consumables'  => array(),
		);
		if ( 'injection' === $slug ) {
			$base['order_fields']['serum_types'] = array();
			$base['order_fields']['rx_types']    = array();
		}
		return $base;
	}

	/**
	 * @param array<string,mixed>|null $row Raw row.
	 * @return array<string,mixed>|null
	 */
	private static function normalize( $row ): ?array {
		if ( ! is_array( $row ) || empty( $row['id'] ) ) {
			return null;
		}
		$cfg = array();
		if ( ! empty( $row['config'] ) ) {
			$decoded = json_decode( (string) $row['config'], true );
			$cfg     = is_array( $decoded ) ? $decoded : array();
		}
		$checklist = array();
		if ( ! empty( $row['checklist'] ) ) {
			$decoded = json_decode( (string) $row['checklist'], true );
			$checklist = is_array( $decoded ) ? $decoded : array();
		}
		$service = array(
			'id'                   => (int) $row['id'],
			'slug'                 => (string) $row['slug'],
			'category'             => (string) ( $row['category'] ?? '' ),
			'category_label'       => (string) ( $row['category_label'] ?? '' ),
			'name'                 => (string) $row['name'],
			'active'               => ! empty( $row['active'] ),
			'price_from'           => (int) $row['price_from'],
			'price_to'             => (int) $row['price_to'],
			'price_min'            => (int) $row['price_from'],
			'price_max'            => (int) $row['price_to'],
			'has_drug_step'        => ! empty( $row['has_drug_step'] ),
			'requires_rx'          => ! empty( $row['requires_rx'] ),
			'needs_explicit_nurse' => ! empty( $row['needs_explicit_nurse'] ),
			'manual_assign'        => ! empty( $row['manual_assign'] ),
			'checklist'            => $checklist,
			'checklist_draft'      => ! empty( $row['checklist_draft'] ),
			'sort'                 => (int) ( $row['sort'] ?? 0 ),
			'config'               => $cfg,
		);
		// The range is «base … base + every extra of the checklist»; the stored maximum is not used.
		$service['price_to']  = MNS_Pricing::service_max( $service );
		$service['price_max'] = $service['price_to'];
		return $service;
	}
}
