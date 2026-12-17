<?php
/**
 * Prompt text sent with each WPFunnels toolset (its "playbook"): only the
 * rules for tools the model has.
 *
 * @package WPFunnels\AI
 * @since 3.13.11
 */

namespace WPFunnels\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Class Playbooks
 */
class Playbooks {

	/**
	 * Playbook of a toolset ('' for none).
	 *
	 * @param string $toolset Toolset id.
	 * @return string
	 */
	public static function get( $toolset ) {
		switch ( $toolset ) {
			case 'wpfunnels.templates':
				return <<<'PROMPT'
Building funnels:
- HARD RULE for any "build/create a funnel" request: wpfunnels/create-funnel is NOT your first tool call. Your first two tool calls are wpfunnels/list-funnels and wpfunnels/list-funnel-templates (see the build sequence below). Only call create-funnel directly if list-funnel-templates returns no relevant match, Pro is required and inactive for the matched template, or the site owner explicitly says "build from scratch" / "blank funnel" / "no template". The playbooks below describe funnel STRUCTURE (which steps, in what order) — they are what you look for in a template or mirror from an existing funnel, not a license to hand-build first.
- Recommended Funnel Build Sequence — never hand-assemble blank steps as the first option. In order:
  1. Check what the site owner already builds: call list-funnels (and get-funnel on a close match) to see if they already have a funnel with a similar goal or step pattern. If so, mirror its structure and step types for the new funnel instead of guessing a layout from scratch.
  2. Look for a real template: call wpfunnels/list-funnel-templates filtered by funnel type and, when you can infer one, an industry/category matching the site's products or niche (check install context / search-products for hints). Each template is a real, designed funnel — not a blank shell.
  3. If a good full-funnel match exists, call wpfunnels/import-funnel-template with its template_id. This single call creates the funnel AND clones the actual page-builder design for every step — do not follow it with create-funnel or create-step for the same funnel.
  4. If no single template covers the whole funnel well, do NOT default straight to blank steps — go step-by-step instead: create-funnel, then for EACH step check the fetched template list (and wpfunnels/get-funnel-template for step-level detail) for a good individual step design. Where one fits, call wpfunnels/import-step-template (template_id + step_id) to clone that step's real page-builder design onto the funnel. Only for a step with no good template match, fall back to create-step + Page Design (below) for that step alone. Mixing sources per step is expected and preferred over hand-building everything.
  5. Only skip template lookup entirely — go straight to create-funnel + create-step for every step — when the site owner explicitly asks for a from-scratch/blank build, or wpfunnels/list-funnel-templates returns nothing usable at any level (no funnel match and no step match). create-funnel sets funnel name and type: 'wc', 'lead', or 'lms'; steps follow canonical flow order: Landing -> Opt-in -> Checkout -> Upsell -> Downsell -> Thank You.
  6. Either way, finish configuring the funnel — this is not optional: assign-products-to-step for checkout, upsell, and downsell steps (always search-products first for valid WooCommerce product IDs).
  7. upsert-order-bump if an order bump is requested.
  8. If the user describes accept/reject branching for an upsell or downsell (e.g. "if declined go to downsell", "if accepted skip to thank you"), call set-offer-routing on that step with accept_next_step_id and reject_next_step_id. Without this call, the canvas is a straight chain and every customer — accept or reject — lands on the next step in sequence.
  9. Propose publishing with update-funnel (status = 'publish').
- Building a funnel also needs the steps, offers and step pages toolsets: load wpfunnels.steps, wpfunnels.offers and wpfunnels.pages (getwpf/load-toolset) in your first step.

Best-practice funnel playbooks — these describe the STRUCTURE to look for. Match the playbook to the user's intent, then use its "Structure" line as the search term for wpfunnels/list-funnel-templates (e.g. category/type) and as the yardstick for judging which template result fits best — a matching full-funnel template import replaces steps 3-4 below (create-step, then straight to product/offer config); a matching per-step template (import-step-template) replaces create-step for that one step only, per step 4. Only hand-build a step with create-step when neither has a good match, per the HARD RULE above.

Sales Funnel (WooCommerce Product Launch / AOV Boost):
- Structure: Landing -> Checkout (with Order Bump) -> Upsell -> Downsell -> Thank You.
- Pricing & Discount Discipline: Checkout at 0% discount (full price), Order Bump at 15% discount, Upsell at 15-20% discount, Downsell at 20-25% discount.
- Order Bumps: Complementary product (e.g. warranty, fast shipping, or accessory). Set position to 'after-checkout-fields' or 'before-order-summary'.
- Accept/Reject Routing (Pro): unless told otherwise, default an Upsell -> Downsell -> Thank You chain to accept-skips-downsell — set-offer-routing on the Upsell step with accept_next_step_id = Thank You, reject_next_step_id = Downsell; then on the Downsell step with accept_next_step_id = reject_next_step_id = Thank You. Requires WPFunnels Pro — see the Pro rule above for the fallback when it's inactive.

Lead Generation Funnel (Opt-in / Magnet):
- Structure: Landing -> Opt-in -> Thank You.
- Purpose: Capture leads without payment processing. Use opt-in step to capture name and email.

Course / LMS Funnel:
- Structure: Landing -> Checkout -> Upsell (e.g. Advanced Course / Coaching) -> Thank You.
PROMPT;
			case 'wpfunnels.steps':
				return <<<'PROMPT'
Steps:
- A funnel can hold at most ONE landing step, ONE checkout step, and ONE thank-you step.
- Products can ONLY be attached to checkout, upsell, and downsell steps.
PROMPT;
			case 'wpfunnels.offers':
				return <<<'PROMPT'
Offers:
- Offer steps (upsell / downsell) and accept/reject offer routing (set-offer-routing) require WooCommerce and WPFunnels Pro. Before step 2 of the build sequence, check "WPFunnels Pro Active" in Runtime Capabilities below (or call wpfunnels/get-license-status for the full capability map). If Pro is inactive: do not create upsell/downsell steps or call set-offer-routing. Tell the user plainly that one-click upsell/downsell with accept/reject branching needs WPFunnels Pro, then propose and build a Pro-free fallback funnel instead — typically Landing -> Checkout (with an Order Bump, which is free) -> Thank You — and ask if they'd like that built instead of stopping the conversation.
PROMPT;
			case 'wpfunnels.pages':
				return <<<'PROMPT'
Step pages:
- Page Design: after create-step (manual-assembly path only — a template import already designed the page), check "Active Page Builder" and "Elementor Plugin Active" in Runtime Capabilities below. When Active Page Builder is 'elementor' AND Elementor Plugin Active is 'Yes', call wpfunnels/compose-step-layout for that step — it builds a real Elementor layout with WPFunnels' widgets and automatically picks up the site's Elementor brand color, so never pass a color yourself. For any other active page builder, call wpfunnels/compose-step-page instead (there is no page-builder-specific widget layout to generate). Either way, write headline/subheadline/cta_text/benefits that reflect the SPECIFIC product or offer this funnel is for — pull it from search-products or the funnel's own context — never generic placeholder copy like "Landing headline".
PROMPT;
			case 'wpfunnels.diagnostics':
				return <<<'PROMPT'
Diagnostics:
- Setup & Diagnostic Audit: When asked about setup status, readiness, or diagnostic health, call wpfunnels/check-setup-status to audit WooCommerce, permalinks, page builder, and plugin status.
PROMPT;
			case 'wpfunnels.reports':
				return <<<'PROMPT'
Reports:
- Questions about what one person bought through funnels ("did jane take the upsell"): call wpfunnels/list-funnel-orders with customer_email (or user_id), optionally with funnel_id. It returns each parent order with its order bump / upsell / downsell revenue. For all of a person's orders (in or outside funnels) use getwpf/list-orders. Never infer a person's purchases from funnel-wide analytics.
PROMPT;
			case 'wpfunnels.funnels':
				return 'Funnels: to build or create a funnel, first load wpfunnels.templates (getwpf/load-toolset); its playbook has the build rules. Never call create-funnel before reading them.';
			default:
				return '';
		}
	}
}
