<?php
/**
 * Versioned CREATE TABLE SQL for MHC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Schema {

	public const LATEST = 2;

	/**
	 * @param int $version Schema version.
	 * @return array<int,string>
	 */
	public static function sql( int $version ): array {
		if ( 1 === $version ) {
			return self::sql_v1();
		}
		if ( 2 === $version ) {
			// Structural ALTERs run in MHC_Migrations::after_version(2); dbDelta needs a no-op CREATE.
			return array();
		}
		return array();
	}

	/**
	 * @return array<int,string>
	 */
	public static function tables_for( int $version ): array {
		if ( 1 === $version ) {
			return MHC_DB::TABLES;
		}
		if ( 2 === $version ) {
			return array(); // No new tables; indexes altered in after_version.
		}
		return array();
	}

	/**
	 * @return array<int,string>
	 */
	private static function sql_v1(): array {
		$cc = MHC_DB::charset_collate();

		$doctors  = MHC_DB::table( 'doctors' );
		$patients = MHC_DB::table( 'patients' );
		$invites  = MHC_DB::table( 'invites' );
		$courses  = MHC_DB::table( 'courses' );
		$intakes  = MHC_DB::table( 'intakes' );
		$slots    = MHC_DB::table( 'slots' );
		$rx       = MHC_DB::table( 'prescriptions' );
		$payments = MHC_DB::table( 'payments' );
		$ratings  = MHC_DB::table( 'ratings' );
		$earnings = MHC_DB::table( 'earnings' );
		$audit    = MHC_DB::table( 'audit' );

		return array(
			"CREATE TABLE {$doctors} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
user_id bigint(20) unsigned NOT NULL,
status varchar(16) NOT NULL DEFAULT 'pending',
first_name varchar(80) NOT NULL DEFAULT '',
last_name varchar(80) NOT NULL DEFAULT '',
national_id char(10) NOT NULL DEFAULT '',
mc_number varchar(32) NOT NULL DEFAULT '',
specialty varchar(64) NOT NULL DEFAULT '',
province varchar(64) NOT NULL DEFAULT '',
city_id varchar(32) NOT NULL DEFAULT '',
address text,
files longtext,
available tinyint(1) NOT NULL DEFAULT 1,
invite_code varchar(32) NOT NULL DEFAULT '',
reject_note text,
reviewed_by bigint(20) unsigned DEFAULT NULL,
reviewed_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_id (user_id),
UNIQUE KEY invite_code (invite_code),
KEY status (status),
KEY club_status (club,status)
) {$cc};",

			"CREATE TABLE {$patients} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
user_id bigint(20) unsigned NOT NULL,
first_name varchar(80) NOT NULL DEFAULT '',
last_name varchar(80) NOT NULL DEFAULT '',
national_id char(10) NOT NULL DEFAULT '',
birth_date date DEFAULT NULL,
gender varchar(8) NOT NULL DEFAULT '',
province varchar(64) NOT NULL DEFAULT '',
city_id varchar(32) NOT NULL DEFAULT '',
insurance_base varchar(64) NOT NULL DEFAULT '',
insurance_no varchar(64) NOT NULL DEFAULT '',
insurance_extra varchar(64) NOT NULL DEFAULT '',
consent_version varchar(32) NOT NULL DEFAULT '',
consent_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_id (user_id),
KEY club (club)
) {$cc};",

			"CREATE TABLE {$invites} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
doctor_id bigint(20) unsigned NOT NULL,
channel varchar(8) NOT NULL DEFAULT 'link',
phone varchar(20) DEFAULT NULL,
user_id bigint(20) unsigned DEFAULT NULL,
clicked_at datetime DEFAULT NULL,
registered_at datetime DEFAULT NULL,
paid_at datetime DEFAULT NULL,
expires_at datetime DEFAULT NULL,
status varchar(16) NOT NULL DEFAULT 'sent',
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY doctor_id (doctor_id),
KEY status (status),
KEY doctor_channel_day (doctor_id,channel,created_at)
) {$cc};",

			"CREATE TABLE {$courses} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
number int(11) NOT NULL DEFAULT 1,
patient_user_id bigint(20) unsigned NOT NULL,
doctor_id bigint(20) unsigned DEFAULT NULL,
nurse_user_id bigint(20) unsigned DEFAULT NULL,
source varchar(16) NOT NULL DEFAULT 'auto',
invite_id bigint(20) unsigned DEFAULT NULL,
status varchar(32) NOT NULL DEFAULT 'pending_payment',
price bigint(20) unsigned NOT NULL DEFAULT 0,
paid_amount bigint(20) unsigned NOT NULL DEFAULT 0,
wallet_amount bigint(20) unsigned NOT NULL DEFAULT 0,
paid_at datetime DEFAULT NULL,
start_hour varchar(8) NOT NULL DEFAULT '',
decision varchar(16) DEFAULT NULL,
doctor_message text,
decided_at datetime DEFAULT NULL,
result varchar(24) DEFAULT NULL,
result_note text,
closed_at datetime DEFAULT NULL,
phase2_reminded_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY patient_user_id (patient_user_id),
KEY doctor_id (doctor_id),
KEY status (status),
KEY club_status (club,status)
) {$cc};",

			"CREATE TABLE {$intakes} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
course_id bigint(20) unsigned NOT NULL,
data longtext NOT NULL,
submitted_at datetime NOT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY course_id (course_id)
) {$cc};",

			"CREATE TABLE {$slots} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
course_id bigint(20) unsigned NOT NULL,
round varchar(8) NOT NULL DEFAULT '1',
day tinyint(3) unsigned NOT NULL DEFAULT 1,
idx tinyint(3) unsigned NOT NULL DEFAULT 0,
due_at datetime NOT NULL,
closes_at datetime NOT NULL,
status varchar(16) NOT NULL DEFAULT 'waiting',
recorded_at datetime DEFAULT NULL,
r_sys smallint(5) unsigned DEFAULT NULL,
r_dia smallint(5) unsigned DEFAULT NULL,
l_sys smallint(5) unsigned DEFAULT NULL,
l_dia smallint(5) unsigned DEFAULT NULL,
pulse smallint(5) unsigned DEFAULT NULL,
states longtext,
symptoms longtext,
symptom_other varchar(255) NOT NULL DEFAULT '',
note text,
reminded_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY course_round (course_id,round),
KEY status_due (status,due_at)
) {$cc};",

			"CREATE TABLE {$rx} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
course_id bigint(20) unsigned NOT NULL,
number varchar(64) NOT NULL DEFAULT '',
items longtext NOT NULL,
tracking_code varchar(64) NOT NULL DEFAULT '',
valid_until date DEFAULT NULL,
message text,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY course_id (course_id),
KEY number (number)
) {$cc};",

			"CREATE TABLE {$payments} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
course_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
amount bigint(20) unsigned NOT NULL DEFAULT 0,
wallet_amount bigint(20) unsigned NOT NULL DEFAULT 0,
gateway varchar(32) NOT NULL DEFAULT '',
authority varchar(64) NOT NULL DEFAULT '',
ref_id varchar(64) NOT NULL DEFAULT '',
status varchar(16) NOT NULL DEFAULT 'pending',
raw longtext,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY course_id (course_id),
KEY user_id (user_id),
KEY authority (authority),
KEY status (status)
) {$cc};",

			"CREATE TABLE {$ratings} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
course_id bigint(20) unsigned NOT NULL,
doctor_id bigint(20) unsigned NOT NULL,
patient_user_id bigint(20) unsigned NOT NULL,
speed tinyint(3) unsigned NOT NULL DEFAULT 0,
clarity tinyint(3) unsigned NOT NULL DEFAULT 0,
satisfaction tinyint(3) unsigned NOT NULL DEFAULT 0,
comment text,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY course_id (course_id),
KEY doctor_id (doctor_id)
) {$cc};",

			"CREATE TABLE {$earnings} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
club varchar(20) NOT NULL DEFAULT 'bp',
course_id bigint(20) unsigned NOT NULL,
doctor_id bigint(20) unsigned NOT NULL,
amount bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(16) NOT NULL DEFAULT 'pending',
paid_at datetime DEFAULT NULL,
wallet_ref varchar(64) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY course_id (course_id),
KEY doctor_id (doctor_id),
KEY status (status)
) {$cc};",

			"CREATE TABLE {$audit} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
action varchar(48) NOT NULL DEFAULT '',
object_type varchar(24) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
before_json longtext,
after_json longtext,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY actor_id (actor_id),
KEY object (object_type,object_id),
KEY action (action)
) {$cc};",
		);
	}
}
