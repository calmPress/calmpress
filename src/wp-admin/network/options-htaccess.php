<?php
/**
 * Network .htaccess Settings Administration Screen.
 *
 * @package calmPress
 */

declare(strict_types=1);

namespace calmpress\admin\network\htaccess;

use calmpress\admin\Configuration_File_Update_Form;
use calmpress\webservers\Htaccess;

/** WordPress Administration Bootstrap */
require_once __DIR__ . '/admin.php';

if ( ! is_super_admin() ) {
	wp_die( esc_html__( 'Sorry, you are not allowed to manage .htaccess for this installation.' ), '', [ 'response' => 403 ] );
}

if ( ! is_apache() ) {
	wp_die( esc_html__( 'Sorry, you are not using an apache web server.' ) );
}

$title       = __( '.htaccess Settings' );
$parent_file = 'settings.php';
$options_url = network_admin_url( 'options.php' );

$file_path = ABSPATH . '.htaccess';

$user_rules = get_site_option( 'htaccess_user_section', '' );

$expected_rules  = Htaccess::expected_wordpress_block();
$update_required = ! marker_section_matches( $file_path, 'WordPress', $expected_rules );

add_settings_section(
	'calm-htaccess-user-section',
	__( 'Custom rules' ),
	'',
	'htaccess'
);

add_settings_field(
	'calm-htaccess-user-section-rules',
	__( 'Rules' ),
	static function () use ( $user_rules ) {
		rules_input( $user_rules );
	},
	'htaccess',
	'calm-htaccess-user-section',
	[ 'label_for' => 'calm-htaccess-user-section-rules' ]
);

/**
 * Output the textarea in which the user rules can be edited.
 *
 * @since 1.0.0
 *
 * @param string $user_rules Administrator-supplied directives.
 */
function rules_input( string $user_rules ) {
	?>
	<textarea class="large-text" name="htaccess_user_section" id="calm-htaccess-user-section-rules" rows="6"><?php echo esc_textarea( $user_rules ); ?></textarea>
	<p class="description">
		<?php
		printf(
			/* translators: 1: .htaccess, 2: .htaccess section indicator */
			esc_html__( 'These rules are going to be saved in the %1$s file in a section marked like %2$s' ),
			'<code>.htaccess</code>',
			'<code># BEGIN User ... # END User</code>'
		);
		?>
	</p>
	<?php
}

$wordpress_preview     = '';
$wordpress_credentials = null;
$htaccess_saved        = false;

if ( $update_required ) {
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		check_admin_referer( 'calm_htaccess_wordpress_ftp', 'calm_htaccess_wordpress_ftp_nonce' );

		$wordpress_credentials = wp_unslash( $_POST );
		$htaccess_saved         = Configuration_File_Update_Form::save_with_credentials( $file_path, $wordpress_credentials, Htaccess::update(...) );
	} else {
		try {
			Htaccess::update( new \calmpress\filesystem\Local_Filesystem_Access() );
			$htaccess_saved = true;
		} catch ( \RuntimeException ) {
			$htaccess_saved = false;
		}
	}

	$update_required = ! $htaccess_saved;

	if ( $update_required ) {
		$wordpress_preview = Htaccess::contents_with_wordpress_rules( $expected_rules );
	}
}

require ABSPATH . 'wp-admin/admin-header.php';

?>
<div class="wrap">
	<h1><?php echo esc_html( $title ); ?></h1>
	<p><?php esc_html_e( 'These rules apply to every site in this installation.' ); ?></p>

	<?php
	if ( $htaccess_saved ) {
		wp_admin_notice( esc_html__( 'The .htaccess file was updated.' ), [ 'type' => 'success' ] );
	}
	?>
	<?php settings_errors(); ?>
	<?php if ( $update_required ) { ?>
		<?php
		$form_title = __( 'Update .htaccess' );
		Configuration_File_Update_Form::print_html(
			esc_html( $form_title ),
			esc_html__( 'Supply FTP or SFTP credentials to update .htaccess.' ),
			$file_path,
			$wordpress_credentials ?? [],
			'calm_htaccess_wordpress_ftp',
			$form_title,
			$wordpress_preview
		);
		?>
	<?php } else { ?>
		<form method="post" action="<?php echo esc_url( $options_url ); ?>" novalidate="novalidate">
			<?php
			settings_fields( 'htaccess' );
			do_settings_sections( 'htaccess' );
			submit_button();
			?>
		</form>
	<?php } ?>
</div>

<?php
require ABSPATH . 'wp-admin/admin-footer.php';
