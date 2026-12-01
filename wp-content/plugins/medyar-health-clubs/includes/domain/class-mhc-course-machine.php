<?php
/**
 * Course status machine — sole path for status changes.
 * Phase 1: skeleton (dictionary + transaction + audit + hook). Transitions filled later.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Course_Machine {

	/**
	 * Allowed edges: from => list of to.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function edges(): array {
		return array(
			'pending_payment' => array( 'awaiting_doctor', 'intake', 'expired' ),
			'awaiting_doctor' => array( 'intake' ),
			'intake'           => array( 'scheduling' ),
			'scheduling'      => array( 'monitoring' ),
			'monitoring'      => array( 'review', 'review_after' ),
			'review'          => array( 'prescribed', 'repeat_pending', 'awaiting_result' ),
			'prescribed'      => array( 'monitoring' ),
			'repeat_pending'  => array( 'monitoring' ),
			'review_after'    => array( 'awaiting_result' ),
			'awaiting_result' => array( 'closed' ),
		);
	}

	/**
	 * Transition a course. Returns updated row or WP_Error.
	 *
	 * @param int                  $course_id Course id.
	 * @param string               $to        Target status.
	 * @param array<string,mixed>  $extra     Optional column updates inside the same write.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function transition( int $course_id, string $to, array $extra = array() ) {
		$to = sanitize_key( $to );
		if ( $course_id < 1 || '' === $to ) {
			return new WP_Error( 'mhc_bad_args', 'شناسه یا وضعیت نامعتبر است.' );
		}
		if ( ! MHC_Migrations::tables_ready() ) {
			return new WP_Error( 'mhc_schema', 'جداول آماده نیست.' );
		}

		$pending_hooks = array();

		try {
			$row = MHC_DB::tx(
				static function () use ( $course_id, $to, $extra, &$pending_hooks ) {
					$locked = MHC_DB::lock_row( 'courses', 'id', $course_id );
					if ( ! $locked ) {
						throw new RuntimeException( 'course_not_found' );
					}
					$from  = (string) $locked['status'];
					$edges = self::edges();
					if ( ! isset( $edges[ $from ] ) || ! in_array( $to, $edges[ $from ], true ) ) {
						throw new RuntimeException( 'illegal_transition:' . $from . '>' . $to );
					}

					$now = MHC_Clock::now_utc();
					$data = array_merge(
						array(
							'status'     => $to,
							'updated_at' => $now,
						),
						$extra
					);

					global $wpdb;
					$table = MHC_DB::table( 'courses' );
					$ok    = $wpdb->update( $table, $data, array( 'id' => $course_id ) );
					if ( false === $ok ) {
						throw new RuntimeException( 'update_failed' );
					}

					$fresh = $wpdb->get_row(
						$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						ARRAY_A
					);
					if ( ! is_array( $fresh ) ) {
						throw new RuntimeException( 'reload_failed' );
					}

					MHC_Audit::log(
						'course_transition',
						'course',
						$course_id,
						array( 'status' => $from ),
						array( 'status' => $to )
					);

					$pending_hooks[] = array(
						'course_id' => $course_id,
						'from'      => $from,
						'to'        => $to,
						'course'    => $fresh,
					);

					return $fresh;
				}
			);
		} catch ( \Throwable $e ) {
			$code = $e->getMessage();
			if ( 0 === strpos( $code, 'illegal_transition' ) ) {
				return new WP_Error( 'mhc_illegal', 'این تغییر وضعیت مجاز نیست.' );
			}
			if ( 'course_not_found' === $code ) {
				return new WP_Error( 'mhc_not_found', 'دوره پیدا نشد.' );
			}
			return new WP_Error( 'mhc_transition', 'تغییر وضعیت انجام نشد.' );
		}

		foreach ( $pending_hooks as $payload ) {
			/**
			 * After a successful course status transition (SMS listeners attach here).
			 *
			 * @param array{course_id:int,from:string,to:string,course:array<string,mixed>} $payload Payload.
			 */
			do_action( 'mhc_course_transitioned', $payload );
		}

		return $row;
	}
}
