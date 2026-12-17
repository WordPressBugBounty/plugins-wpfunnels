<?php
/**
 * AgentLoop — WPFunnels' entry point to the shared ai-core agent loop.
 *
 * The loop itself lives in getwpf/ai-core (GetWPF\AICore\Agent\AgentLoop);
 * WPFunnels' specifics come from CopilotHost. This class keeps the old
 * static API for the legacy wpfunnels/v1/ai/* routes, tests and evals.
 *
 * States returned by step():
 *   running              — tools executed; client should call step() again
 *   pending_confirmation — a tool call awaits user approval (confirm())
 *   done                 — final assistant text produced
 *   rate_limited         — provider throttled this request; client should wait
 *                          `retry_after` seconds and call step() again (same
 *                          turn — nothing was persisted for this attempt)
 *   error                — provider or loop failure (message included)
 *
 * @package WPFunnels\AI
 * @since 3.13.0
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

use GetWPF\AICore\Agent\AgentLoop as CoreLoop;

/**
 * Class AgentLoop
 */
class AgentLoop {

	/**
	 * Maximum autonomous model iterations per turn.
	 */
	public const MAX_STEPS_PER_TURN = 25;

	/**
	 * Run one loop iteration for a conversation.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @param int $user_id         Current user ID. Defaults to get_current_user_id().
	 * @return array
	 */
	public static function step( $conversation_id, $user_id = 0 ) {
		if ( ! class_exists( CoreLoop::class ) ) {
			return self::unavailable();
		}
		return CoreLoop::step( CopilotHost::instance(), (int) $conversation_id, null, (int) $user_id );
	}

	/**
	 * Resolve a pending confirmation: execute or deny queued tool calls.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param int    $user_id         User ID.
	 * @param bool   $approve         Whether approved.
	 * @param string $deny_reason     Optional reason for denial.
	 * @param string $scope           once|conversation|always.
	 * @return array
	 */
	public static function confirm( $conversation_id, $user_id = 0, $approve = true, $deny_reason = '', $scope = 'once' ) {
		if ( ! class_exists( CoreLoop::class ) ) {
			return self::unavailable();
		}
		return CoreLoop::confirm( CopilotHost::instance(), (int) $conversation_id, (bool) $approve, (string) $deny_reason, (string) $scope, (int) $user_id );
	}

	/**
	 * Normalize pending calls for client responses.
	 *
	 * @param mixed $pending Pending array.
	 * @return array
	 */
	public static function pendingForClient( $pending ) {
		if ( ! class_exists( CoreLoop::class ) ) {
			return [];
		}
		return CoreLoop::pendingForClient( CopilotHost::instance(), $pending );
	}

	/**
	 * Error state when ai-core is missing.
	 *
	 * @return array
	 */
	private static function unavailable() {
		return [
			'status'  => 'error',
			'code'    => 'ai_core_missing',
			'message' => __( 'The AI module is not loaded.', 'wpfnl' ),
		];
	}
}
