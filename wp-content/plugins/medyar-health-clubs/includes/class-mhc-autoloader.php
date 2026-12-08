<?php
/**
 * Map-based autoloader for MHC_* classes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Autoloader {

	/**
	 * Class => relative path from plugin root.
	 *
	 * @var array<string,string>
	 */
	private static $map = array(
		'MHC_Plugin'            => 'includes/class-mhc-plugin.php',
		'MHC_Activator'         => 'includes/class-mhc-activator.php',
		'MHC_Roles'             => 'includes/class-mhc-roles.php',
		'MHC_DB'                => 'includes/db/class-mhc-db.php',
		'MHC_Schema'            => 'includes/db/class-mhc-schema.php',
		'MHC_Migrations'        => 'includes/db/class-mhc-migrations.php',
		'MHC_Clock'             => 'includes/domain/class-mhc-clock.php',
		'MHC_Labels'            => 'includes/domain/class-mhc-labels.php',
		'MHC_Course_Machine'    => 'includes/domain/class-mhc-course-machine.php',
		'MHC_Settings'          => 'includes/services/class-mhc-settings.php',
		'MHC_Audit'             => 'includes/services/class-mhc-audit.php',
		'MHC_Access'            => 'includes/services/class-mhc-access.php',
		'MHC_Icons'             => 'includes/services/class-mhc-icons.php',
		'MHC_Files'             => 'includes/services/class-mhc-files.php',
		'MHC_Sms'                 => 'includes/services/class-mhc-sms.php',
		'MHC_Invites'             => 'includes/services/class-mhc-invites.php',
		'MHC_Patients'            => 'includes/services/class-mhc-patients.php',
		'MHC_Payments'            => 'includes/services/class-mhc-payments.php',
		'MHC_Assignment'          => 'includes/services/class-mhc-assignment.php',
		'MHC_Cron'                => 'includes/services/class-mhc-cron.php',
		'MHC_Intakes'             => 'includes/services/class-mhc-intakes.php',
		'MHC_Slots'               => 'includes/services/class-mhc-slots.php',
		'MHC_Reports'             => 'includes/services/class-mhc-reports.php',
		'MHC_Doctor_Patients'     => 'includes/services/class-mhc-doctor-patients.php',
		'MHC_Doctor_Decisions'    => 'includes/services/class-mhc-doctor-decisions.php',
		'MHC_Prescriptions'       => 'includes/services/class-mhc-prescriptions.php',
		'MHC_Print'               => 'includes/services/class-mhc-print.php',
		'MHC_Earnings'            => 'includes/services/class-mhc-earnings.php',
		'MHC_Doctor_Finance'      => 'includes/services/class-mhc-doctor-finance.php',
		'MHC_Ratings'             => 'includes/services/class-mhc-ratings.php',
		'MHC_Course_Close'        => 'includes/services/class-mhc-course-close.php',
		'MHC_Demo'                => 'includes/services/class-mhc-demo.php',
		'MHC_Faraz_Patterns'      => 'includes/services/class-mhc-faraz-patterns.php',
		'MHC_Course_Reset'        => 'includes/services/class-mhc-course-reset.php',
		'MHC_Doctor_Fields'       => 'includes/domain/class-mhc-doctor-fields.php',
		'MHC_Doctor_Applications' => 'includes/services/class-mhc-doctor-applications.php',
		'MHC_REST'                => 'includes/rest/class-mhc-rest.php',
		'MHC_REST_Doctor'         => 'includes/rest/class-mhc-rest-doctor.php',
		'MHC_REST_Payments'       => 'includes/rest/class-mhc-rest-payments.php',
		'MHC_REST_Course'         => 'includes/rest/class-mhc-rest-course.php',
		'MHC_UI'                  => 'public/class-mhc-ui.php',
		'MHC_Pages'               => 'public/class-mhc-pages.php',
		'MHC_Page_Templates'      => 'public/class-mhc-page-templates.php',
		'MHC_Assets'              => 'public/class-mhc-assets.php',
		'MHC_Rewrite'             => 'public/class-mhc-rewrite.php',
		'MHC_Account_Entry'       => 'public/class-mhc-account-entry.php',
		'MHC_Shortcodes'          => 'public/class-mhc-shortcodes.php',
		'MHC_Admin_Menu'          => 'admin/class-mhc-admin-menu.php',
		'MHC_Admin_Settings'      => 'admin/class-mhc-admin-settings.php',
		'MHC_Admin_UI'            => 'admin/class-mhc-admin-ui.php',
		'MHC_Admin_Doctors'       => 'admin/class-mhc-admin-doctors.php',
		'MHC_Admin_Assign'        => 'admin/class-mhc-admin-assign.php',
		'MHC_Admin_Courses'       => 'admin/class-mhc-admin-courses.php',
		'MHC_Courses_Table'       => 'admin/list-tables/class-mhc-courses-table.php',
		'MHC_Doctors_Table'       => 'admin/list-tables/class-mhc-doctors-table.php',
		'MHC_Rules'               => 'includes/services/class-mhc-rules.php',
		'MHC_Doctor_Signup'       => 'public/class-mhc-doctor-signup.php',
		'MHC_Doctor_Photo'        => 'includes/services/class-mhc-doctor-photo.php',
		'MHC_Patient_Signup'      => 'public/class-mhc-patient-signup.php',
	);

	/**
	 * @var array<int,string>
	 */
	private static $fallback_dirs = array(
		'includes/',
		'includes/db/',
		'includes/domain/',
		'includes/services/',
		'includes/rest/',
		'admin/',
		'public/',
	);

	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * @param string $class Class name.
	 */
	public static function load( string $class ): void {
		if ( isset( self::$map[ $class ] ) ) {
			$file = MHC_PLUGIN_DIR . self::$map[ $class ];
			if ( is_readable( $file ) ) {
				require_once $file;
			}
			return;
		}

		if ( 0 !== strpos( $class, 'MHC_' ) ) {
			return;
		}

		$file_name = 'class-' . str_replace( '_', '-', strtolower( $class ) ) . '.php';
		foreach ( self::$fallback_dirs as $dir ) {
			$path = MHC_PLUGIN_DIR . $dir . $file_name;
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
}
