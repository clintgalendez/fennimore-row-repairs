<?php
/**
 * Server render for the repair lookup block. view.js enhances it.
 *
 * @package FennimoreRepairs
 */

defined( 'ABSPATH' ) || exit;

$fennimore_wrapper = get_block_wrapper_attributes(
	array(
		'class'         => 'frr-lookup',
		'data-endpoint' => esc_url_raw( rest_url( 'fennimore/v1/lookup' ) ),
		'data-token'    => \FennimoreRepairs\Lookup::token(),
	)
);
?>
<div <?php echo $fennimore_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes(). ?>>
	<form class="frr-lookup__form" novalidate hidden>
		<div class="frr-field">
			<label class="frr-field__label" for="frr-code"><?php esc_html_e( 'Ticket number', 'fennimore-repairs' ); ?></label>
			<p class="frr-field__hint" id="frr-code-hint"><?php esc_html_e( 'On the stub we gave you. It starts with FR, e.g. FR-7K3Q-92MD.', 'fennimore-repairs' ); ?></p>
			<input class="frr-field__input frr-field__input--code" id="frr-code" name="code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="14" aria-describedby="frr-code-hint frr-code-error">
			<p class="frr-field__error" id="frr-code-error" hidden></p>
		</div>
		<div class="frr-field">
			<label class="frr-field__label" for="frr-last4"><?php esc_html_e( 'Last four digits of your phone number', 'fennimore-repairs' ); ?></label>
			<p class="frr-field__hint" id="frr-last4-hint"><?php esc_html_e( 'The number you gave us at the counter.', 'fennimore-repairs' ); ?></p>
			<input class="frr-field__input frr-field__input--digits" id="frr-last4" name="last4" type="text" inputmode="numeric" autocomplete="off" maxlength="4" aria-describedby="frr-last4-hint frr-last4-error">
			<p class="frr-field__error" id="frr-last4-error" hidden></p>
		</div>
		<button class="frr-lookup__submit" type="submit"><?php esc_html_e( 'Check my repair', 'fennimore-repairs' ); ?></button>
	</form>
	<div class="frr-lookup__result" aria-live="polite"></div>
	<p class="frr-lookup__nojs">
		<?php esc_html_e( 'The status check needs JavaScript. Phone us on 01632 960418 with your ticket number and we will tell you where it is.', 'fennimore-repairs' ); ?>
	</p>
</div>
