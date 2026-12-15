<?php
/**
 * The consent banner. A theme replaces it with its own perysee/consent-banner.php.
 *
 * Keep in a replacement: the id perysee-consent and the hidden attribute (the script shows the banner), and one
 * element with data-perysee-consent="granted" and one with data-perysee-consent="denied". Make both choices equally
 * easy to see and to reach.
 *
 * @package Perysee
 *
 * @var array  $texts    {title, text, accept, refuse, more, privacy_url}, not escaped.
 * @var string $position bar, left or right.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="perysee-consent" class="perysee-consent perysee-consent--<?php echo esc_attr( $position ); ?>" role="dialog" aria-modal="false" aria-labelledby="perysee-consent-title" aria-describedby="perysee-consent-text" tabindex="-1" hidden>
	<div class="perysee-consent__body">
		<p id="perysee-consent-title" class="perysee-consent__title"><?php echo esc_html( $texts['title'] ); ?></p>
		<p id="perysee-consent-text" class="perysee-consent__text"><?php echo esc_html( $texts['text'] ); ?>
			<?php if ( '' !== $texts['privacy_url'] ) : ?>
				<a class="perysee-consent__more" href="<?php echo esc_url( $texts['privacy_url'] ); ?>"><?php echo esc_html( $texts['more'] ); ?></a>
			<?php endif; ?>
		</p>
	</div>
	<div class="perysee-consent__actions">
		<button type="button" class="perysee-consent__button" data-perysee-consent="denied"><?php echo esc_html( $texts['refuse'] ); ?></button>
		<button type="button" class="perysee-consent__button" data-perysee-consent="granted"><?php echo esc_html( $texts['accept'] ); ?></button>
	</div>
</div>
