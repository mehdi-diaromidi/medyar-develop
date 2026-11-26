<?php
/**
 * Front-end bootstrap (panels/templates land in phase 3).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Public {

	/** @var self|null */
	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		MNS_Page_Templates::instance()->init();
		add_action( 'template_redirect', array( $this, 'mark_panels_uncacheable' ), 0 );
		add_action( 'template_redirect', array( 'MNS_Nurse_Access', 'gate_panels' ) );
		add_filter( 'document_title_parts', array( $this, 'filter_document_title' ) );
		add_action( 'wp_footer', array( $this, 'render_dev_tools' ), 40 );
		add_filter( 'mns_dev_states', array( $this, 'filter_dev_states' ), 10, 3 );
	}

	/**
	 * Supervisor fix: personal panel pages (patient/nurse/signup) must never be stored by a page cache or CDN,
	 * or one user's page (name, orders, REST nonce) could be served to another.
	 */
	public function mark_panels_uncacheable(): void {
		if ( ! is_page() ) {
			return;
		}
		$tpl  = (string) get_page_template_slug();
		$slug = '';
		global $post;
		if ( $post ) {
			$slug = (string) $post->post_name;
		}
		$is_panel = ( false !== strpos( $tpl, 'mns-patient' ) )
			|| ( false !== strpos( $tpl, 'mns-nurse' ) )
			|| in_array( $slug, array( 'nursing-patient-panel', 'nursing-nurse-panel', 'nursing-nurse-signup' ), true );
		if ( ! $is_panel ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
			header( 'CDN-Cache-Control: no-store' );
			header( 'Cloudflare-CDN-Cache-Control: no-store' );
			header( 'Surrogate-Control: no-store' );
			header( 'Vary: Cookie', false );
		}
	}

	/**
	 * @param array<string,string> $states States.
	 * @return array<string,string>
	 */
	public function filter_dev_states( array $states, string $panel, string $page ): array {
		if ( 'patient' === $panel && 'dashboard' === $page ) {
			return array_merge(
				$states,
				array(
					'unpaid'   => __( 'فاکتور پرداخت‌نشده', 'medyar-nursing-services' ),
					'active'   => __( 'سفارش فعال', 'medyar-nursing-services' ),
					'survey'   => __( 'پرسشنامه باز', 'medyar-nursing-services' ),
					'new_user' => __( 'کاربر جدید', 'medyar-nursing-services' ),
				)
			);
		}
		if ( 'patient' === $panel && 'order-view' === $page ) {
			$out = array(
				'default' => __( 'عادی (تخصیص پرستار)', 'medyar-nursing-services' ),
				'loading' => $states['loading'] ?? __( 'در حال بارگذاری', 'medyar-nursing-services' ),
				'error'   => $states['error'] ?? __( 'خطا', 'medyar-nursing-services' ),
			);
			foreach ( MNS_Order_Status::all() as $slug => $row ) {
				$out[ $slug ] = (string) ( $row['label'] ?? $slug );
			}
			return $out;
		}
		if ( 'patient' === $panel && 'new-order' === $page ) {
			return array_merge(
				$states,
				array(
					'success'  => __( 'ثبت موفق', 'medyar-nursing-services' ),
					'no_nurse' => __( 'پرستار موجود نیست', 'medyar-nursing-services' ),
				)
			);
		}
		if ( 'patient' === $panel && 'patients' === $page ) {
			return array_merge( $states, array( 'form' => __( 'فرم افزودن', 'medyar-nursing-services' ) ) );
		}
		if ( 'patient' === $panel && 'invoice-view' === $page ) {
			return array_merge(
				$states,
				array(
					'dispute'   => __( 'اعتراض در حال بررسی', 'medyar-nursing-services' ),
					'paid'      => __( 'پرداخت‌شده', 'medyar-nursing-services' ),
					'success'   => __( 'نتیجه: موفق', 'medyar-nursing-services' ),
					'failed'    => __( 'نتیجه: ناموفق', 'medyar-nursing-services' ),
					'pending'   => __( 'نتیجه: نامشخص', 'medyar-nursing-services' ),
					'guest'     => __( 'لینک پیامکی بدون ورود', 'medyar-nursing-services' ),
					'not_owner' => __( 'فاکتور حساب دیگر', 'medyar-nursing-services' ),
				)
			);
		}
		if ( 'patient' === $panel && 'invoices' === $page ) {
			return array_merge(
				$states,
				array(
					'filter-empty' => __( 'فیلتر بی‌نتیجه', 'medyar-nursing-services' ),
					'tab-empty'    => __( 'تب خالی', 'medyar-nursing-services' ),
				)
			);
		}
		if ( 'patient' === $panel && 'loyalty' === $page ) {
			return array_merge( $states, array( 'full' => __( 'کارت کامل', 'medyar-nursing-services' ) ) );
		}
		if ( 'patient' === $panel && 'surveys' === $page ) {
			return array_merge( $states, array( 'submitted' => __( 'ارسال‌شده', 'medyar-nursing-services' ) ) );
		}
		if ( 'nurse' === $panel && 'dashboard' === $page ) {
			return array_merge(
				$states,
				array(
					'ended'     => __( 'خدمت تمام شد، گزارش مانده', 'medyar-nursing-services' ),
					'next'      => __( 'خدمت بعدی (بدون خدمت در حال انجام)', 'medyar-nursing-services' ),
					'offline'   => __( 'پذیرش خاموش', 'medyar-nursing-services' ),
					'new_nurse' => __( 'پرستار تازه‌تأییدشده', 'medyar-nursing-services' ),
					'suspended' => __( 'حساب تعلیق‌شده', 'medyar-nursing-services' ),
				)
			);
		}
		if ( 'nurse' === $panel && 'order-view' === $page ) {
			$out = array(
				'default' => __( 'عادی (تخصیص پرستار)', 'medyar-nursing-services' ),
				'loading' => $states['loading'] ?? __( 'در حال بارگذاری', 'medyar-nursing-services' ),
				'error'   => $states['error'] ?? __( 'خطا', 'medyar-nursing-services' ),
			);
			foreach ( array( MNS_Order_Status::ASSIGNED, MNS_Order_Status::IN_PROGRESS, MNS_Order_Status::SERVICE_ENDED, MNS_Order_Status::NEEDS_REVIEW ) as $slug ) {
				$row = MNS_Order_Status::get( $slug );
				$out[ $slug ] = (string) ( $row['label'] ?? $slug );
			}
			return $out;
		}
		return $states;
	}

	/**
	 * @param array<string,string> $parts Title parts.
	 * @return array<string,string>
	 */
	public function filter_document_title( array $parts ): array {
		$ctx = self::front_context();
		if ( null === $ctx ) {
			return $parts;
		}

		if ( 'catalog' === $ctx['panel'] ) {
			if ( 'service' === $ctx['page'] && '' !== $ctx['service'] ) {
				$svc = MNS_Static_Fixtures::catalog_service( $ctx['service'] );
				$parts['title'] = ! empty( $svc['title'] )
					? (string) $svc['title']
					: __( 'خدمت پرستاری', 'medyar-nursing-services' );
			} else {
				$parts['title'] = __( 'خدمات پرستاری در منزل', 'medyar-nursing-services' );
			}
			return $parts;
		}

		$titles = MNS_UI::page_titles( $ctx['panel'] );
		if ( isset( $titles[ $ctx['page'] ] ) ) {
			$parts['title'] = $titles[ $ctx['page'] ];
		} elseif ( 'not-found' === $ctx['page'] ) {
			$parts['title'] = MNS_Copy::t( 'state.not_found_title' );
		}
		return $parts;
	}

	public function render_dev_tools(): void {
		if ( ! MNS_Dev::enabled() ) {
			return;
		}
		$ctx = self::front_context();
		if ( null === $ctx ) {
			return;
		}
		MNS_Dev::render_switcher( $ctx['panel'], $ctx['page'] );
	}

	/**
	 * @return array{panel:string,page:string,service:string}|null
	 */
	private static function front_context(): ?array {
		$panel   = MNS_Pages::current_panel();
		$page    = '';
		$service = isset( $_GET['mns_service'] ) ? sanitize_key( wp_unslash( $_GET['mns_service'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tpl     = get_page_template_slug();

		if ( '' === $panel ) {
			if ( 'mns-patient.php' === $tpl ) {
				$panel = 'patient';
			} elseif ( 'mns-nurse.php' === $tpl ) {
				$panel = 'nurse';
			} elseif ( 'mns-catalog.php' === $tpl ) {
				$panel = 'catalog';
			}
		}

		if ( '' === $panel ) {
			return null;
		}

		if ( 'catalog' === $panel ) {
			$page = '' !== $service ? 'service' : 'archive';
		} else {
			$page = MNS_Pages::current_page( $panel );
		}

		return array(
			'panel'   => $panel,
			'page'    => $page,
			'service' => $service,
		);
	}
}
