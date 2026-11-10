<?php
/**
 * Access tab: which administrators may use Baza Helper.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$baza_helper_access = \BazaHelper\Access::settings();
$baza_helper_admins = \BazaHelper\Access::administrators();
$baza_helper_me     = get_current_user_id();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools" data-site-tools-section="access" data-site-tools-action="baza_helper_access_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Who can use the plugin', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field(
				'baza_helper_access',
				'mode',
				__( 'Access', 'baza-helper' ),
				$baza_helper_access['mode'],
				'select',
				array(
					'all'      => __( 'Allowed: every administrator', 'baza-helper' ),
					'selected' => __( 'Only the administrators chosen below', 'baza-helper' ),
				)
			);
			?>
		</div>
		<div class="baza-helper-access-list">
			<?php foreach ( $baza_helper_admins as $baza_helper_id => $baza_helper_label ) : ?>
				<label>
					<input type="checkbox" name="baza_helper_access[users][]" value="<?php echo esc_attr( (string) $baza_helper_id ); ?>"<?php checked( in_array( $baza_helper_id, $baza_helper_access['users'], true ) || $baza_helper_me === $baza_helper_id ); ?><?php disabled( $baza_helper_me === $baza_helper_id ); ?>>
					<?php echo esc_html( $baza_helper_label ); ?>
					<?php if ( $baza_helper_me === $baza_helper_id ) : ?>
						<em><?php esc_html_e( '(you, always kept)', 'baza-helper' ); ?></em>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
		</div>
		<p class="description"><?php esc_html_e( 'Administrators who are not allowed do not see the Baza Helper menu and cannot run any of its actions. You cannot lock yourself out: the person saving is always kept.', 'baza-helper' ); ?></p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: PHP constant definition. */
				esc_html__( 'If access is ever lost, add %s to wp-config.php to give every administrator access again.', 'baza-helper' ),
				'<code>define( \'BAZA_HELPER_ACCESS_ALL\', true );</code>'
			);
			?>
		</p>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Who can use each tool', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'A tool can be kept to some of the administrators. The others do not see its tab in the menu and cannot run its actions. Tools left on "Everybody the plugin is open to" follow the setting above.', 'baza-helper' ); ?></p>
		<div class="baza-helper-access-modules">
			<?php
			$baza_helper_all_modules = \BazaHelper\Modules::all();
			foreach ( array_keys( \BazaHelper\Access::prefixes() ) as $baza_helper_key ) :
				if ( ! isset( $baza_helper_all_modules[ $baza_helper_key ] ) ) {
					continue;
				}
				$baza_helper_list = $baza_helper_access['modules'][ $baza_helper_key ] ?? array();
				$baza_helper_name = 'baza_helper_access[modules][' . $baza_helper_key . ']';
				?>
				<div class="baza-helper-access-module">
					<div class="baza-helper-access-module-head">
						<strong><?php echo esc_html( $baza_helper_all_modules[ $baza_helper_key ]['title'] ); ?></strong>
						<select name="<?php echo esc_attr( $baza_helper_name ); ?>[mode]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name of a tool. */ __( 'Who can use %s', 'baza-helper' ), $baza_helper_all_modules[ $baza_helper_key ]['title'] ) ); ?>">
							<option value="all"<?php selected( ! $baza_helper_list ); ?>><?php esc_html_e( 'Everybody the plugin is open to', 'baza-helper' ); ?></option>
							<option value="selected"<?php selected( (bool) $baza_helper_list ); ?>><?php esc_html_e( 'Only the administrators chosen', 'baza-helper' ); ?></option>
						</select>
					</div>
					<div class="baza-helper-access-admins">
						<?php foreach ( $baza_helper_admins as $baza_helper_id => $baza_helper_label ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $baza_helper_name ); ?>[users][]" value="<?php echo esc_attr( (string) $baza_helper_id ); ?>"<?php checked( in_array( $baza_helper_id, $baza_helper_list, true ) ); ?>>
								<?php echo esc_html( $baza_helper_label ); ?>
								<?php if ( $baza_helper_me === $baza_helper_id ) : ?>
									<em><?php esc_html_e( '(you, always kept)', 'baza-helper' ); ?></em>
								<?php endif; ?>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'When the plugin is deleted', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<input type="hidden" name="baza_helper_access[delete_data]" value="0">
			<?php baza_helper_site_tool_field( 'baza_helper_access', 'delete_data', __( 'Delete all Baza Helper data when the plugin is deleted', 'baza-helper' ), $baza_helper_access['delete_data'], 'checkbox' ); ?>
		</div>
		<p class="description"><?php esc_html_e( 'Settings, redirect rules and the 404 list, backups saved on this server, generated images and caches, and per-page SEO fields are removed. Posts, pages, media files you uploaded and the theme’s own settings are never touched. Deactivating the plugin removes nothing.', 'baza-helper' ); ?></p>
	</div>
</div>
