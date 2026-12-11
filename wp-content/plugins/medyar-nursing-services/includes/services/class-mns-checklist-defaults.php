<?php
/**
 * Default nurse checklists written in code: one base per category + what each service adds.
 *
 * They use the same building blocks the admin builder offers (section, tick, choice, multi, number, text, note,
 * blood pressure, vitals, pain scale, photo, guide), so an admin who opens a service sees exactly these
 * blocks and can change them. Once an admin saves a checklist, that saved version wins (MNS_Checklist::resolve);
 * «بازگشت به پیش‌فرض» clears it and this default applies again.
 *
 * Clinical content is a practical proposal for home-care nurses, to be reviewed by the clinical team.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Checklist_Defaults {

	/* ------------------------------------------------------------ blocks */

	private static function sec( string $key, string $title, array $fields, string $hint = '', bool $after_end = false ): array {
		return array(
			'key'         => 's_' . $key,
			'title'       => $title,
			'hint'        => $hint,
			'needs'       => $after_end ? 'ended' : '',
			'locked_hint' => $after_end ? 'بعد از پایان خدمت باز می‌شود' : '',
			'fields'      => array_values( array_filter( $fields ) ),
		);
	}

	private static function chk( string $key, string $label, bool $req = true ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'check', 'label' => $label, 'help' => '', 'required' => $req );
	}

	private static function choice( string $key, string $label, array $opts, ?string $normal = null, bool $req = true ): array {
		$f = array( 'key' => 'f_' . $key, 'type' => 'choice', 'label' => $label, 'help' => '', 'required' => $req, 'options' => $opts );
		if ( null !== $normal ) {
			$f['normal'] = $normal;
		}
		return $f;
	}

	private static function multi( string $key, string $label, array $opts, bool $req = false ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'multi', 'label' => $label, 'help' => '', 'required' => $req, 'options' => $opts );
	}

	/**
	 * @param float|int|null $min  Hard min.
	 * @param float|int|null $max  Hard max.
	 * @param float|int|null $wmin Normal from.
	 * @param float|int|null $wmax Normal to.
	 */
	private static function num( string $key, string $label, string $unit, $min, $max, $wmin = null, $wmax = null, bool $req = true ): array {
		return array(
			'key'      => 'f_' . $key,
			'type'     => 'number',
			'label'    => $label,
			'help'     => '',
			'required' => $req,
			'unit'     => $unit,
			'min'      => $min,
			'max'      => $max,
			'warn_min' => $wmin,
			'warn_max' => $wmax,
		);
	}

	private static function text( string $key, string $label, bool $req = false ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'text', 'label' => $label, 'help' => '', 'required' => $req, 'max_len' => 200 );
	}

	private static function note( string $key, string $label, bool $req = false ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'note', 'label' => $label, 'help' => '', 'required' => $req, 'max_len' => 1000 );
	}

	private static function bp( string $key = 'bp', string $label = 'فشار خون', bool $req = true ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'bp', 'label' => $label, 'help' => '', 'required' => $req );
	}

	/**
	 * @param string[] $parts bp, pulse, temp, rr, spo2, sugar.
	 */
	private static function vitals( string $key, array $parts, string $label = 'علائم حیاتی', bool $req = true ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'vitals', 'label' => $label, 'help' => '', 'required' => $req, 'parts' => $parts );
	}

	private static function pain( string $key = 'pain', string $label = 'شدت درد بیمار', bool $req = false ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'pain', 'label' => $label, 'help' => '۰ یعنی بدون درد، ۱۰ یعنی بیشترین درد', 'required' => $req );
	}

	private static function photo( string $key, string $label, int $max = 2, bool $req = false ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'photo', 'label' => $label, 'help' => 'فقط از محل خدمت، بدون چهره‌ی بیمار', 'required' => $req, 'max_count' => $max );
	}

	/** Something done beyond the normal visit, with its unit price (toman) and the highest count. */
	private static function extra( string $key, string $label, int $price, int $max = 1 ): array {
		return array( 'key' => 'f_x_' . $key, 'type' => 'extra', 'label' => $label, 'help' => '', 'required' => false, 'price' => $price, 'max_qty' => $max );
	}

	/**
	 * «خدمات اضافه» of a category: proposals the admin can change per service in the checklist builder.
	 * Consumables are not here: the nurse types them on the checklist with their amount.
	 */
	private static function extras_section( string $cat, string $slug ): array {
		$list = array();
		switch ( $cat ) {
			case 'inj_serum':
			case 'serum':
			case 'injection':
				$list[] = self::extra( 'more_drug', 'تزریق داروی اضافه در همان مراجعه', 80000, 2 );
				if ( 0 === strpos( $slug, 'iv_' ) ) {
					$list[] = self::extra( 'hard_vein', 'رگ‌گیری دشوار (بیش از دو تلاش)', 100000 );
				}
				if ( 'iv_infusion' === $slug ) {
					$list[] = self::extra( 'more_serum', 'وصل کردن سرم اضافه', 150000, 2 );
				}
				break;
			case 'wound':
				$list[] = self::extra( 'more_wound', 'پانسمان زخم اضافه', 150000, 3 );
				$list[] = self::extra( 'large_wound', 'زخم وسیع یا عمیق', 200000 );
				$list[] = self::extra( 'suture', 'کشیدن بخیه در همان مراجعه', 120000 );
				break;
			case 'catheter':
				$list[] = self::extra( 'wash', 'شستشوی سوند یا مثانه', 150000 );
				$list[] = self::extra( 'bag', 'تعویض کیسه‌ی ادرار', 60000, 2 );
				$list[] = self::extra( 'hard', 'سوندگذاری دشوار', 200000 );
				break;
			case 'tube_stoma':
				$list[] = self::extra( 'wash', 'شستشوی لوله', 100000 );
				$list[] = self::extra( 'bag', 'تعویض کیسه یا پایه‌ی اضافه', 90000, 2 );
				$list[] = self::extra( 'dress', 'پانسمان پوست اطراف', 120000 );
				break;
			case 'vitals':
				$list[] = self::extra( 'sugar', 'اندازه‌گیری قند خون اضافه', 50000, 2 );
				$list[] = self::extra( 'report', 'پیگیری تلفنی با پزشک معالج', 100000 );
				break;
			case 'post_dis':
				$list[] = self::extra( 'injection', 'تزریق در همان مراجعه', 90000, 3 );
				$list[] = self::extra( 'dressing', 'پانسمان در همان مراجعه', 150000, 2 );
				$list[] = self::extra( 'meds', 'تنظیم و آموزش برنامه‌ی داروها', 120000 );
				break;
			case 'hourly':
				$list[] = self::extra( 'hour', 'ساعت اضافه بر شیفت (هر ساعت)', 180000, 4 );
				$list[] = self::extra( 'bath', 'استحمام یا شستشوی بیمار در تخت', 200000 );
				$list[] = self::extra( 'move', 'جابه‌جایی و تغییر وضعیت بیمار سنگین', 120000 );
				break;
			case 'respiratory':
				$list[] = self::extra( 'suction', 'ساکشن اضافه', 90000, 3 );
				$list[] = self::extra( 'neb', 'نوبت نبولایزر اضافه', 80000, 3 );
				$list[] = self::extra( 'device', 'آموزش کار با دستگاه اکسیژن', 120000 );
				break;
			case 'education':
				$list[] = self::extra( 'session', 'ادامه‌ی آموزش (هر ۳۰ دقیقه)', 150000, 3 );
				break;
		}
		// Common to every service.
		if ( 'hourly' !== $cat ) {
			$list[] = self::extra( 'time', 'حضور اضافه بر زمان معمول (هر ۳۰ دقیقه)', 100000, 2 );
		}
		if ( 'vitals' !== $cat ) {
			$list[] = self::extra( 'vitals', 'کنترل علائم حیاتی، جدا از خود خدمت', 60000 );
		}
		if ( 'education' !== $cat ) {
			$list[] = self::extra( 'teach', 'آموزش تکمیلی به بیمار یا همراه', 80000 );
		}
		return self::sec( 'extras', 'خدمات اضافه', $list, 'فقط اگر انجام شد' );
	}

	private static function guide( string $key, string $text, string $tone = 'info' ): array {
		return array( 'key' => 'f_' . $key, 'type' => 'guide', 'label' => $text, 'help' => '', 'required' => false, 'tone' => $tone );
	}

	/* --------------------------------------------------- shared sections */

	private static function start( array $extra = array() ): array {
		return self::sec(
			'start',
			'شروع و آمادگی',
			array_merge(
				array(
					self::guide( 'hygiene', 'پیش از هر کاری دست‌ها را بشویید یا ضدعفونی کنید و دستکش بپوشید.' ),
					self::chk( 'id_ok', 'هویت بیمار با نام و نام خانوادگی تأیید شد' ),
					self::chk( 'consent', 'روند کار برای بیمار یا همراه توضیح داده شد و رضایت گرفته شد' ),
				),
				$extra
			),
			'هویت، رضایت و بهداشت'
		);
	}

	private static function finish( array $extra = array() ): array {
		return self::sec(
			'end',
			'پایان خدمت',
			array_merge(
				$extra,
				array(
					self::chk( 'edu', 'نکات مراقبتی به بیمار یا همراه آموزش داده شد', false ),
					self::chk( 'waste', 'پسماند و وسایل تیز در محفظه‌ی ایمن جمع‌آوری شد' ),
					self::note( 'obs', 'مشاهدات و توضیحات' ),
				)
			),
			'واکنش بیمار، آموزش و جمع‌آوری',
			true
		);
	}

	private static function reaction(): array {
		return self::choice( 'reaction', 'واکنش بیمار حین یا بعد از خدمت', array( 'ندارد', 'تهوع یا سرگیجه', 'خارش یا کهیر', 'تنگی نفس', 'سایر' ), 'ندارد' );
	}

	private static function edu_topics( array $topics ): array {
		return array(
			self::start(),
			self::sec(
				'teach',
				'آموزش',
				array(
					self::multi( 'topics', 'موضوعاتی که آموزش داده شد', $topics, true ),
					self::choice( 'understood', 'درک بیمار یا همراه', array( 'کامل یاد گرفت', 'نیاز به تکرار دارد', 'همراه آموزش دید' ), 'کامل یاد گرفت' ),
					self::chk( 'teachback', 'بیمار یا همراه کار را یک بار جلوی پرستار انجام داد' ),
				),
				'محتوا و میزان یادگیری'
			),
			self::finish(),
		);
	}

	/* ------------------------------------------------------- categories */

	/**
	 * Steps for a service (category base + the service's own items).
	 *
	 * @param array<string,mixed> $service Service row.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_service( array $service ): array {
		$slug = (string) ( $service['slug'] ?? '' );
		$cat  = (string) ( $service['category'] ?? '' );
		$map  = array(
			'inj_serum'   => 'inj_serum',
			'wound'       => 'wound',
			'catheter'    => 'catheter',
			'tube_stoma'  => 'tube_stoma',
			'vitals'      => 'vitals',
			'post_dis'    => 'post_dis',
			'hourly'      => 'hourly',
			'respiratory' => 'respiratory',
			'education'   => 'education',
			'other'       => 'other',
			'serum'       => 'inj_serum',
			'injection'   => 'inj_serum',
		);
		$fn = $map[ $cat ] ?? 'other';
		$fn    = "cat_" . $fn;
		$steps = self::$fn( $slug );
		$extra = self::extras_section( $map[ $cat ] ?? 'other', $slug );
		// Right before «پایان خدمت» when there is one.
		$at = count( $steps );
		foreach ( $steps as $i => $step ) {
			if ( 's_end' === $step['key'] ) {
				$at = $i;
			}
		}
		array_splice( $steps, $at, 0, array( $extra ) );
		return $steps;
	}

	private static function cat_inj_serum( string $slug ): array {
		$prep = array(
			self::guide( 'rx', 'دارو را فقط با نسخه‌ی معتبر پزشک تزریق کنید؛ نام دارو، دوز، راه و زمان را با نسخه تطبیق دهید.', 'warn' ),
			self::chk( 'rx_match', 'دارو، دوز و زمان با نسخه تطبیق داده شد' ),
			self::chk( 'allergy_asked', 'سابقه‌ی حساسیت دارویی از بیمار پرسیده شد' ),
			self::chk( 'expiry', 'تاریخ انقضا و ظاهر دارو بررسی شد' ),
		);
		$do = array( self::text( 'drug', 'نام دارو', true ) );
		$end = array( self::reaction() );
		$before = null;
		switch ( $slug ) {
			case 'im_injection':
				$do[] = self::choice( 'site', 'محل تزریق', array( 'عضله‌ی بازو (دلتوئید)', 'ران', 'سرین (ونتروگلوتئال)' ) );
				$end[] = self::choice( 'site_after', 'وضعیت محل تزریق', array( 'سالم', 'قرمزی', 'تورم', 'خونریزی' ), 'سالم' );
				break;
			case 'sc_injection':
				$do[] = self::choice( 'site', 'محل تزریق', array( 'شکم', 'پشت بازو', 'ران' ) );
				$do[] = self::chk( 'rotate', 'محل تزریق نسبت به نوبت قبل چرخانده شد', false );
				$end[] = self::choice( 'site_after', 'وضعیت محل تزریق', array( 'سالم', 'قرمزی', 'کبودی' ), 'سالم' );
				break;
			case 'iv_injection':
				$before = self::vitals( 'vitals_before', array( 'bp', 'pulse' ), 'علائم حیاتی پیش از تزریق' );
				$do[]   = self::choice( 'vein', 'محل رگ', array( 'پشت دست', 'ساعد', 'چین آرنج', 'سایر' ) );
				$do[]   = self::chk( 'slow', 'دارو با سرعت مناسب و آهسته تزریق شد' );
				$end[]  = self::choice( 'vein_after', 'وضعیت رگ', array( 'سالم', 'قرمزی', 'تورم', 'دردناک' ), 'سالم' );
				break;
			case 'iv_infusion':
				$before = self::vitals( 'vitals_before', array( 'bp', 'pulse', 'temp' ), 'علائم حیاتی پیش از شروع سرم' );
				$do     = array(
					self::text( 'drug', 'نوع سرم و داروی افزوده', true ),
					self::num( 'volume', 'حجم سرم', 'mL', 50, 3000, 100, 1500 ),
					self::num( 'rate', 'سرعت', 'قطره در دقیقه', 5, 120, 10, 60 ),
					self::choice( 'vein', 'محل رگ‌گیری', array( 'پشت دست', 'ساعد', 'چین آرنج', 'سایر' ) ),
					self::chk( 'fixed', 'آنژیوکت ثابت شد و محل پانسمان شد' ),
				);
				$end[] = self::vitals( 'vitals_after', array( 'bp', 'pulse' ), 'علائم حیاتی بعد از سرم', false );
				$end[] = self::choice( 'vein_after', 'وضعیت رگ', array( 'سالم', 'قرمزی', 'تورم', 'نشت مایع' ), 'سالم' );
				break;
			case 'iv_cannula':
				$prep = array( self::chk( 'allergy_asked', 'سابقه‌ی حساسیت به چسب یا لاتکس پرسیده شد' ) );
				$do   = array(
					self::choice( 'action', 'کار انجام‌شده', array( 'رگ‌گیری جدید', 'تعویض آنژیوکت', 'خارج کردن آنژیوکت' ) ),
					self::choice( 'gauge', 'سایز آنژیوکت', array( '۱۸', '۲۰', '۲۲', '۲۴' ), null, false ),
					self::choice( 'vein', 'محل', array( 'پشت دست', 'ساعد', 'چین آرنج', 'سایر' ) ),
					self::num( 'tries', 'تعداد تلاش برای رگ‌گیری', 'بار', 1, 6, 1, 2, false ),
				);
				$end = array( self::choice( 'site_after', 'وضعیت محل', array( 'سالم', 'قرمزی', 'تورم', 'خونریزی' ), 'سالم' ) );
				break;
		}
		$steps = array( self::start( $prep ) );
		if ( $before ) {
			$steps[] = self::sec( 'before', 'پیش از تزریق', array( $before ), 'ارزیابی پایه' );
		}
		$steps[] = self::sec( 'do', 'انجام خدمت', $do, 'دارو، محل و روش' );
		$steps[] = self::finish( $end );
		return $steps;
	}

	private static function cat_wound( string $slug ): array {
		if ( 'wound_edu' === $slug ) {
			return self::edu_topics( array( 'شستشوی دست پیش از پانسمان', 'روش تعویض پانسمان', 'نشانه‌های عفونت زخم', 'تغذیه‌ی مناسب برای ترمیم', 'زمان مراجعه به پزشک' ) );
		}
		$assess = array(
			self::choice( 'state', 'وضعیت کلی زخم', array( 'تمیز و در حال ترمیم', 'ترشح دارد', 'مشکوک به عفونت', 'بافت مرده دارد' ), 'تمیز و در حال ترمیم' ),
			self::multi( 'signs', 'نشانه‌های اطراف زخم', array( 'قرمزی', 'تورم', 'گرمی', 'بوی بد', 'ترشح چرکی' ) ),
			self::pain(),
			self::photo( 'photo_before', 'عکس زخم پیش از پانسمان' ),
		);
		$care = array(
			self::chk( 'clean', 'زخم با سرم شستشو و اصول استریل رعایت شد' ),
			self::choice( 'dressing', 'نوع پانسمان', array( 'گاز ساده', 'هیدروکلوئید', 'فوم', 'آلژینات', 'نقره', 'سایر' ) ),
		);
		switch ( $slug ) {
			case 'wound_pressure':
				array_unshift( $assess, self::choice( 'stage', 'درجه‌ی زخم بستر', array( 'درجه ۱', 'درجه ۲', 'درجه ۳', 'درجه ۴', 'قابل تعیین نیست' ) ) );
				$assess[] = self::text( 'location', 'محل زخم (مثلاً خاجی، پاشنه)', true );
				$care[]   = self::chk( 'reposition', 'تغییر وضعیت هر ۲ ساعت به همراه آموزش داده شد' );
				break;
			case 'wound_diabetic':
				array_unshift( $assess, self::vitals( 'sugar', array( 'sugar' ), 'قند خون', false ) );
				$care[] = self::chk( 'foot_check', 'هر دو پا از نظر زخم یا ترک جدید بررسی شد' );
				$care[] = self::chk( 'offload', 'درباره‌ی کفش مناسب و فشار نیاوردن روی زخم توضیح داده شد', false );
				break;
			case 'wound_surg_dress':
				$assess[] = self::choice( 'suture', 'وضعیت بخیه‌ها', array( 'بسته و سالم', 'بازشدگی جزئی', 'بازشدگی' ), 'بسته و سالم' );
				break;
			case 'suture_removal':
				$assess = array(
					self::guide( 'order', 'کشیدن بخیه فقط با دستور یا تأیید پزشک انجام شود.', 'warn' ),
					self::chk( 'doctor_ok', 'دستور یا تأیید پزشک دیده شد' ),
					self::choice( 'healed', 'وضعیت جوش‌خوردن زخم', array( 'کامل جوش خورده', 'نیمه', 'باز' ), 'کامل جوش خورده' ),
				);
				$care = array(
					self::num( 'count', 'تعداد بخیه یا منگنه‌ی کشیده‌شده', 'عدد', 1, 80 ),
					self::chk( 'steri', 'در صورت نیاز چسب بخیه (استری‌استریپ) زده شد', false ),
				);
				break;
		}
		return array(
			self::start(),
			self::sec( 'assess', 'ارزیابی زخم', $assess, 'وضعیت پیش از پانسمان' ),
			self::sec( 'care', 'انجام پانسمان', $care, 'شستشو و نوع پانسمان' ),
			self::finish( array( self::photo( 'photo_after', 'عکس پس از پانسمان', 1 ), self::text( 'next', 'زمان پیشنهادی پانسمان بعدی' ) ) ),
		);
	}

	private static function cat_catheter( string $slug ): array {
		if ( 'foley_care_edu' === $slug ) {
			return self::edu_topics( array( 'شستشوی محل ورود سوند', 'نگه داشتن کیسه پایین‌تر از مثانه', 'تخلیه‌ی کیسه', 'نوشیدن مایعات کافی', 'نشانه‌های عفونت ادراری' ) );
		}
		$care = array(
			self::choice( 'color', 'رنگ ادرار', array( 'زرد شفاف', 'کدر', 'خونی', 'تیره' ), 'زرد شفاف' ),
			self::num( 'volume', 'حجم ادرار تخلیه‌شده', 'mL', 0, 4000, 200, 2500, false ),
			self::chk( 'below', 'کیسه پایین‌تر از سطح مثانه و بدون پیچ‌خوردگی ثابت شد' ),
		);
		if ( 'foley_manage' === $slug ) {
			array_unshift(
				$care,
				self::guide( 'order', 'گذاشتن و تعویض سوند فقط طبق دستور پزشک و با رعایت کامل اصول استریل.', 'warn' ),
				self::choice( 'action', 'کار انجام‌شده', array( 'گذاشتن سوند', 'تعویض سوند', 'خارج کردن سوند' ) ),
				self::choice( 'size', 'سایز سوند', array( '۱۲ Fr', '۱۴ Fr', '۱۶ Fr', '۱۸ Fr' ), null, false ),
				self::num( 'balloon', 'حجم آب بالون', 'mL', 3, 30, 5, 15, false )
			);
			$care[] = self::text( 'next', 'تاریخ پیشنهادی تعویض بعدی' );
		} elseif ( 'urine_bag' === $slug ) {
			array_unshift( $care, self::chk( 'closed', 'کیسه بدون باز شدن سیستم بسته تعویض شد' ) );
		}
		return array(
			self::start(),
			self::sec( 'care', 'انجام خدمت', $care, 'سوند، کیسه و ادرار' ),
			self::finish( array( self::choice( 'site', 'وضعیت محل ورود سوند', array( 'سالم', 'قرمزی', 'ترشح', 'نشت ادرار' ), 'سالم' ) ) ),
		);
	}

	private static function cat_tube_stoma( string $slug ): array {
		if ( 'tube_feed_edu' === $slug ) {
			return self::edu_topics( array( 'بالا نگه داشتن سر هنگام تغذیه', 'بررسی محل لوله پیش از تغذیه', 'شستشوی لوله با آب', 'دادن دارو از راه لوله', 'نشانه‌های عدم تحمل غذا' ) );
		}
		$care = array();
		switch ( $slug ) {
			case 'ng_tube_care':
				$care = array(
					self::num( 'mark', 'عدد علامت لوله در محل بینی', 'cm', 20, 90 ),
					self::chk( 'position', 'محل لوله پیش از استفاده بررسی شد' ),
					self::chk( 'flush', 'لوله با آب شستشو شد' ),
					self::choice( 'nose', 'وضعیت پوست بینی', array( 'سالم', 'قرمزی', 'زخم فشاری' ), 'سالم' ),
				);
				break;
			case 'peg_site_care':
				$care = array(
					self::choice( 'site', 'وضعیت محل PEG', array( 'سالم', 'قرمزی', 'ترشح', 'نشت' ), 'سالم' ),
					self::chk( 'clean', 'محل با آب و صابون ملایم شستشو و خشک شد' ),
					self::chk( 'rotate', 'لوله با احتیاط چرخانده شد (طبق دستور)', false ),
					self::photo( 'photo', 'عکس محل', 1 ),
				);
				break;
			case 'stoma_care':
				$care = array(
					self::choice( 'color', 'رنگ استوما', array( 'صورتی و مرطوب', 'رنگ‌پریده', 'تیره یا کبود' ), 'صورتی و مرطوب' ),
					self::choice( 'skin', 'پوست اطراف استوما', array( 'سالم', 'قرمزی', 'زخم', 'نشت' ), 'سالم' ),
					self::chk( 'bag', 'کیسه با اندازه‌ی مناسب برش و تعویض شد' ),
					self::photo( 'photo', 'عکس استوما', 1 ),
				);
				break;
		}
		return array(
			self::start(),
			self::sec( 'care', 'انجام خدمت', $care, 'لوله، محل و پوست' ),
			self::finish(),
		);
	}

	private static function cat_vitals( string $slug ): array {
		$measure = array();
		switch ( $slug ) {
			case 'bp_check':
				$measure = array(
					self::chk( 'rest', 'بیمار ۵ دقیقه پیش از اندازه‌گیری استراحت کرد' ),
					self::bp(),
					self::choice( 'arm', 'دست', array( 'چپ', 'راست' ) ),
					self::choice( 'posture', 'وضعیت بیمار', array( 'نشسته', 'خوابیده', 'ایستاده' ), 'نشسته' ),
				);
				break;
			case 'bg_check':
				$measure = array(
					self::num( 'sugar', 'قند خون', 'mg/dL', 20, 600, 70, 180 ),
					self::choice( 'fasting', 'زمان اندازه‌گیری', array( 'ناشتا', 'دو ساعت بعد از غذا', 'تصادفی' ) ),
				);
				break;
			case 'pulse_rr_temp':
				$measure = array( self::vitals( 'vitals', array( 'pulse', 'rr', 'temp' ) ) );
				break;
			case 'spo2_check':
				$measure = array(
					self::num( 'spo2', 'اشباع اکسیژن', '%', 50, 100, 94, 100 ),
					self::choice( 'o2', 'شرایط اندازه‌گیری', array( 'هوای اتاق', 'با اکسیژن' ), 'هوای اتاق' ),
				);
				break;
			default:
				$measure = array( self::vitals( 'vitals', array( 'bp', 'pulse', 'temp', 'rr', 'spo2' ) ) );
				if ( 'vitals_report' === $slug ) {
					$measure[] = self::chk( 'reported', 'نتیجه به پزشک معالج گزارش شد' );
					$measure[] = self::text( 'doctor', 'نام پزشک یا راه گزارش' );
				}
		}
		return array(
			self::start(),
			self::sec( 'measure', 'اندازه‌گیری', $measure, 'عددها را دقیق وارد کنید' ),
			self::finish(),
		);
	}

	private static function cat_post_dis( string $slug ): array {
		if ( 'home_care_edu' === $slug ) {
			return self::edu_topics( array( 'مصرف درست داروها', 'مراقبت از محل جراحی', 'تغذیه', 'تحرک و پیشگیری از لخته', 'نشانه‌های خطر و زمان مراجعه' ) );
		}
		$assess = array( self::vitals( 'vitals', array( 'bp', 'pulse', 'temp', 'spo2' ) ), self::pain() );
		$care   = array();
		switch ( $slug ) {
			case 'post_dis_assess':
				$care = array(
					self::multi( 'needs', 'نیازهای پرستاری شناسایی‌شده', array( 'پانسمان', 'دارو', 'تغذیه', 'تحرک', 'بهداشت فردی', 'تجهیزات پزشکی' ), true ),
					self::note( 'plan', 'برنامه‌ی مراقبتی پیشنهادی', true ),
				);
				break;
			case 'post_dis_plan':
				$care = array(
					self::chk( 'orders', 'دستورات پزشک در خلاصه‌ی ترخیص بررسی و اجرا شد' ),
					self::note( 'done', 'کارهای انجام‌شده', true ),
				);
				break;
			case 'med_assist':
				$care = array(
					self::chk( 'list', 'فهرست داروها با نسخه تطبیق داده شد' ),
					self::multi( 'issues', 'مشکلات مصرف دارو', array( 'فراموشی دوز', 'دوز اشتباه', 'داروی تکراری', 'عارضه‌ی دارویی', 'مشکلی نبود' ) ),
					self::chk( 'box', 'جعبه‌ی داروی هفتگی چیده یا توضیح داده شد', false ),
				);
				break;
			case 'surgery_drain':
				$care = array(
					self::choice( 'wound', 'وضعیت محل جراحی', array( 'سالم', 'قرمزی', 'ترشح', 'بازشدگی' ), 'سالم' ),
					self::num( 'drain', 'ترشح درن از آخرین تخلیه', 'mL', 0, 2000, 0, 300, false ),
					self::choice( 'drain_color', 'رنگ ترشح درن', array( 'شفاف', 'سروزی', 'خونابه', 'خونی', 'چرکی' ), null, false ),
					self::photo( 'photo', 'عکس محل جراحی', 2 ),
				);
				break;
		}
		return array(
			self::start(),
			self::sec( 'assess', 'ارزیابی بیمار', $assess, 'علائم حیاتی و درد' ),
			self::sec( 'care', 'مراقبت', $care ),
			self::finish(),
		);
	}

	private static function cat_hourly( string $slug ): array {
		$tasks = array( 'کمک به تغذیه', 'بهداشت فردی و حمام', 'تغییر وضعیت در تخت', 'دادن داروهای خوراکی', 'کمک به راه رفتن', 'همراهی و پایش' );
		$care  = array(
			self::num( 'hours', 'ساعت حضور', 'ساعت', 1, 24 ),
			self::multi( 'tasks', 'کارهای انجام‌شده', $tasks, true ),
			self::vitals( 'vitals', array( 'bp', 'pulse', 'temp' ), 'علائم حیاتی شیفت', false ),
		);
		switch ( $slug ) {
			case 'hourly_elder':
				$care[] = self::chk( 'fall', 'محیط از نظر خطر زمین‌خوردن بررسی شد' );
				break;
			case 'hourly_bed':
				$care[] = self::chk( 'turn', 'بیمار حداقل هر ۲ ساعت جابه‌جا شد' );
				$care[] = self::choice( 'skin', 'پوست نواحی تحت فشار', array( 'سالم', 'قرمزی', 'زخم جدید' ), 'سالم' );
				break;
			case 'hourly_stroke':
				$care[] = self::chk( 'swallow', 'پیش از غذا دادن، بلع بیمار بررسی شد' );
				$care[] = self::chk( 'limb', 'اندام مبتلا در وضعیت درست قرار گرفت' );
				break;
		}
		return array(
			self::start(),
			self::sec( 'shift', 'گزارش شیفت', $care, 'مدت حضور و کارهای انجام‌شده' ),
			self::sec( 'handover', 'تحویل شیفت', array( self::note( 'handover', 'نکته‌های تحویل به همراه یا شیفت بعد', true ) ), '', true ),
		);
	}

	private static function cat_respiratory( string $slug ): array {
		$base = array( self::vitals( 'vitals_before', array( 'pulse', 'rr', 'spo2' ), 'پیش از شروع' ) );
		$care = array();
		switch ( $slug ) {
			case 'o2_therapy':
				$care = array(
					self::guide( 'fire', 'سیگار و شعله را از محل اکسیژن دور نگه دارید.', 'warn' ),
					self::choice( 'device', 'وسیله‌ی اکسیژن', array( 'کانولای بینی', 'ماسک ساده', 'ماسک ذخیره‌دار' ) ),
					self::num( 'flow', 'جریان اکسیژن', 'لیتر در دقیقه', 1, 15, 1, 6 ),
				);
				break;
			case 'nebulizer':
				$care = array(
					self::text( 'drug', 'داروی نبولایزر', true ),
					self::num( 'minutes', 'مدت', 'دقیقه', 3, 40, 5, 20, false ),
				);
				break;
			case 'suction':
				$care = array(
					self::guide( 'limit', 'هر بار ساکشن کمتر از ۱۵ ثانیه؛ پیش و پس از آن اکسیژن کافی برسانید.', 'warn' ),
					self::choice( 'amount', 'مقدار ترشحات', array( 'کم', 'متوسط', 'زیاد' ) ),
					self::choice( 'color', 'رنگ ترشحات', array( 'شفاف', 'سفید', 'زرد', 'سبز', 'خونی' ) ),
				);
				break;
			case 'tracheostomy':
				$care = array(
					self::guide( 'skill', 'این خدمت فقط توسط پرستار دارای صلاحیت مراقبت از تراکئوستومی انجام شود.', 'warn' ),
					self::chk( 'inner', 'کانولای داخلی تمیز یا تعویض شد' ),
					self::choice( 'site', 'وضعیت پوست اطراف', array( 'سالم', 'قرمزی', 'ترشح', 'زخم' ), 'سالم' ),
					self::chk( 'ties', 'بند تراکئوستومی بررسی و در صورت نیاز تعویض شد' ),
				);
				break;
		}
		return array(
			self::start(),
			self::sec( 'before', 'ارزیابی تنفسی', $base ),
			self::sec( 'care', 'انجام خدمت', $care ),
			self::finish( array( self::vitals( 'vitals_after', array( 'rr', 'spo2' ), 'پس از خدمت', false ) ) ),
		);
	}

	private static function cat_education( string $slug ): array {
		$topics = array(
			'edu_bp_bg'          => array( 'کار با دستگاه فشار خون', 'کار با دستگاه قند خون', 'ثبت عددها در دفترچه', 'محدوده‌ی طبیعی عددها' ),
			'edu_sc_inject'      => array( 'آماده‌سازی قلم یا سرنگ انسولین', 'محل‌های تزریق و چرخش آن‌ها', 'روش تزریق', 'نگهداری انسولین', 'علائم افت قند' ),
			'edu_pressure_ulcer' => array( 'تغییر وضعیت منظم', 'مراقبت از پوست', 'تشک مواج و بالش', 'تغذیه و مایعات', 'نشانه‌های اولیه‌ی زخم' ),
			'edu_safe_transfer'  => array( 'جابه‌جایی از تخت به صندلی', 'استفاده از وسایل کمکی', 'وضعیت درست بدن مراقب', 'پیشگیری از زمین‌خوردن' ),
			'edu_devices'        => array( 'مراقبت از سوند', 'مراقبت از لوله تغذیه', 'تمیز کردن تجهیزات', 'نشانه‌های مشکل' ),
		);
		return self::edu_topics( $topics[ $slug ] ?? array( 'موضوع اصلی آموزش', 'تمرین عملی', 'پرسش و پاسخ' ) );
	}

	private static function cat_other( string $slug ): array {
		if ( 'home_assess' === $slug ) {
			return array(
				self::start(),
				self::sec(
					'assess',
					'ارزیابی',
					array(
						self::vitals( 'vitals', array( 'bp', 'pulse', 'temp', 'spo2' ) ),
						self::multi( 'needs', 'نیازهای شناسایی‌شده', array( 'تزریقات', 'پانسمان', 'سوند', 'لوله تغذیه', 'مراقبت ساعتی', 'آموزش' ), true ),
						self::note( 'plan', 'پیشنهاد مراقبتی', true ),
					)
				),
				self::finish(),
			);
		}
		return array(
			self::start(),
			self::sec( 'do', 'انجام خدمت', array( self::text( 'what', 'خدمت انجام‌شده', true ), self::chk( 'done', 'خدمت طبق هماهنگی انجام شد' ) ) ),
			self::finish(),
		);
	}
}
