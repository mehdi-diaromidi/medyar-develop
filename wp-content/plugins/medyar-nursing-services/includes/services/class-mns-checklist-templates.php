<?php
/**
 * Built-in checklist templates (RUN-M / T-M.1). Read-only for admin.
 * Field sets marked «نیازمند تأیید تیم بالینی» are proposals, not clinical advice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Checklist_Templates {

	/**
	 * @return array<string,array{label:string,category_hint:string,note:string,steps:array}>
	 */
	public static function all(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array(
			'serum_therapy'     => array(
				'label'         => 'سرم‌تراپی',
				'category_hint' => 'inj_serum',
				'note'          => '',
				'steps'         => self::serum_steps(),
			),
			'injection'         => array(
				'label'         => 'تزریق عضلانی/زیرجلدی/وریدی',
				'category_hint' => 'inj_serum',
				'note'          => '',
				'steps'         => self::injection_steps(),
			),
			'wound_dressing'    => array(
				'label'         => 'پانسمان / زخم',
				'category_hint' => 'wound',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => self::simple_care_steps( 'وضعیت زخم', array( 'تمیز', 'ترشح دارد', 'قرمزی', 'سایر' ), 'نوع پانسمان' ),
			),
			'urinary_catheter'  => array(
				'label'         => 'سوند ادراری',
				'category_hint' => 'catheter',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => self::simple_care_steps( 'نوع مراقبت', array( 'تعویض کیسه', 'شستشو', 'تعویض سوند', 'سایر' ), 'مشاهده محل' ),
			),
			'tube_stoma'        => array(
				'label'         => 'لوله تغذیه / استوما',
				'category_hint' => 'tube_stoma',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => self::simple_care_steps( 'نوع مراقبت', array( 'شستشوی محل', 'تعویض کیسه/لوله', 'آموزش', 'سایر' ), 'وضعیت محل' ),
			),
			'vitals_monitoring' => array(
				'label'         => 'پایش علائم حیاتی',
				'category_hint' => 'vitals',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => self::vitals_steps(),
			),
			'post_discharge'    => array(
				'label'         => 'پس از ترخیص',
				'category_hint' => 'post_dis',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => self::generic_steps( 'ارزیابی پس از ترخیص' ),
			),
			'hourly_shift'      => array(
				'label'         => 'ساعتی / شیفتی',
				'category_hint' => 'hourly',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => self::generic_steps( 'مراقبت شیفت' ),
			),
			'respiratory'       => array(
				'label'         => 'تنفسی',
				'category_hint' => 'respiratory',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => self::simple_care_steps( 'مداخله', array( 'اکسیژن', 'آموزش تنفس', 'ساکشن', 'سایر' ), 'وضعیت تنفس' ),
			),
			'patient_education' => array(
				'label'         => 'آموزش بیمار',
				'category_hint' => 'education',
				'note'          => 'نیازمند تأیید تیم بالینی',
				'steps'         => array(
					array(
						'key'    => 's_edu',
						'title'  => 'آموزش',
						'hint'   => '',
						'needs'  => '',
						'fields' => array(
							array( 'key' => 'f_topic', 'type' => 'text', 'label' => 'موضوع آموزش', 'required' => true, 'max_len' => 200 ),
							array( 'key' => 'f_understood', 'type' => 'choice', 'label' => 'درک بیمار', 'required' => true, 'options' => array( 'تأیید کرد', 'نیاز به تکرار', 'همراه آموزش دید' ), 'normal' => 'تأیید کرد' ),
							array( 'key' => 'f_note', 'type' => 'note', 'label' => 'توضیح', 'required' => false, 'max_len' => 500 ),
						),
					),
				),
			),
			'generic'           => array(
				'label'         => 'عمومی',
				'category_hint' => 'other',
				'note'          => '',
				'steps'         => self::generic_steps( 'خدمت' ),
			),
		);
		return $cache;
	}

	/**
	 * @return array{label:string,category_hint:string,note:string,steps:array}|null
	 */
	public static function get( string $id ): ?array {
		$id   = sanitize_key( $id );
		$all  = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Default builtin id for a service category slug.
	 */
	public static function default_for_category( string $category ): string {
		$map = array(
			'inj_serum'   => 'serum_therapy',
			'wound'       => 'wound_dressing',
			'catheter'    => 'urinary_catheter',
			'tube_stoma'  => 'tube_stoma',
			'vitals'      => 'vitals_monitoring',
			'post_dis'    => 'post_discharge',
			'hourly'      => 'hourly_shift',
			'respiratory' => 'respiratory',
			'education'   => 'patient_education',
			'other'       => 'generic',
		);
		$category = sanitize_key( $category );
		return $map[ $category ] ?? 'generic';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function serum_steps(): array {
		return array(
			array(
				'key'    => 's_vitals',
				'title'  => 'علائم حیاتی',
				'hint'   => 'قبل از شروع سرم',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_bp_sys', 'type' => 'number', 'label' => 'فشار بالا', 'unit' => 'mmHg', 'required' => true, 'min' => 40, 'max' => 300, 'warn_min' => 90, 'warn_max' => 180 ),
					array( 'key' => 'f_bp_dia', 'type' => 'number', 'label' => 'فشار پایین', 'unit' => 'mmHg', 'required' => true, 'min' => 20, 'max' => 200, 'warn_min' => 50, 'warn_max' => 110 ),
					array( 'key' => 'f_pulse', 'type' => 'number', 'label' => 'نبض', 'unit' => 'در دقیقه', 'required' => true, 'min' => 10, 'max' => 250, 'warn_min' => 50, 'warn_max' => 110 ),
					array( 'key' => 'f_temp', 'type' => 'number', 'label' => 'دما (اختیاری)', 'unit' => '°C', 'required' => false, 'min' => 28, 'max' => 44, 'warn_min' => 35, 'warn_max' => 38.5 ),
				),
			),
			array(
				'key'    => 's_iv',
				'title'  => 'سرم و رگ‌گیری',
				'hint'   => 'محلول، حجم و محل رگ‌گیری',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_solution', 'type' => 'choice', 'label' => 'نوع محلول', 'required' => true, 'options' => array( 'نرمال سالین', 'دکستروز', 'رینگر', 'طبق نسخه' ), 'prefill' => 'serum_types' ),
					array( 'key' => 'f_volume', 'type' => 'number', 'label' => 'حجم', 'unit' => 'mL', 'required' => true, 'min' => 10, 'max' => 5000, 'warn_min' => 100, 'warn_max' => 2000 ),
					array( 'key' => 'f_iv_site', 'type' => 'choice', 'label' => 'محل رگ‌گیری', 'required' => true, 'options' => array( 'دست چپ', 'دست راست', 'پا', 'سایر' ) ),
				),
			),
			array(
				'key'         => 's_end',
				'title'       => 'پایان خدمت',
				'hint'        => 'واکنش و وضعیت رگ',
				'needs'       => 'ended',
				'locked_hint' => 'بعد از اتمام سرم باز می‌شود',
				'fields'      => array(
					array( 'key' => 'f_reaction', 'type' => 'choice', 'label' => 'واکنش حین سرم', 'required' => true, 'options' => array( 'ندارد', 'تب و لرز', 'خارش', 'سایر' ), 'normal' => 'ندارد' ),
					array( 'key' => 'f_vein_after', 'type' => 'choice', 'label' => 'وضعیت رگ', 'required' => true, 'options' => array( 'سالم', 'قرمزی', 'تورم' ), 'normal' => 'سالم' ),
				),
			),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function injection_steps(): array {
		return array(
			array(
				'key'    => 's_inj',
				'title'  => 'تزریق',
				'hint'   => 'نوع، محل و تعداد',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_inj_type', 'type' => 'choice', 'label' => 'نوع تزریق', 'required' => true, 'options' => array( 'عضلانی', 'وریدی', 'زیرجلدی' ) ),
					array( 'key' => 'f_inj_site', 'type' => 'choice', 'label' => 'محل تزریق', 'required' => true, 'options' => array( 'بازو', 'ران', 'سرین', 'شکم' ) ),
					array( 'key' => 'f_inj_count', 'type' => 'number', 'label' => 'تعداد', 'unit' => 'عدد', 'required' => true, 'min' => 1, 'max' => 20, 'warn_min' => 1, 'warn_max' => 4 ),
				),
			),
			array(
				'key'         => 's_end',
				'title'       => 'پایان خدمت',
				'hint'        => 'واکنش بیمار',
				'needs'       => 'ended',
				'locked_hint' => 'بعد از تزریق باز می‌شود',
				'fields'      => array(
					array( 'key' => 'f_allergy', 'type' => 'choice', 'label' => 'واکنش حساسیتی', 'required' => true, 'options' => array( 'ندارد', 'خارش و کهیر', 'تنگی نفس', 'سایر' ), 'normal' => 'ندارد' ),
				),
			),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function vitals_steps(): array {
		return array(
			array(
				'key'    => 's_vitals',
				'title'  => 'علائم حیاتی',
				'hint'   => '',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_bp_sys', 'type' => 'number', 'label' => 'فشار بالا', 'unit' => 'mmHg', 'required' => true, 'min' => 40, 'max' => 300, 'warn_min' => 90, 'warn_max' => 180 ),
					array( 'key' => 'f_bp_dia', 'type' => 'number', 'label' => 'فشار پایین', 'unit' => 'mmHg', 'required' => true, 'min' => 20, 'max' => 200, 'warn_min' => 50, 'warn_max' => 110 ),
					array( 'key' => 'f_pulse', 'type' => 'number', 'label' => 'نبض', 'unit' => 'در دقیقه', 'required' => true, 'min' => 10, 'max' => 250, 'warn_min' => 50, 'warn_max' => 110 ),
					array( 'key' => 'f_spo2', 'type' => 'number', 'label' => 'اشباع اکسیژن', 'unit' => '%', 'required' => false, 'min' => 50, 'max' => 100, 'warn_min' => 92, 'warn_max' => 100 ),
					array( 'key' => 'f_temp', 'type' => 'number', 'label' => 'دما', 'unit' => '°C', 'required' => false, 'min' => 28, 'max' => 44, 'warn_min' => 35, 'warn_max' => 38.5 ),
				),
			),
		);
	}

	/**
	 * @param array<int,string> $choice_opts Options.
	 * @return array<int,array<string,mixed>>
	 */
	private static function simple_care_steps( string $choice_label, array $choice_opts, string $observe_label ): array {
		return array(
			array(
				'key'    => 's_id',
				'title'  => 'هویت و آمادگی',
				'hint'   => '',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_id_ok', 'type' => 'check', 'label' => 'هویت بیمار تأیید شد', 'required' => true ),
					array( 'key' => 'f_consent', 'type' => 'check', 'label' => 'رضایت / آمادگی محل', 'required' => true ),
				),
			),
			array(
				'key'    => 's_care',
				'title'  => 'انجام خدمت',
				'hint'   => '',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_kind', 'type' => 'choice', 'label' => $choice_label, 'required' => true, 'options' => $choice_opts ),
					array( 'key' => 'f_obs', 'type' => 'text', 'label' => $observe_label, 'required' => false, 'max_len' => 200 ),
				),
			),
			array(
				'key'         => 's_end',
				'title'       => 'پایان خدمت',
				'hint'        => '',
				'needs'       => 'ended',
				'locked_hint' => 'بعد از پایان خدمت باز می‌شود',
				'fields'      => array(
					array( 'key' => 'f_edu', 'type' => 'check', 'label' => 'آموزش لازم داده شد', 'required' => false ),
					array( 'key' => 'f_note', 'type' => 'note', 'label' => 'یادداشت', 'required' => false, 'max_len' => 500 ),
				),
			),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function generic_steps( string $title ): array {
		return array(
			array(
				'key'    => 's_id',
				'title'  => 'هویت بیمار',
				'hint'   => '',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_id_ok', 'type' => 'check', 'label' => 'هویت بیمار تأیید شد', 'required' => true ),
				),
			),
			array(
				'key'    => 's_do',
				'title'  => 'انجام ' . $title,
				'hint'   => '',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_done', 'type' => 'check', 'label' => 'خدمت طبق دستور انجام شد', 'required' => true ),
					array( 'key' => 'f_obs', 'type' => 'note', 'label' => 'مشاهدات', 'required' => false, 'max_len' => 500 ),
				),
			),
			array(
				'key'         => 's_end',
				'title'       => 'آموزش و جمع‌آوری',
				'hint'        => '',
				'needs'       => 'ended',
				'locked_hint' => 'بعد از پایان خدمت باز می‌شود',
				'fields'      => array(
					array( 'key' => 'f_edu', 'type' => 'check', 'label' => 'آموزش داده شد', 'required' => false ),
					array( 'key' => 'f_waste', 'type' => 'check', 'label' => 'جمع‌آوری پسماند انجام شد', 'required' => false ),
				),
			),
		);
	}
}
