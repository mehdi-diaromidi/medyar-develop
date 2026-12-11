<?php
/**
 * The signed-in person's own avatar in the patient panels (nursing and club).
 *
 * Their profile photo first; without one, the default of their strongest role:
 * doctor, then nurse, then colleague (affiliate), then a normal user.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_User_Avatar {

	public static function url( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return self::plain_default( 0 );
		}

		// 1. The profile photo of the user panel.
		$photo = self::profile_photo( $user_id );
		if ( '' !== $photo ) {
			return $photo;
		}

		// 2. Doctor of the health club: approved club photo, else the doctor default by gender.
		if ( class_exists( 'MHC_Doctor_Photo' ) && class_exists( 'MHC_Access' ) && class_exists( 'MHC_Migrations' )
			&& MHC_Migrations::tables_ready() && MHC_Access::doctor_row( $user_id ) ) {
			return MHC_Doctor_Photo::url( $user_id );
		}

		// 3. Nurse: approved nurse photo, else the nurse default by gender.
		if ( class_exists( 'MNS_Nurse_Avatar' ) && '' !== MNS_Nurse_Avatar::nurse_gender( $user_id ) ) {
			return MNS_Nurse_Avatar::for_user( $user_id );
		}

		// 4. Colleague (affiliate) and 5. normal user: the user-panel man / woman default.
		return self::plain_default( $user_id );
	}

	private static function profile_photo( int $user_id ): string {
		$id = class_exists( '\DrPlus\Utils\User' )
			? (int) \DrPlus\Utils\User::get_avatar_id( $user_id )
			: absint( get_user_meta( $user_id, 'avatar', true ) );
		if ( $id <= 0 ) {
			return '';
		}
		$url = wp_get_attachment_image_url( $id, array( 128, 128 ) );
		return is_string( $url ) ? $url : '';
	}

	private static function plain_default( int $user_id ): string {
		if ( class_exists( 'Arp_Avatars' ) ) {
			return Arp_Avatars::default_url( $user_id );
		}
		return defined( 'DRPLUS_URI' ) ? DRPLUS_URI . 'assets/images/user.svg' : includes_url( 'images/blank.gif' );
	}
}
