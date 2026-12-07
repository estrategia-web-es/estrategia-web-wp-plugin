<?php
/**
 * HTML template for the notifications. Simple on purpose: tables and inline
 * styles, which is the only thing every email client respects.
 *
 * 2.27.0: the site's logo centred on top (a PNG copy, Email_Look::logo_url()),
 * a thin band and the links in the theme's main colour, and a footer with the
 * site's name, the footer text of Settings and the site's address. Nothing to
 * configure (includes/class-email-look.php says where each thing comes from).
 *
 * A site replaces it without touching the plugin by copying it to
 * <theme>/estrategia-web-forms/email.php (works in the child or the parent).
 *
 * Available variables:
 * @var string $content_html Notification body already converted to HTML and escaped.
 * @var string $subject      Subject, plain text.
 * @var string $site_name    Site name, plain text.
 * @var string $footer       Footer configured in Settings (plain text, may be empty).
 * @var string $lang         Language of the submission.
 * @var string $logo_url     2.27.0: the logo as PNG, or '' (then the name is written).
 * @var string $accent       2.27.0: the theme's main colour, #rrggbb (#1e1e1e without one).
 * @var string $home_url     2.27.0: the site's address.
 *
 * The trap: whatever is written here goes out in ALL the site's
 * notifications, in every language. A new fixed text goes with esc_html__()
 * and its entry in the .pot, or the English acknowledgement will carry a
 * Spanish footer.
 */

defined( 'ABSPATH' ) || exit;

$logo_url = isset( $logo_url ) ? (string) $logo_url : '';
$accent   = isset( $accent ) ? (string) $accent : '#1e1e1e';
$home_url = isset( $home_url ) ? (string) $home_url : home_url( '/' );
$domain   = (string) preg_replace( '#^https?://(www\.)?|/$#', '', $home_url );
$font     = 'Arial,Helvetica,sans-serif';
?>
<!doctype html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', $lang ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $subject ); ?></title>
<style>a { color: <?php echo esc_html( $accent ); ?>; }</style>
</head>
<body style="margin:0;padding:0;background:#f4f4f4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;">
	<tr>
		<td align="center" style="padding:24px 12px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:6px;border-top:4px solid <?php echo esc_attr( $accent ); ?>;">
				<tr>
					<td align="center" style="padding:28px 24px 8px;font-family:<?php echo esc_attr( $font ); ?>;">
						<a href="<?php echo esc_url( $home_url ); ?>" style="text-decoration:none;color:<?php echo esc_attr( $accent ); ?>;">
						<?php if ( '' !== $logo_url ) : ?>
							<img src="<?php echo esc_url( $logo_url ); ?>" width="240" alt="<?php echo esc_attr( $site_name ); ?>" style="display:block;width:240px;max-width:100%;height:auto;border:0;">
						<?php else : ?>
							<span style="font-size:22px;font-weight:bold;"><?php echo esc_html( $site_name ); ?></span>
						<?php endif; ?>
						</a>
					</td>
				</tr>
				<tr>
					<td style="padding:16px 32px 28px;font-family:<?php echo esc_attr( $font ); ?>;font-size:15px;line-height:1.55;color:#1e1e1e;">
						<?php echo wp_kses_post( $content_html ); ?>
					</td>
				</tr>
				<tr>
					<td align="center" style="padding:18px 32px 24px;font-family:<?php echo esc_attr( $font ); ?>;font-size:12px;line-height:1.5;color:#757575;border-top:1px solid #e5e5e5;">
						<strong style="color:#1e1e1e;"><?php echo esc_html( $site_name ); ?></strong>
						<?php if ( '' !== $footer ) : ?>
							<br><?php echo nl2br( esc_html( $footer ), false ); ?>
						<?php endif; ?>
						<br><a href="<?php echo esc_url( $home_url ); ?>" style="color:<?php echo esc_attr( $accent ); ?>;text-decoration:none;"><?php echo esc_html( $domain ); ?></a>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
