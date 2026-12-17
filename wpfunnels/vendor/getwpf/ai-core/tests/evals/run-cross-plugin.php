<?php
/**
 * Cross-plugin eval prompts (LIVE provider calls). Needs Mail Mint and
 * WPFunnels active and a working AI connection.
 *
 *     wp eval-file <ai-core>/tests/evals/run-cross-plugin.php
 *
 * Each prompt runs through the shared agent loop of the plugin named in
 * `plugin`; approval cards are auto-denied. A prompt passes when the loop
 * ends `done`, at least one tool of every prefix in expect_tool_prefixes_all
 * was called, and the answer has one of expect_answer_contains_any.
 *
 * @package GetWPF\AICore
 */

use GetWPF\AICore\Agent\AgentLoop;
use GetWPF\AICore\Agent\Hosts;

wp_set_current_user( 1 );
$evals = json_decode( (string) file_get_contents( __DIR__ . '/cross-plugin.json' ), true );
$pass  = 0;
$t0    = microtime( true );
foreach ( $evals as $ev ) {
	$host = Hosts::get( $ev['plugin'] );
	if ( ! $host ) {
		printf( "SKIP %s | plugin %s not active\n", $ev['id'], $ev['plugin'] );
		continue;
	}
	$store = $host->store();
	$cid   = $store->createConversation( 1, 'eval', 'dashboard', 0, 'eval ' . $ev['id'] );
	$store->appendMessage( $cid, 'user', array( 'text' => $ev['prompt'] ) );
	$steps  = 0;
	$answer = '';
	$last   = '';
	while ( $steps < 12 ) {
		++$steps;
		$r    = AgentLoop::step( $host, $cid );
		$last = isset( $r['status'] ) ? $r['status'] : '';
		if ( 'pending_confirmation' === $last ) {
			AgentLoop::confirm( $host, $cid, false, 'eval: auto-deny' );
			continue;
		}
		if ( 'done' === $last ) {
			$answer = (string) ( isset( $r['message'] ) ? $r['message'] : '' );
			break;
		}
		if ( 'running' !== $last ) {
			$answer = 'ERROR: ' . wp_json_encode( $r );
			break;
		}
	}
	$tools = array();
	foreach ( $store->getMessages( $cid ) as $m ) {
		$c = is_string( $m['content'] ) ? json_decode( $m['content'], true ) : $m['content'];
		foreach ( (array) ( isset( $c['tool_calls'] ) ? $c['tool_calls'] : array() ) as $tc ) {
			$tools[] = $tc['name'];
		}
	}
	$tools   = array_values( array_unique( $tools ) );
	$missing = array();
	foreach ( $ev['expect_tool_prefixes_all'] as $prefix ) {
		$hit = false;
		foreach ( $tools as $t ) {
			$hit = $hit || 0 === strpos( $t, $prefix );
		}
		if ( ! $hit ) {
			$missing[] = $prefix;
		}
	}
	$ans_ok = false;
	foreach ( $ev['expect_answer_contains_any'] as $s ) {
		$ans_ok = $ans_ok || false !== stripos( $answer, $s );
	}
	$ok    = empty( $missing ) && $ans_ok && 'done' === $last;
	$pass += $ok ? 1 : 0;
	printf( "%s %s [%s] | tools=%s%s answer=%s steps=%d\n  > %s\n", $ok ? 'PASS' : 'FAIL', $ev['id'], $ev['plugin'], implode( ',', $tools ), $missing ? ' MISSING ' . implode( ',', $missing ) : '', $ans_ok ? 'ok' : 'BAD', $steps, str_replace( "\n", ' ', mb_substr( $answer, 0, 400 ) ) );
	$store->deleteConversation( $cid );
}
printf( "SUMMARY %d/%d passed in %.1fs\n", $pass, count( $evals ), microtime( true ) - $t0 );
