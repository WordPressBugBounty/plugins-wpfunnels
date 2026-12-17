<?php
/**
 * No-key check of the cross-plugin wiring (no provider calls).
 *
 *     wp eval-file <ai-core>/tests/evals/check-cross-plugin.php
 *
 * Verifies, for each active copilot: the cross-plugin playbook is in the
 * system prompt when both plugins are active, the other plugin's tools are
 * reachable with tool scope "all" and refused with "own", and every eval
 * prompt names an active plugin. Restores the tool scope it changes.
 *
 * @package GetWPF\AICore
 */

use GetWPF\AICore\Agent\CorePrompt;
use GetWPF\AICore\Agent\Hosts;
use GetWPF\AICore\Agent\ToolGateway;
use GetWPF\AICore\Settings\Settings;

wp_set_current_user( 1 );
$ok    = 0;
$fail  = 0;
$check = static function ( $label, $cond ) use ( &$ok, &$fail ) {
	$cond ? ++$ok : ++$fail;
	printf( "%s %s\n", $cond ? 'PASS' : 'FAIL', $label );
};
$hosts = Hosts::all();
$check( 'two copilots registered (' . implode( ',', array_keys( $hosts ) ) . ')', count( $hosts ) >= 2 );
$probe = array(
	'mail-mint' => 'wpfunnels/list-funnels',
	'wpfunnels' => 'mail-mint/list-campaigns',
);
foreach ( $hosts as $slug => $host ) {
	$conv   = array(
		'context_type' => 'dashboard',
		'context_id'   => 0,
	);
	$prompt = CorePrompt::build( $host, $conv, array() );
	$check( "$slug: playbook in prompt", false !== strpos( $prompt, 'Cross-plugin work' ) );
	$other = isset( $probe[ $slug ] ) ? $probe[ $slug ] : '';
	if ( '' === $other || ! wp_get_ability( $other ) ) {
		$check( "$slug: probe ability $other exists", false );
		continue;
	}
	$check( "$slug: may call $other (scope all)", ToolGateway::owns( $host, $other ) );
	$saved = Settings::pluginConfig( $slug );
	Settings::updatePluginConfig( $slug, array( 'tool_scope' => 'own' ) );
	$check( "$slug: refuses $other (scope own)", ! ToolGateway::owns( $host, $other ) );
	$check( "$slug: no playbook (scope own)", false === strpos( CorePrompt::build( $host, $conv, array() ), 'Cross-plugin work' ) );
	$check( "$slug: shared getwpf/ tools kept (scope own)", ToolGateway::owns( $host, 'getwpf/find-person' ) );
	Settings::updatePluginConfig( $slug, array( 'tool_scope' => $saved['tool_scope'] ) );
}
foreach ( json_decode( (string) file_get_contents( __DIR__ . '/cross-plugin.json' ), true ) as $ev ) {
	$check( "eval {$ev['id']}: plugin {$ev['plugin']} active", isset( $hosts[ $ev['plugin'] ] ) );
}
printf( "SUMMARY %d passed, %d failed\n", $ok, $fail );
