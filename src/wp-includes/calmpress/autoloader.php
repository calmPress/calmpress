<?php
/**
 * Implementation of autoloader
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\autoloader;

// Add webauthn autoloader to handle the relevant classes.
require_once __DIR__ . '/webauthn/vendor/autoload.php';

// Add QR autoloader to handle the relevant classes.
require_once __DIR__ . '/qr/vendor/autoload.php';

// Add phpseclib autoloader for SFTP access.
require_once __DIR__ . '/phpseclib/vendor/autoload.php';

/*
 * A map of classes to files to be used when determining which file to load
 * when a class needs to be loaded.
 *
 * The index is the fully qualified class name which includes the namespace,
 * the value is the path to the relevant file.
 */
const MAP = [
	'calmpress\post_authors\Post_Author'                => __DIR__ . '/post_authors/class-post-author.php',
	'calmpress\post_authors\Post_Authors_As_Taxonomy'   => __DIR__ . '/post_authors/class-post-authors-as-taxonomy.php',
	'calmpress\post_authors\Post_Authors_As_Taxonomy_Db_Upgrade' => __DIR__ . '/post_authors/class-post-authors-as-taxonomy-db-upgrade.php',
	'calmpress\post_authors\Taxonomy_Based_Post_Author' => __DIR__ . '/post_authors/class-taxonomy-based-post-author.php',
	'calmpress\admin\Admin_Notices'                     => __DIR__ . '/admin/class-admin-notices.php',
	'calmpress\admin\Admin_Notices_Handler'             => __DIR__ . '/admin/class-admin-notices-handler.php',
	'calmpress\admin\Configuration_File_Update_Form'    => __DIR__ . '/admin/class-configuration-file-update-form.php',
	'calmpress\webservers\Htaccess'                     => __DIR__ . '/webservers/class-htaccess.php',
	'calmpress\identity\Site_Icon'                      => __DIR__ . '/identity/class-site-icon.php',
	'calmpress\identity\Logo'                           => __DIR__ . '/identity/class-logo.php',
	'calmpress\site\Site'                               => __DIR__ . '/site/class-site.php',
	'calmpress\site\Utils'                              => __DIR__ . '/site/class-utils.php',
	'calmpress\filesystem\Path_Lock'                    => __DIR__ . '/filesystem/class-path-lock.php',
	'calmpress\filesystem\Utils'                        => __DIR__ . '/filesystem/class-utils.php',
	'calmpress\filesystem\File_Write_Exception'        => __DIR__ . '/filesystem/class-file-write-exception.php',
	'calmpress\filesystem\File_Modification_Access'     => __DIR__ . '/filesystem/class-file-modification-access.php',
	'calmpress\filesystem\Marker_File_Exception'        => __DIR__ . '/filesystem/class-marker-file-exception.php',
	'calmpress\filesystem\Writable_Directory_Access' => __DIR__ . '/filesystem/trait-writable-directory-access.php',
	'calmpress\filesystem\Filesystem_Access_Over_FTP'             => __DIR__ . '/filesystem/class-filesystem-access-over-ftp.php',
	'calmpress\filesystem\FTP_Connection_Exception'    => __DIR__ . '/filesystem/class-ftp-connection-exception.php',
	'calmpress\filesystem\FTP_Credentials_Parameters'  => __DIR__ . '/filesystem/class-ftp-credentials-parameters.php',
	'calmpress\filesystem\Filesystem_Access_Over_SFTP'            => __DIR__ . '/filesystem/class-filesystem-access-over-sftp.php',
	'calmpress\filesystem\SFTP_Credentials_Parameters' => __DIR__ . '/filesystem/class-sftp-credentials-parameters.php',
	'calmpress\filesystem\SFTP_Connection_Exception'   => __DIR__ . '/filesystem/class-sftp-connection-exception.php',
	'calmpress\filesystem\Filesystem_Access_Over_FTP_Or_SFTP'        => __DIR__ . '/filesystem/class-filesystem-access-over-ftp-or-sftp.php',
	'calmpress\filesystem\Remote_Filesystem_Access'      => __DIR__ . '/filesystem/class-remote-filesystem-access.php',
	'calmpress\filesystem\Filesystem_Access_Exception'        => __DIR__ . '/filesystem/class-filesystem-access-exception.php',
	'calmpress\filesystem\Connection_Credentials_Parameters' => __DIR__ . '/filesystem/class-connection-credentials-parameters.php',
	'calmpress\filesystem\Filesystem_Access'                 => __DIR__ . '/filesystem/class-filesystem-access.php',
	'calmpress\filesystem\Local_Path_Validation' => __DIR__ . '/filesystem/trait-local-path-validation.php',
	'calmpress\filesystem\Local_Filesystem_Access'            => __DIR__ . '/filesystem/class-local-filesystem-access.php',
	'calmpress\avatar\Avatar'                           => __DIR__ . '/avatar/class-avatar.php',
	'calmpress\avatar\Blank_Avatar'                     => __DIR__ . '/avatar/class-blank-avatar.php',
	'calmpress\avatar\Blank_Avatar_Attributes_Mutator'  => __DIR__ . '/avatar/class-blank-avatar-attributes-mutator.php',
	'calmpress\avatar\Has_Avatar'                       => __DIR__ . '/avatar/class-has-avatar.php',
	'calmpress\avatar\Text_Based_Avatar'                => __DIR__ . '/avatar/class-text-based-avatar.php',
	'calmpress\avatar\Text_Based_Avatar_Attributes_Mutator' => __DIR__ . '/avatar/class-text-based-avatar-attributes-mutator.php',
	'calmpress\avatar\Image_Based_Avatar'               => __DIR__ . '/avatar/class-image-based-avatar.php',
	'calmpress\avatar\Image_Based_Avatar_Attributes_Mutator' => __DIR__ . '/avatar/class-image-based-avatar-attributes-mutator.php',
	'calmpress\avatar\Html_Generation_Helper'           => __DIR__ . '/avatar/trait-html-generation-helper.php',
	'calmpress\plugin\Activation_Exception'             => __DIR__ . '/plugin/class-activation-exception.php',
	'calmpress\plugin\INI_Based_Version'                => __DIR__ . '/plugin/class-ini-based-version.php',
	'calmpress\plugin\Installed_Plugin'                 => __DIR__ . '/plugin/class-installed-plugin.php',
	'calmpress\plugin\Installed_Plugins'                => __DIR__ . '/plugin/class-installed-plugins.php',
	'calmpress\plugin\Core_Plugins'                     => __DIR__ . '/plugin/class-core-plugins.php',
	'calmpress\plugin\Plugin'                           => __DIR__ . '/plugin/class-plugin.php',
	'calmpress\plugin\Repository'                       => __DIR__ . '/plugin/class-repository.php',
	'calmpress\plugin\Trivial_Version'                  => __DIR__ . '/plugin/class-trivial-version.php',
	'calmpress\plugin\Version'                          => __DIR__ . '/plugin/class-version.php',
	'calmpress\backup\Backup_Manager'                   => __DIR__ . '/backup/class-backup-manager.php',
	'calmpress\backup\Backup_Manager_Initialization_Observer' => __DIR__ . '/backup/class-backup-manager-initialization-observer.php',
	'calmpress\backup\Backup'                           => __DIR__ . '/backup/class-backup.php',
	'calmpress\backup\Backup_Storage'                   => __DIR__ . '/backup/class-backup-storage.php',
	'calmpress\backup\Backup_Section'                   => __DIR__ . '/backup/class-backup-section.php',
	'calmpress\backup\Backup_Section_Already_Exists_Exception' => __DIR__ . '/backup/class-backup-section-already-exists-exception.php',
	'calmpress\backup\Backup_Section_Identity'          => __DIR__ . '/backup/class-backup-section-identity.php',
	'calmpress\backup\Local_Backup_Section'             => __DIR__ . '/backup/class-local-backup-section.php',
	'calmpress\backup\Local_Temporary_Backup_Section'   => __DIR__ . '/backup/class-local-temporary-backup-section.php',
	'calmpress\backup\Backup_Container'                 => __DIR__ . '/backup/class-backup-container.php',
	'calmpress\backup\Local_Backup_Storage'             => __DIR__ . '/backup/class-local-backup-storage.php',
	'calmpress\backup\Utils'                            => __DIR__ . '/backup/class-utils.php',
	'calmpress\backup\Restore_Exception'                => __DIR__ . '/backup/class-restore-exception.php',
	'calmpress\backup\Engine_Specific_Backup'           => __DIR__ . '/backup/class-engine-specific-backup.php',
	'calmpress\backup\Core_Backup_Engine'               => __DIR__ . '/backup/class-core-backup-engine.php',
	'calmpress\backup\Temporary_Backup_Section'         => __DIR__ . '/backup/class-temporary-backup-section.php',
	'calmpress\calmpress\Paths'                         => __DIR__ . '/calmpress/class-paths.php',
	'calmpress\calmpress\Timeout_Exception'             => __DIR__ . '/calmpress/class-timeout-exception.php',
	'calmpress\wp_config\wp_config'                     => __DIR__ . '/wp_config/class-wp_config.php',
	'calmpress\object_cache\Session_Memory'             => __DIR__ . '/object-cache/class-session-memory.php',
	'calmpress\object_cache\Invalid_Argument_Exception' => __DIR__ . '/object-cache/class-invalid-argument-exception.php',
	'calmpress\object_cache\Psr16_Parameter_Utils'      => __DIR__ . '/object-cache/trait-psr16-parameter-utils.php',
	'calmpress\object_cache\Chained_Caches'             => __DIR__ . '/object-cache/class-chained-caches.php',
	'calmpress\object_cache\Utils'                      => __DIR__ . '/object-cache/class-utils.php',
	'calmpress\opcache\Opcache'                         => __DIR__ . '/opcache/class-opcache.php',
	'calmpress\opcache\Stats'                           => __DIR__ . '/opcache/class-stats.php',
	'calmpress\object_cache\PHP_File'                   => __DIR__ . '/object-cache/class-php-file.php',
	'calmpress\object_cache\File'                       => __DIR__ . '/object-cache/class-file.php',
	'calmpress\object_cache\Null_Cache'                 => __DIR__ . '/object-cache/class-null-cache.php',
	'calmpress\calmpress\Maintenance_Mode'              => __DIR__ . '/calmpress/class-maintenance-mode.php',
	'calmpress\calmpress\Safe_Mode'                     => __DIR__ . '/calmpress/class-safe-mode.php',
	'calmpress\user\Switch_User'                        => __DIR__ . '/user/class-switch-user.php',
	'calmpress\logger\Logger'                           => __DIR__ . '/logger/class-logger.php',
	'calmpress\logger\File_Logger'                      => __DIR__ . '/logger/class-file-logger.php',
	'calmpress\logger\Controller'                       => __DIR__ . '/logger/class-controller.php',
	'calmpress\logger\Log_Emails'                       => __DIR__ . '/logger/class-log-emails.php',
	'calmpress\observer\Observer'                       => __DIR__ . '/observer/class-observer.php',
	'calmpress\observer\Observer_Collection'            => __DIR__ . '/observer/class-observer-collection.php',
	'calmpress\observer\Static_Observer_Collection'     => __DIR__ . '/observer/trait-static-observer-collection.php',
	'calmpress\observer\Static_Progress_Observer_Collection' => __DIR__ . '/observer/trait-static-progress-observer-collection.php',
	'calmpress\observer\Static_Mutation_Observer_Collection' => __DIR__ . '/observer/trait-static-mutation-observer-collection.php',
	'calmpress\observer\Static_Mutation_By_Ref_Observer_Collection' => __DIR__ . '/observer/trait-static-mutation-by-ref-observer-collection.php',
	'calmpress\observer\No_Parameters_Progress_Observer' => __DIR__ . '/observer/class-no-parameters-progress-observer.php',
	'calmpress\observer\No_Parameters_Progress_Observer_Collection' => __DIR__ . '/observer/trait-no-parameters-progress-observer-collection.php',
	'calmpress\email\Email'                             => __DIR__ . '/email/class-email.php',
	'calmpress\email\Email_Mutator'                     => __DIR__ . '/email/class-email-mutator.php',
	'calmpress\email\Email_Address'                     => __DIR__ . '/email/class-email-address.php',
	'calmpress\email\Email_Attachment'                  => __DIR__ . '/email/class-email-attachment.php',
	'calmpress\email\Email_Attachment_File'             => __DIR__ . '/email/class-email-attachment-file.php',
	'calmpress\email\Email_Attachment_Attachment'       => __DIR__ . '/email/class-email-attachment-attachment.php',
	'calmpress\email\User_Email_Change_Verification_Email' => __DIR__ . '/email/class-user-email-change-verification-email.php',
	'calmpress\email\User_Email_Change_Verification_Email_Mutator' => __DIR__ . '/email/class-user-email-change-verifification-email-mutator.php',
	'calmpress\email\Email_Send_Abort_Mutator'          => __DIR__ . '/email/class-email-send-abort-mutator.php',
	'calmpress\email\User_Email_Change_Undo_Email'      => __DIR__ . '/email/class-user-email-change-undo-email.php',
	'calmpress\email\User_Email_Change_Undo_Email_Mutator' => __DIR__ . '/email/class-user-email-change-undo-email-mutator.php',
	'calmpress\email\Installer_Email_Verification_Email' => __DIR__ . '/email/class-installer-email-verification-email.php',
	'calmpress\email\Installer_Email_Verification_Email_Mutator' => __DIR__ . '/email/class-installer-email-verification-email-mutator.php',
	'calmpress\email\User_One_Time_Password_Email'      => __DIR__ . '/email/class-user-one-time-password-email.php',
	'calmpress\email\User_One_Time_Password_Email_Mutator' => __DIR__ . '/email/class-user-one-time-password-email-mutator.php',
	'calmpress\email\User_Invitation_Email'               => __DIR__ . '/email/class-user-invitation-email.php',
	'calmpress\email\User_Invitation_Email_Mutator'       => __DIR__ . '/email/class-user-invitation-email-mutator.php',
	'calmpress\email\User_Account_Activated_Email'        => __DIR__ . '/email/class-user-account-activated-email.php',
	'calmpress\email\User_Account_Activated_Email_Mutator' => __DIR__ . '/email/class-user-account-activated-email-mutator.php',
	'calmpress\email\Existing_User_Invitation_To_Site_Email'         => __DIR__ . '/email/class-existing-user-invitation-to-site-email.php',
	'calmpress\email\Existing_User_Invitation_To_Site_Email_Mutator' => __DIR__ . '/email/class-existing-user-invitation-to-site-email-mutator.php',
	'calmpress\email\Site_Invitation_Accepted_Email'                 => __DIR__ . '/email/class-site-invitation-accepted-email.php',
	'calmpress\email\Site_Invitation_Accepted_Email_Mutator'         => __DIR__ . '/email/class-site-invitation-accepted-email-mutator.php',
	'calmpress\email\Site_Invitation_Declined_Email'                 => __DIR__ . '/email/class-site-invitation-declined-email.php',
	'calmpress\email\Site_Invitation_Declined_Email_Mutator'         => __DIR__ . '/email/class-site-invitation-declined-email-mutator.php',
	'calmpress\email\User_Left_Site_Email'                            => __DIR__ . '/email/class-user-left-site-email.php',
	'calmpress\email\User_Left_Site_Email_Mutator'                    => __DIR__ . '/email/class-user-left-site-email-mutator.php',
	'calmpress\email\Abort_Send_Exception'              => __DIR__ . '/email/class-abort-send-exception.php',
	'calmpress\email\Email_To_User'                     => __DIR__ . '/email/trait-email-to-user.php',
	'calmpress\email\Email_Settings'                    => __DIR__ . '/email/class-email-settings.php',
	'calmpress\utils\Decryption_Result'                 => __DIR__ . '/utils/class-decryption-result.php',
	'calmpress\webauthn\User_Of_Device'                 => __DIR__ . '/webauthn/class-user-of-device.php',
	'calmpress\webauthn\Devices_Of_User'                => __DIR__ . '/webauthn/class-devices-of-user.php',
	'calmpress\QR\Utils'                                => __DIR__ . '/qr/class-utils.php',
	'calmpress\markdown\Utils'                          => __DIR__ . '/markdown/class-utils.php',
	'calmpress\comments\Comment_Syntax_Help_Item'       => __DIR__ . '/comments/class-comment-syntax-help-item.php',
	'calmpress\comments\Comment_Syntax_Help_Item_Collection_Mutator' => __DIR__ . '/comments/class-comment-syntax-help-item-collection-mutator.php',
	'calmpress\comments\Comment_Syntax_Help_Item_Collection' => __DIR__ . '/comments/class-comment-syntax-help-item-collection.php',
	'calmpress\comments\Functions'                      => __DIR__ . '/comments/class-functions.php',
	'Psr\SimpleCache\CacheInterface'                    => ABSPATH . 'wp-includes/Psr/SimpleCache/CacheInterface.php',
	'Psr\SimpleCache\CacheException'                    => ABSPATH . 'wp-includes/Psr/SimpleCache/CacheException.php',
	'Psr\SimpleCache\InvalidArgumentException'          => ABSPATH . 'wp-includes/Psr/SimpleCache/InvalidArgumentException.php',
];

spl_autoload_register(
	function ( string $classname ) {
		if ( isset( MAP[ $classname ] ) ) {
			require MAP[ $classname ];
		}
	}
);
