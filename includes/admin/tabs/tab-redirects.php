<?php
/**
 * Redirects tab: rules, the 404 monitor, import / export and settings.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Redirects;

Redirects::install();
$baza_helper_rd     = Redirects::settings();
$baza_helper_counts = Redirects::counts();
$baza_helper_groups = Redirects::groups();
$baza_helper_codes  = array(
	301 => __( '301 Moved permanently', 'baza-helper' ),
	302 => __( '302 Found (temporary)', 'baza-helper' ),
	303 => __( '303 See other', 'baza-helper' ),
	307 => __( '307 Temporary (keeps method)', 'baza-helper' ),
	308 => __( '308 Permanent (keeps method)', 'baza-helper' ),
	410 => __( '410 Gone', 'baza-helper' ),
	451 => __( '451 Unavailable for legal reasons', 'baza-helper' ),
);
$baza_helper_types  = array(
	'exact'  => __( 'Exact address', 'baza-helper' ),
	'prefix' => __( 'Starts with', 'baza-helper' ),
	'regex'  => __( 'Regular expression', 'baza-helper' ),
);

/**
 * The filter of a list: one icon, and a pop-up with a group of link choices for each filter. What the person chose last time (user meta
 * `baza_helper_filters`, screen `redirects`) is marked; the script reads the marked choices and keeps new ones.
 *
 * @param string                                                         $scope  rules | log.
 * @param array<string,array{0:string,1:array<string,string>}>           $groups Filter name => label and choices (the first choice is the default).
 */
$baza_helper_rd_filterbox = static function ( string $scope, array $groups ): void {
	$on  = false;
	$out = '';
	foreach ( $groups as $name => $group ) {
		$saved = \BazaHelper\Filters::get( 'redirects', $scope . '_' . $name, '', array_map( 'strval', array_keys( $group[1] ) ) );
		$out  .= '<div class="baza-helper-cr-filtergroup" role="group" aria-label="' . esc_attr( $group[0] ) . '"><span class="baza-helper-act-poptitle">' . esc_html( $group[0] ) . '</span>';
		$first = (string) array_key_first( $group[1] );
		foreach ( $group[1] as $value => $text ) {
			$active = ( '' === $saved ? $first : $saved ) === (string) $value;
			$on     = $on || ( $active && (string) $value !== $first );
			$out   .= '<a href="#" class="baza-helper-act-opt' . ( $active ? ' is-active' : '' ) . '" data-rd-opt="' . esc_attr( $name ) . '" data-value="' . esc_attr( (string) $value ) . '"><span>' . esc_html( $text ) . '</span></a>';
		}
		$out .= '</div>';
	}
	echo '<div class="baza-helper-act-filterbox" data-rd-filterbox="' . esc_attr( $scope ) . '" data-filter-nonce="' . esc_attr( \BazaHelper\Filters::nonce() ) . '">';
	echo wp_kses( '<button type="button" class="bbc-button baza-helper-act-filterbtn" data-rd-filter-toggle aria-haspopup="true" aria-expanded="false" title="' . esc_attr__( 'Filters', 'baza-helper' ) . '" aria-label="' . esc_attr__( 'Filters', 'baza-helper' ) . '">' . baza_helper_ui_icon( 'filter' ) . '<span class="baza-helper-act-filterdot"' . ( $on ? '' : ' hidden' ) . '></span></button>', baza_helper_allowed_html() );
	echo wp_kses( '<div class="baza-helper-act-pop" role="dialog" aria-label="' . esc_attr__( 'Filters', 'baza-helper' ) . '" hidden>' . $out . '</div></div>', baza_helper_allowed_html() );
};
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-redirects" id="baza-helper-redirects" data-site-tools-section="redirects" data-site-tools-action="baza_helper_redirects_settings">
	<div class="baza-helper-dash-summary">
		<div class="baza-helper-dash-tile"><span><?php esc_html_e( 'Redirects', 'baza-helper' ); ?></span><strong data-rd-count="rules"><?php echo esc_html( baza_helper_number( $baza_helper_counts['rules'] ) ); ?></strong></div>
		<div class="baza-helper-dash-tile"><span><?php esc_html_e( 'Times used', 'baza-helper' ); ?></span><strong data-rd-count="hits"><?php echo esc_html( baza_helper_number( $baza_helper_counts['hits'] ) ); ?></strong></div>
		<div class="baza-helper-dash-tile<?php echo $baza_helper_counts['missing'] ? ' is-notice' : ''; ?>"><span><?php esc_html_e( 'Missing addresses seen', 'baza-helper' ); ?></span><strong data-rd-count="missing"><?php echo esc_html( baza_helper_number( $baza_helper_counts['missing'] ) ); ?></strong></div>
	</div>

	<?php
	// The important first: what is missing now (and the warning about Google's bots), then the redirects, then the rest in tabs of their own.
	$baza_helper_rd_tabs = array(
		'log'      => __( 'Missing addresses (404)', 'baza-helper' ),
		'rules'    => __( 'Redirects', 'baza-helper' ),
		'check'    => __( 'Check the redirects', 'baza-helper' ),
		'tools'    => __( 'Import and export', 'baza-helper' ),
		'settings' => __( 'Settings', 'baza-helper' ),
	);
	$baza_helper_rd_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'log'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the tab shown.
	$baza_helper_rd_view = isset( $baza_helper_rd_tabs[ $baza_helper_rd_view ] ) ? $baza_helper_rd_view : 'log';
	?>
	<div class="baza-helper-cr-bar baza-helper-rd-bar">
		<div class="baza-helper-cr-tabs" role="tablist">
			<?php foreach ( $baza_helper_rd_tabs as $baza_helper_rd_slug => $baza_helper_rd_name ) : ?>
				<a role="tab" href="<?php echo esc_url( add_query_arg( array( 'page' => 'baza-helper', 'section' => 'redirects', 'view' => $baza_helper_rd_slug ), admin_url( 'admin.php' ) ) ); ?>" class="<?php echo $baza_helper_rd_slug === $baza_helper_rd_view ? 'is-active' : ''; ?>" aria-selected="<?php echo $baza_helper_rd_slug === $baza_helper_rd_view ? 'true' : 'false'; ?>" data-rd-tab="<?php echo esc_attr( $baza_helper_rd_slug ); ?>"><?php echo esc_html( $baza_helper_rd_name ); ?></a>
			<?php endforeach; ?>
		</div>
	</div>


	<section class="baza-helper-rd-panel" role="tabpanel" data-rd-panel="rules"<?php echo 'rules' === $baza_helper_rd_view ? '' : ' hidden'; ?>>
	<div class="baza-helper-ui-card" id="baza-helper-rd-form-card">
		<h3 data-rd-form-title><?php esc_html_e( 'Add a redirect', 'baza-helper' ); ?></h3>
		<div class="baza-helper-rd-form" data-rd-form>
			<label class="baza-helper-rd-field"><span><?php esc_html_e( 'From (address on this site)', 'baza-helper' ); ?></span><input type="text" data-rd-field="source" placeholder="/old-page/"></label>
			<label class="baza-helper-rd-field"><span><?php esc_html_e( 'To', 'baza-helper' ); ?></span><input type="text" data-rd-field="target" placeholder="/new-page/ or https://example.com/"></label>
			<label class="baza-helper-rd-field"><span><?php esc_html_e( 'Match', 'baza-helper' ); ?></span>
				<select data-rd-field="match_type"><?php foreach ( $baza_helper_types as $baza_helper_v => $baza_helper_t ) : ?><option value="<?php echo esc_attr( $baza_helper_v ); ?>"><?php echo esc_html( $baza_helper_t ); ?></option><?php endforeach; ?></select>
			</label>
			<label class="baza-helper-rd-field"><span><?php esc_html_e( 'Answer', 'baza-helper' ); ?></span>
				<select data-rd-field="code"><?php foreach ( $baza_helper_codes as $baza_helper_v => $baza_helper_t ) : ?><option value="<?php echo esc_attr( (string) $baza_helper_v ); ?>"><?php echo esc_html( $baza_helper_t ); ?></option><?php endforeach; ?></select>
			</label>
			<label class="baza-helper-rd-field"><span><?php esc_html_e( 'Group (optional)', 'baza-helper' ); ?></span><input type="text" data-rd-field="group_name" maxlength="60" list="baza-helper-rd-groups"></label>
			<datalist id="baza-helper-rd-groups"><?php foreach ( $baza_helper_groups as $baza_helper_g ) : ?><option value="<?php echo esc_attr( $baza_helper_g ); ?>"><?php endforeach; ?></datalist>
		</div>
		<p class="description"><?php esc_html_e( 'A regular expression is matched against the address path; use $1, $2 in the target for the captured parts, for example from ^/blog/(.*)$ to /news/$1.', 'baza-helper' ); ?></p>
		<div class="baza-helper-rd-actions">
			<button type="button" class="bbc-button bbc-button-primary" data-rd-save><?php esc_html_e( 'Add redirect', 'baza-helper' ); ?></button>
			<button type="button" class="bbc-button" data-rd-cancel hidden><?php esc_html_e( 'Cancel', 'baza-helper' ); ?></button>
		</div>
	</div>

	<div class="baza-helper-ui-card" data-rd-card="rules">
		<div class="baza-helper-diag-head">
			<h3><?php esc_html_e( 'Redirects', 'baza-helper' ); ?></h3>
			<div class="baza-helper-rd-bulk">
				<?php // The actions for the ticked rows: one icon and a pop-up of links (the behaviour of the filter icon, `data-fb` in toast.js). ?>
				<div class="baza-helper-act-filterbox" data-fb>
					<button type="button" class="bbc-button baza-helper-act-filterbtn" data-fb-toggle aria-haspopup="true" aria-expanded="false" title="<?php esc_attr_e( 'With selected…', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'With selected…', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'more' ), baza_helper_allowed_html() ); ?></button>
					<div class="baza-helper-act-pop" role="dialog" aria-label="<?php esc_attr_e( 'Apply to the selected', 'baza-helper' ); ?>" hidden>
						<span class="baza-helper-act-poptitle"><?php esc_html_e( 'With selected…', 'baza-helper' ); ?></span>
						<a href="#" class="baza-helper-act-opt" data-rd-bulk-op="enable"><span><?php esc_html_e( 'Turn on', 'baza-helper' ); ?></span></a>
						<a href="#" class="baza-helper-act-opt" data-rd-bulk-op="disable"><span><?php esc_html_e( 'Turn off', 'baza-helper' ); ?></span></a>
						<a href="#" class="baza-helper-act-opt" data-rd-bulk-op="delete"><span><?php esc_html_e( 'Delete', 'baza-helper' ); ?></span></a>
					</div>
				</div>
			</div>
		</div>
		<div class="baza-helper-diag-filters baza-helper-rd-filters">
				<input type="search" class="baza-helper-rd-search" data-rd-filter="search" placeholder="<?php esc_attr_e( 'Search', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'Search redirects', 'baza-helper' ); ?>">
				<?php
				$baza_helper_rd_groups = array(
					'code'   => array( __( 'Answer', 'baza-helper' ), array( '' => __( 'Any answer', 'baza-helper' ) ) + array_map( static fn( $c ) => substr( $c, 0, 3 ), $baza_helper_codes ) ),
					'type'   => array( __( 'Match', 'baza-helper' ), array( '' => __( 'Any match', 'baza-helper' ) ) + $baza_helper_types ),
					'status' => array(
						__( 'Status', 'baza-helper' ),
						array(
							''    => __( 'Any status', 'baza-helper' ),
							'on'  => __( 'On', 'baza-helper' ),
							'off' => __( 'Off', 'baza-helper' ),
						),
					),
				);
				if ( $baza_helper_groups ) {
					$baza_helper_rd_groups['group'] = array( __( 'Group', 'baza-helper' ), array( '' => __( 'Any group', 'baza-helper' ) ) + array_combine( $baza_helper_groups, $baza_helper_groups ) );
				}
				$baza_helper_rd_filterbox( 'rules', $baza_helper_rd_groups );
				?>
			</div>
		<div class="baza-helper-rd-scroll"><table class="baza-helper-diag-table baza-helper-rd-table">
			<thead><tr>
				<th class="is-check"><input type="checkbox" data-rd-all aria-label="<?php esc_attr_e( 'Select all', 'baza-helper' ); ?>"></th>
				<th><?php echo esc_html( __( 'From', 'baza-helper' ) . ' / ' . __( 'To', 'baza-helper' ) ); ?></th><th><?php esc_html_e( 'Answer', 'baza-helper' ); ?></th><th class="is-num"><?php esc_html_e( 'Used', 'baza-helper' ); ?></th><th></th>
			</tr></thead>
			<tbody data-rd-rows></tbody>
		</table></div>
		<p class="description" data-rd-empty hidden><?php esc_html_e( 'No redirects match.', 'baza-helper' ); ?></p>
		<?php baza_helper_pager( 'rd-rules' ); ?>
	</div>
	</section>

	<section class="baza-helper-rd-panel" role="tabpanel" data-rd-panel="log"<?php echo 'log' === $baza_helper_rd_view ? '' : ' hidden'; ?>>
	<div class="baza-helper-ui-card" id="baza-helper-rd-404" data-rd-card="log">
		<div class="baza-helper-diag-head">
			<h3><?php esc_html_e( 'Missing addresses (404)', 'baza-helper' ); ?></h3>
			<div class="baza-helper-diag-filters">
				<?php
				$baza_helper_rd_filterbox(
					'log',
					array(
						'min'  => array(
							__( 'Seen at least', 'baza-helper' ),
							array(
								'1'  => __( 'Any number of times', 'baza-helper' ),
								'3'  => __( '3 or more', 'baza-helper' ),
								'10' => __( '10 or more', 'baza-helper' ),
							),
						),
						'who'  => array( __( 'Who', 'baza-helper' ), array( '' => __( 'Anyone', 'baza-helper' ) ) + \BazaHelper\Redirects\Agents::groups() ),
						'days' => array(
							__( 'Period', 'baza-helper' ),
							array(
								'0'  => __( 'Any time', 'baza-helper' ),
								'1'  => __( 'Last day', 'baza-helper' ),
								'7'  => __( 'Last week', 'baza-helper' ),
								'30' => __( 'Last month', 'baza-helper' ),
							),
						),
					)
				);
				?>
			</div>
		</div>
		<div class="baza-helper-rd-alert" data-rd-alert role="alert" hidden></div>
		<div class="baza-helper-rd-who-tiles" data-rd-who hidden></div>
		<div class="baza-helper-rd-scroll"><table class="baza-helper-diag-table baza-helper-rd-table">
			<thead><tr><th><?php esc_html_e( 'Address', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Who', 'baza-helper' ); ?></th><th class="is-num"><?php esc_html_e( 'Seen', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Last', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Came from', 'baza-helper' ); ?></th><th></th></tr></thead>
			<tbody data-rd-log-rows></tbody>
		</table></div>
		<p class="description" data-rd-log-empty hidden><?php esc_html_e( 'No missing addresses have been seen. They appear here as visitors and bots ask for pages that do not exist.', 'baza-helper' ); ?></p>
		<?php baza_helper_pager( 'rd-log' ); ?>
		<button type="button" class="bbc-button" data-rd-log-clear><?php esc_html_e( 'Clear the list', 'baza-helper' ); ?></button>
	</div>
	</section>

	<section class="baza-helper-rd-panel" role="tabpanel" data-rd-panel="check"<?php echo 'check' === $baza_helper_rd_view ? '' : ' hidden'; ?>>
	<div class="baza-helper-ui-card" id="baza-helper-rd-audit">
		<h3><?php esc_html_e( 'Check the redirects', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Looks for the same address twice, chains (A to B to C), loops and prefix rules that another rule always catches first.', 'baza-helper' ); ?></p>
		<p><button type="button" class="button" id="baza-helper-rd-audit-run"><?php esc_html_e( 'Check now', 'baza-helper' ); ?></button></p>
		<ul class="baza-helper-diag-log" id="baza-helper-rd-audit-list" hidden></ul>
	</div>
	</section>

	<section class="baza-helper-rd-panel" role="tabpanel" data-rd-panel="tools"<?php echo 'tools' === $baza_helper_rd_view ? '' : ' hidden'; ?>>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Import and export', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Import a CSV (from, to, answer, match, on, group), a JSON export of this tool, or a JSON export of the Redirection plugin.', 'baza-helper' ); ?></p>
		<textarea rows="4" class="baza-helper-menu-code" data-rd-import-text spellcheck="false" placeholder="/old-page/,/new-page/,301,exact"></textarea>
		<div class="baza-helper-rd-actions">
			<input type="file" data-rd-import-file accept=".csv,.json,text/csv,application/json" hidden>
			<button type="button" class="bbc-button" data-rd-import-pick><?php esc_html_e( 'Choose a file', 'baza-helper' ); ?></button>
			<button type="button" class="bbc-button bbc-button-primary" data-rd-import><?php esc_html_e( 'Import', 'baza-helper' ); ?></button>
			<a class="bbc-button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=baza_helper_redirects_export&format=csv' ), 'baza_helper_redirects_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'baza-helper' ); ?></a>
			<a class="bbc-button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=baza_helper_redirects_export&format=json' ), 'baza_helper_redirects_export' ) ); ?>"><?php esc_html_e( 'Export JSON', 'baza-helper' ); ?></a>
		</div>
	</div>
	</section>

	<section class="baza-helper-rd-panel" role="tabpanel" data-rd-panel="settings"<?php echo 'settings' === $baza_helper_rd_view ? '' : ' hidden'; ?>>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Settings', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_redirects', 'auto_slug', __( 'Create a redirect when the address of a published page or post changes', 'baza-helper' ), $baza_helper_rd['auto_slug'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'auto_term', __( 'Create a redirect when the address of a category, tag or other term changes (and of its sub-categories)', 'baza-helper' ), $baza_helper_rd['auto_term'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'ignore_slash', __( 'Ignore a trailing slash', 'baza-helper' ), $baza_helper_rd['ignore_slash'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'ignore_case', __( 'Ignore upper and lower case', 'baza-helper' ), $baza_helper_rd['ignore_case'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'pass_query', __( 'Add the visitor\'s query string to the target', 'baza-helper' ), $baza_helper_rd['pass_query'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'log_404', __( 'Keep a list of missing addresses', 'baza-helper' ), $baza_helper_rd['log_404'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'log_agents', __( 'Note who asks for a missing address (Google, Bing, AI crawlers, scanners, visitors)', 'baza-helper' ), $baza_helper_rd['log_agents'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'log_ip', __( 'Keep the network of the visitor (the address with its last part cut off)', 'baza-helper' ), $baza_helper_rd['log_ip'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'alert_bots', __( 'Warn in the admin bar when Google\'s ad bot or Googlebot finds a missing page', 'baza-helper' ), $baza_helper_rd['alert_bots'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'alert_mail', __( 'Also send the administrator an e-mail (once an hour for one address)', 'baza-helper' ), $baza_helper_rd['alert_mail'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'log_days', __( 'Forget missing addresses after (days)', 'baza-helper' ), $baza_helper_rd['log_days'], 'number' );
			baza_helper_site_tool_field( 'baza_helper_redirects', 'ignore_paths', __( 'Never list addresses containing (one per line)', 'baza-helper' ), $baza_helper_rd['ignore_paths'], 'textarea' );
			?>
		</div>
	</div>
	</section>
</div>
