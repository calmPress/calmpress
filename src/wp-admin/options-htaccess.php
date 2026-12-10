<?php
/**
 * .htaccess Settings Administration Screen.
 *
 * @package calmPress
 */

declare(strict_types=1);

namespace calmpress\admin\htaccess;

use calmpress\admin\Configuration_File_Update_Form;
use calmpress\webservers\Htaccess;

/** WordPress Administration Bootstrap */
require_once dirname( __FILE__ ) . '/admin.php';

if ( ! is_super_admin() ) {
	wp_die( esc_html__( 'Sorry, you are not allowed to manage .htaccess for this installation.' ) );
}

if ( ! is_apache() ) {
	wp_die( esc_html__( 'Sorry, you are not using an apache web server.' ) );
}

if ( is_multisite() ) {
	wp_die( esc_html__( 'The .htaccess editor is available in Network Admin.' ), '', [ 'response' => 403 ] );
}

$title       = __( '.htaccess Settings' );
$parent_file = 'options-general.php';

$file_path = ABSPATH . '.htaccess';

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
	__NAMESPACE__ . '\rules_input',
	'htaccess',
	'calm-htaccess-user-section',
	[ 'label_for' => 'calm-htaccess-user-section-rules' ]
);

/**
 * Output the textarea in which the user rules can be edited.
 *
 * @since 1.0.0
 */
function rules_input() {
	?>
	<textarea class="large-text" name="htaccess_user_section" id="calm-htaccess-user-section-rules" rows="6"><?php echo esc_textarea( get_option( 'htaccess_user_section' ) ); ?></textarea>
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

	<?php
	if ( $htaccess_saved ) {
		wp_admin_notice( esc_html__( 'The .htaccess file was updated.' ), [ 'type' => 'success' ] );
	}
	?>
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
		<form method="post" action="options.php" novalidate="novalidate">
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
