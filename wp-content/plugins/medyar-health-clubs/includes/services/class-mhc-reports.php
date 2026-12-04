<?php
/**
 * Monitoring report aggregates for doctor review / print.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Reports {

	/**
	 * @param array<int,array<string,mixed>> $slots Slots for one round.
	 * @return array<string,mixed>
	 */
	public static function summarize( array $slots ): array {
		$recorded = array();
		$missed_n = 0;
		foreach ( $slots as $s ) {
			$status = (string) ( $s['status'] ?? '' );
			if ( 'missed' === $status ) {
				++$missed_n;
			}
			if ( 'recorded' !== $status ) {
				continue;
			}
			$recorded[] = $s;
		}

		$morning = self::avg_of_idx_group( $recorded, true );
		$night   = self::avg_of_idx_group( $recorded, false );
		$by_idx  = self::avg_by_idx( $recorded, $slots );
		$max     = self::max_reading( $recorded );
		$high_n  = self::count_high( $recorded );

		return array(
			'recorded_n'   => count( $recorded ),
			'missed_n'     => $missed_n,
			'total_n'      => count( $slots ),
			'morning'      => $morning,
			'night'        => $night,
			'by_idx'       => $by_idx,
			'by_idx_table' => self::transpose_by_idx( $by_idx ),
			'max'          => $max,
			'high_n'       => $high_n,
			'chart'        => MHC_Slots::chart_payload( $slots ),
		);
	}

	/**
	 * Columns = slot hours; rows = right / left / pulse.
	 *
	 * @param array<int,array<string,mixed>> $by_idx Avg rows.
	 * @return array{cols:array<int,string>,rows:array<int,array{label:string,cells:array<int,string>}>}
	 */
	private static function transpose_by_idx( array $by_idx ): array {
		$cols = array();
		$right = $left = $pulse = array();
		foreach ( $by_idx as $row ) {
			$cols[]  = (string) ( $row['label'] ?? '' );
			$right[] = ( null !== ( $row['r']['sys'] ?? null ) ) ? ( (int) $row['r']['sys'] . '/' . (int) $row['r']['dia'] ) : '—';
			$left[]  = ( null !== ( $row['l']['sys'] ?? null ) ) ? ( (int) $row['l']['sys'] . '/' . (int) $row['l']['dia'] ) : '—';
			$pulse[] = ( null !== ( $row['pulse'] ?? null ) ) ? (string) (int) $row['pulse'] : '—';
		}
		return array(
			'cols' => $cols,
			'rows' => array(
				array( 'label' => 'دست راست', 'cells' => $right ),
				array( 'label' => 'دست چپ', 'cells' => $left ),
				array( 'label' => 'ضربان', 'cells' => $pulse ),
			),
		);
	}

	/**
	 * Map stored state/symptom keys or labels to Persian labels.
	 *
	 * @param array<int,string>|mixed $list List.
	 */
	public static function fa_list( $list, string $kind = 'states' ): string {
		if ( ! is_array( $list ) ) {
			return '';
		}
		$map = ( 'symptoms' === $kind ) ? MHC_Slots::SYMPTOMS : MHC_Slots::STATES;
		$flip = array_flip( $map );
		$out = array();
		foreach ( $list as $item ) {
			$k = (string) $item;
			if ( isset( $map[ $k ] ) ) {
				$out[] = $map[ $k ];
			} elseif ( isset( $flip[ $k ] ) ) {
				$out[] = $k;
			} else {
				$out[] = $k;
			}
		}
		return implode( '، ', $out );
	}

	/**
	 * Morning = first idx of each day; night = last idx of each day.
	 *
	 * @param array<int,array<string,mixed>> $recorded Recorded slots only.
	 * @return array{r:array{sys:?float,dia:?float},l:array{sys:?float,dia:?float},pulse:?float,summary:?string,n:int}
	 */
	private static function avg_of_idx_group( array $recorded, bool $morning ): array {
		$by_day = array();
		foreach ( $recorded as $s ) {
			$day = (int) ( $s['day'] ?? 1 );
			$idx = (int) ( $s['idx'] ?? 0 );
			if ( ! isset( $by_day[ $day ] ) ) {
				$by_day[ $day ] = array();
			}
			$by_day[ $day ][ $idx ] = $s;
		}
		$picked = array();
		foreach ( $by_day as $day_slots ) {
			ksort( $day_slots );
			$picked[] = $morning ? reset( $day_slots ) : end( $day_slots );
		}
		return self::avg_list( $picked );
	}

	/**
	 * One column per scheduled slot hour (including fully-missed hours as —).
	 *
	 * @param array<int,array<string,mixed>> $recorded Recorded.
	 * @param array<int,array<string,mixed>> $all_slots All slots in the round.
	 * @return array<int,array<string,mixed>>
	 */
	private static function avg_by_idx( array $recorded, array $all_slots = array() ): array {
		$groups = array();
		foreach ( $recorded as $s ) {
			$idx = (int) ( $s['idx'] ?? 0 );
			if ( ! isset( $groups[ $idx ] ) ) {
				$groups[ $idx ] = array();
			}
			$groups[ $idx ][] = $s;
		}
		$labels = array();
		foreach ( $all_slots as $s ) {
			$idx = (int) ( $s['idx'] ?? 0 );
			if ( ! isset( $labels[ $idx ] ) ) {
				$labels[ $idx ] = self::idx_label( $idx, array( $s ) );
			}
			if ( ! isset( $groups[ $idx ] ) ) {
				$groups[ $idx ] = array();
			}
		}
		if ( ! $groups ) {
			foreach ( array_keys( MHC_Slots::offsets() ) as $idx ) {
				$groups[ (int) $idx ] = array();
			}
		}
		ksort( $groups );
		$out = array();
		foreach ( $groups as $idx => $list ) {
			$avg          = self::avg_list( $list );
			$avg['idx']   = (int) $idx;
			$avg['label'] = $labels[ (int) $idx ] ?? self::idx_label( (int) $idx, $list );
			$out[]        = $avg;
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $list Slots.
	 * @return array{r:array{sys:?float,dia:?float},l:array{sys:?float,dia:?float},pulse:?float,summary:?string,n:int}
	 */
	private static function avg_list( array $list ): array {
		$n = count( $list );
		if ( $n < 1 ) {
			return array(
				'r'       => array( 'sys' => null, 'dia' => null ),
				'l'       => array( 'sys' => null, 'dia' => null ),
				'pulse'   => null,
				'summary' => null,
				'n'       => 0,
			);
		}
		$sum = array(
			'r_sys' => 0,
			'r_dia' => 0,
			'l_sys' => 0,
			'l_dia' => 0,
			'pulse' => 0,
		);
		foreach ( $list as $s ) {
			$sum['r_sys'] += (int) ( $s['r_sys'] ?? 0 );
			$sum['r_dia'] += (int) ( $s['r_dia'] ?? 0 );
			$sum['l_sys'] += (int) ( $s['l_sys'] ?? 0 );
			$sum['l_dia'] += (int) ( $s['l_dia'] ?? 0 );
			$sum['pulse'] += (int) ( $s['pulse'] ?? 0 );
		}
		$r_sys = (int) round( $sum['r_sys'] / $n );
		$r_dia = (int) round( $sum['r_dia'] / $n );
		$l_sys = (int) round( $sum['l_sys'] / $n );
		$l_dia = (int) round( $sum['l_dia'] / $n );
		$pulse = (int) round( $sum['pulse'] / $n );
		$sys_s = (int) round( ( $r_sys + $l_sys ) / 2 );
		$dia_s = (int) round( ( $r_dia + $l_dia ) / 2 );
		return array(
			'r'       => array( 'sys' => $r_sys, 'dia' => $r_dia ),
			'l'       => array( 'sys' => $l_sys, 'dia' => $l_dia ),
			'pulse'   => $pulse,
			'summary' => $sys_s . '/' . $dia_s,
			'n'       => $n,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $recorded Recorded.
	 * @return array{r_sys:?int,r_dia:?int,l_sys:?int,l_dia:?int,pulse:?int}
	 */
	private static function max_reading( array $recorded ): array {
		$out = array(
			'r_sys' => null,
			'r_dia' => null,
			'l_sys' => null,
			'l_dia' => null,
			'pulse' => null,
		);
		foreach ( $recorded as $s ) {
			foreach ( array( 'r_sys', 'r_dia', 'l_sys', 'l_dia', 'pulse' ) as $k ) {
				$v = (int) ( $s[ $k ] ?? 0 );
				if ( null === $out[ $k ] || $v > $out[ $k ] ) {
					$out[ $k ] = $v;
				}
			}
		}
		return $out;
	}

	/**
	 * Count recorded slots where either arm sys>140 or dia>90.
	 *
	 * @param array<int,array<string,mixed>> $recorded Recorded.
	 */
	private static function count_high( array $recorded ): int {
		$n = 0;
		foreach ( $recorded as $s ) {
			$high = ( (int) ( $s['r_sys'] ?? 0 ) > 140 )
				|| ( (int) ( $s['r_dia'] ?? 0 ) > 90 )
				|| ( (int) ( $s['l_sys'] ?? 0 ) > 140 )
				|| ( (int) ( $s['l_dia'] ?? 0 ) > 90 );
			if ( $high ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * @param array<int,array<string,mixed>> $list Same-idx slots.
	 */
	private static function idx_label( int $idx, array $list ): string {
		$due = (string) ( $list[0]['due_at'] ?? '' );
		$local = $due ? MHC_Slots::utc_to_tehran( $due ) : null;
		if ( $local ) {
			return $local->format( 'G:i' );
		}
		$offsets = MHC_Slots::offsets();
		$h = isset( $offsets[ $idx ] ) ? (int) $offsets[ $idx ] : $idx;
		return $h . ':00';
	}
}
