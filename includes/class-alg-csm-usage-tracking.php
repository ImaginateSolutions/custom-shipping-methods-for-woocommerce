<?php
/**
 * Shared consent, reporting schedule and contact form for both editions.
 *
 * @package csm
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Alg_CSM_Usage_Tracking {

	const OPTION      = 'alg_wc_csm_allow_usage_tracking';
	const REPORT_ID   = 'alg_wc_csm_usage_installation';
	const EVENT       = 'alg_wc_csm_send_usage_report';
	const INTERVAL     = 'alg_wc_csm_weekly';
	const COUPON_RETRY = 'alg_wc_csm_coupon_retry';

	private $plugin_file;
	private $edition;
	private $version;

	public function __construct( $plugin_file, $edition, $version ) {
		$this->plugin_file = $plugin_file;
		$this->edition      = $edition;
		$this->version      = $version;

		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
		add_action( self::EVENT, array( $this, 'send_report' ) );
		add_action( 'add_option_' . self::OPTION, array( $this, 'consent_changed' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION, array( $this, 'consent_changed' ), 10, 2 );
		add_action( 'delete_option_' . self::OPTION, array( __CLASS__, 'cancel_reports' ) );
		register_deactivation_hook( $plugin_file, array( __CLASS__, 'cancel_reports' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'schedule_report' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_notice_styles' ) );
			add_action( 'admin_notices', array( $this, 'show_notice' ) );
			add_action( 'admin_post_alg_csm_usage_choice', array( $this, 'save_choice' ) );
			add_action( 'admin_post_alg_csm_email_submission', array( $this, 'submit_email' ) );
		}
	}

	public function cron_schedules( $schedules ) {
		$schedules[ self::INTERVAL ] = array(
			'interval' => WEEK_IN_SECONDS,
			'display'  => __( 'Weekly Custom Shipping Methods usage report', 'custom-shipping-methods-for-woocommerce' ),
		);
		return $schedules;
	}

	public function schedule_report() {
		if ( 'yes' === get_option( self::OPTION ) && ! wp_next_scheduled( self::EVENT ) ) {
			// Round simultaneous settings requests to the same first run.
			$now   = time();
			$delay = 5 * MINUTE_IN_SECONDS;
			wp_schedule_event( $now + $delay - ( $now % $delay ), self::INTERVAL, self::EVENT );
		}
	}

	public static function cancel_reports() {
		wp_clear_scheduled_hook( self::EVENT );
	}

	/**
	 * WordPress passes the saved value as the second argument on both option hooks.
	 */
	public function consent_changed( $previous, $choice ) {
		if ( 'yes' === $choice ) {
			$this->schedule_report();
		} else {
			self::cancel_reports();
			delete_option( self::COUPON_RETRY );
		}
	}

	public static function usage_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array();
		}

		return array(
			array(
				'title' => __( 'Usage Tracking', 'custom-shipping-methods-for-woocommerce' ),
				'id'    => 'alg_csm_usage_settings',
				'type'  => 'title',
			),
			array(
				'title'    => __( 'Allow Usage Tracking', 'custom-shipping-methods-for-woocommerce' ),
				'desc'     => __( 'Share basic usage information with Imaginate Solutions to help improve Custom Shipping Methods. Uncheck and save to stop reports.', 'custom-shipping-methods-for-woocommerce' ),
				'id'       => self::OPTION,
				'default'  => 'no',
				'autoload' => false,
				'type'     => 'checkbox',
			),
			array(
				'id'   => 'alg_csm_usage_settings',
				'type' => 'sectionend',
			),
		);
	}

	private static function is_settings_screen() {
		return current_user_can( 'manage_options' ) && 'wc-settings' === self::request_key( $_GET, 'page' ) && 'alg_wc_custom_shipping_methods' === self::request_key( $_GET, 'tab' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page context.
	}

	public function enqueue_notice_styles() {
		if ( self::is_settings_screen() ) {
			wp_enqueue_style(
				'alg-csm-usage-notice',
				plugins_url( 'includes/css/usage-notice.css', $this->plugin_file ),
				array( 'dashicons' ),
				(string) filemtime( __DIR__ . '/css/usage-notice.css' )
			);
		}
	}

	public function show_notice() {
		if ( ! self::is_settings_screen() ) {
			return;
		}
		$choice = get_option( self::OPTION );
		$status = self::request_key( $_GET, 'csm_usage_status' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation.
		if ( 'yes' === $choice && ! $status && 'yes' === get_option( self::COUPON_RETRY ) ) {
			$status = 'coupon_request_error';
		}
		$coupon_error = in_array( $status, array( 'coupon_address_error', 'coupon_request_error' ), true );
		if ( false === $choice || ( 'yes' === $choice && $coupon_error ) ) {
			$this->show_consent_notice( 'yes' === $choice );
		} elseif ( 'yes' === $choice && 'coupon_requested' === $status ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Usage tracking is on. Your coupon request was received. Please check your inbox for the code.', 'custom-shipping-methods-for-woocommerce' ); ?></p>
				<p><a href="<?php echo esc_url( self::settings_url() . '#' . self::OPTION ); ?>"><?php esc_html_e( 'Manage usage tracking', 'custom-shipping-methods-for-woocommerce' ); ?></a></p>
			</div>
			<?php
		} elseif ( 'no' === $choice && in_array( $status, array( 'declined', 'email_error', 'email_saved' ), true ) ) {
			$this->show_email_offer( $status );
		}
	}

	private function show_consent_notice( $tracking_on ) {
		$email        = self::coupon_email();
		$settings_url = self::settings_url() . '#' . self::OPTION;
		?>
		<div class="notice notice-info is-dismissible alg-csm-usage-notice" role="region" aria-labelledby="alg-csm-usage-title">
			<div class="alg-csm-usage-brand">
				<img
					class="alg-csm-usage-logo"
					src="<?php echo esc_url( plugins_url( 'includes/images/imaginate-solutions-logo.png', $this->plugin_file ) ); ?>"
					alt="Imaginate Solutions"
					width="180"
					height="50"
				>
			</div>
			<div class="alg-csm-usage-content">
				<div class="alg-csm-usage-heading">
					<h2 id="alg-csm-usage-title"><?php echo $tracking_on ? esc_html__( 'Get your 20% coupon', 'custom-shipping-methods-for-woocommerce' ) : esc_html__( 'Help us make Custom Shipping Methods even better', 'custom-shipping-methods-for-woocommerce' ); ?></h2>
					<?php if ( ! $tracking_on ) : ?>
						<span class="alg-csm-usage-offer"><span aria-hidden="true">🎁</span> <?php esc_html_e( 'Get 20% off', 'custom-shipping-methods-for-woocommerce' ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( $tracking_on ) : ?>
					<p><?php esc_html_e( 'Usage tracking is on. Try sending your coupon request again.', 'custom-shipping-methods-for-woocommerce' ); ?></p>
				<?php else : ?>
					<p>
						<?php
						printf(
							/* translators: 1: plugin name, 2: discount offer. */
							esc_html__( 'Allow %1$s to collect basic diagnostic and usage data. This helps us fix issues faster and build the features you need. As a thank-you, get %2$s.', 'custom-shipping-methods-for-woocommerce' ),
							'<strong>' . esc_html__( 'Custom Shipping Methods', 'custom-shipping-methods-for-woocommerce' ) . '</strong>',
							'<strong>' . esc_html__( '20% off any Imaginate Solutions plugin', 'custom-shipping-methods-for-woocommerce' ) . '</strong>'
						);
						?>
					</p>
				<?php endif; ?>
				<p class="alg-csm-usage-email">
					<?php if ( $email ) : ?>
						<?php
						printf(
							/* translators: %s: signed-in administrator's WordPress account email address. */
							esc_html__( 'We will email the coupon to %s.', 'custom-shipping-methods-for-woocommerce' ),
							'<strong>' . esc_html( $email ) . '</strong>'
						);
						?>
					<?php else : ?>
						<a href="<?php echo esc_url( get_edit_profile_url( get_current_user_id() ) ); ?>"><?php esc_html_e( 'Update your WordPress account email', 'custom-shipping-methods-for-woocommerce' ); ?></a>
						<?php esc_html_e( 'to receive the coupon.', 'custom-shipping-methods-for-woocommerce' ); ?>
					<?php endif; ?>
					<a class="alg-csm-usage-manage" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Manage usage tracking', 'custom-shipping-methods-for-woocommerce' ); ?></a>
				</p>
				<?php if ( ! $tracking_on ) : ?>
					<ul class="alg-csm-usage-data">
						<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'WordPress & WooCommerce versions', 'custom-shipping-methods-for-woocommerce' ); ?></li>
						<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'PHP version', 'custom-shipping-methods-for-woocommerce' ); ?></li>
						<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Shipping features used', 'custom-shipping-methods-for-woocommerce' ); ?></li>
						<li class="alg-csm-usage-private"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><?php esc_html_e( 'No customer, order or payment data', 'custom-shipping-methods-for-woocommerce' ); ?></li>
					</ul>
				<?php endif; ?>
				<form class="alg-csm-usage-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="alg_csm_usage_choice">
					<?php wp_nonce_field( 'alg_csm_usage_choice' ); ?>
					<?php if ( $email ) : ?>
						<button type="submit" name="csm_usage_choice" value="coupon" class="button button-primary"><?php echo $tracking_on ? esc_html__( 'Retry coupon request', 'custom-shipping-methods-for-woocommerce' ) : esc_html__( 'Allow & get 20% off', 'custom-shipping-methods-for-woocommerce' ); ?></button>
					<?php endif; ?>
					<?php if ( ! $tracking_on ) : ?>
						<button type="submit" name="csm_usage_choice" value="no" class="button alg-csm-usage-decline"><?php esc_html_e( 'No thanks', 'custom-shipping-methods-for-woocommerce' ); ?></button>
					<?php endif; ?>
					<a class="alg-csm-usage-docs" href="https://docs.imaginate-solutions.com/docs-category/custom-shipping-methods-for-woocommerce/"><?php esc_html_e( 'What do we collect?', 'custom-shipping-methods-for-woocommerce' ); ?></a>
				</form>
			</div>
		</div>
		<?php
	}

	private function show_email_offer( $status ) {
		?>
		<div class="notice notice-info is-dismissible">
			<p><strong><?php esc_html_e( 'Usage tracking is off.', 'custom-shipping-methods-for-woocommerce' ); ?></strong></p>
			<?php if ( 'email_saved' === $status ) : ?>
				<p><?php esc_html_e( 'Your email was saved for the purpose you selected.', 'custom-shipping-methods-for-woocommerce' ); ?></p>
			<?php else : ?>
				<?php if ( 'email_error' === $status ) : ?>
					<p><?php esc_html_e( 'Your email could not be saved. Check the address and purpose or try again later.', 'custom-shipping-methods-for-woocommerce' ); ?></p>
				<?php endif; ?>
				<details <?php echo 'email_error' === $status ? 'open' : ''; ?>>
					<summary><?php esc_html_e( 'Share an email address (optional)', 'custom-shipping-methods-for-woocommerce' ); ?></summary>
					<p><?php esc_html_e( 'If you submit this form, Imaginate Solutions will receive your email address, the plugin identifier, and the purpose you select, and store them until removed.', 'custom-shipping-methods-for-woocommerce' ); ?>
						<a href="https://imaginate-solutions.com/privacy-policy/"><?php esc_html_e( 'Privacy policy', 'custom-shipping-methods-for-woocommerce' ); ?></a>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="alg_csm_email_submission">
						<?php wp_nonce_field( 'alg_csm_email_submission' ); ?>
						<p>
							<label for="alg-csm-email"><?php esc_html_e( 'Email address', 'custom-shipping-methods-for-woocommerce' ); ?></label>
							<input type="email" id="alg-csm-email" name="csm_email" required maxlength="254" autocomplete="email">
							<label for="alg-csm-purpose"><?php esc_html_e( 'Purpose', 'custom-shipping-methods-for-woocommerce' ); ?></label>
							<select id="alg-csm-purpose" name="csm_email_purpose" required>
								<option value=""><?php esc_html_e( 'Choose a purpose', 'custom-shipping-methods-for-woocommerce' ); ?></option>
								<option value="release_updates"><?php esc_html_e( 'Send me plugin release updates', 'custom-shipping-methods-for-woocommerce' ); ?></option>
								<option value="feedback_follow_up"><?php esc_html_e( 'Contact me for feedback on the plugin', 'custom-shipping-methods-for-woocommerce' ); ?></option>
							</select>
							<button type="submit" class="button"><?php esc_html_e( 'Share email', 'custom-shipping-methods-for-woocommerce' ); ?></button>
						</p>
					</form>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	public function save_choice() {
		self::authorize_post( 'alg_csm_usage_choice' );
		$choice     = self::request_key( $_POST, 'csm_usage_choice' );
		$for_coupon = 'coupon' === $choice;
		$email      = '';
		if ( $for_coupon ) {
			$email = self::coupon_email();
			if ( ! $email ) {
				self::redirect_to_settings( 'coupon_address_error' );
			}
			$choice = 'yes';
		}
		if ( ! in_array( $choice, array( 'yes', 'no' ), true ) ) {
			wp_die( esc_html__( 'Invalid usage tracking choice.', 'custom-shipping-methods-for-woocommerce' ), '', array( 'response' => 400 ) );
		}

		update_option( self::OPTION, $choice, false );
		if ( $choice !== get_option( self::OPTION ) ) {
			wp_die( esc_html__( 'Your tracking preference could not be saved.', 'custom-shipping-methods-for-woocommerce' ), '', array( 'response' => 503 ) );
		}
		if ( 'no' === $choice ) {
			self::cancel_reports();
			self::redirect_to_settings( 'declined' );
		}
		if ( $for_coupon ) {
			$id    = self::installation_id();
			$saved = $id && 'yes' === get_option( self::OPTION ) && self::post(
				'coupon',
				array(
					'installation_id' => $id,
					'email'           => $email,
					'consent_version' => 2,
				)
			);
			if ( $saved ) {
				delete_option( self::COUPON_RETRY );
			} elseif ( 'yes' === get_option( self::OPTION ) ) {
				update_option( self::COUPON_RETRY, 'yes', false );
			}
			self::redirect_to_settings( $saved ? 'coupon_requested' : 'coupon_request_error' );
		}
		self::redirect_to_settings( '' );
	}

	private static function coupon_email() {
		$email = wp_get_current_user()->user_email;
		return is_string( $email ) && strlen( $email ) <= 254 && is_email( $email ) ? $email : '';
	}

	public function submit_email() {
		self::authorize_post( 'alg_csm_email_submission' );

		$email   = isset( $_POST['csm_email'] ) && is_string( $_POST['csm_email'] ) ? trim( wp_unslash( $_POST['csm_email'] ) ) : '';
		$purpose = self::request_key( $_POST, 'csm_email_purpose' );
		$saved   = false;
		if ( 'no' === get_option( self::OPTION ) && strlen( $email ) <= 254 && is_email( $email ) && in_array( $purpose, array( 'release_updates', 'feedback_follow_up' ), true ) ) {
			$saved = self::post(
				'email',
				array(
					'email'           => $email,
					'purpose'         => $purpose,
					'consent_version' => 1,
				)
			);
		}
		self::redirect_to_settings( $saved ? 'email_saved' : 'email_error' );
	}

	private static function installation_id() {
		$id = get_option( self::REPORT_ID );
		if ( ! $id && function_exists( 'wp_generate_uuid4' ) ) {
			add_option( self::REPORT_ID, wp_generate_uuid4(), '', false );
			$id = get_option( self::REPORT_ID );
		}
		return $id;
	}

	public function send_report() {
		if ( 'yes' !== get_option( self::OPTION ) || ! defined( 'WC_VERSION' ) || ! class_exists( 'WC_Data_Store' ) ) {
			return;
		}
		$id = self::installation_id();
		if ( ! $id ) {
			return;
		}

		require_once __DIR__ . '/class-alg-csm-usage-report.php';
		$report = Alg_CSM_Usage_Report::snapshot( $id, $this->edition, $this->version );

		if ( 'yes' === get_option( self::OPTION ) ) {
			self::post( 'usage', $report );
		}
	}

	private static function post( $resource, $payload ) {
		$payload['plugin_slug'] = 'custom-shipping-methods-for-woocommerce';
		$url                   = add_query_arg( 'rest_route', '/imaginate-usage/v1/' . $resource, 'https://imaginate-solutions.com/' );
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'headers'             => array( 'Content-Type' => 'application/json' ),
				'user-agent'          => 'Imaginate-CSM/1',
				'body'                => wp_json_encode( $payload ),
				'limit_response_size' => 2048,
			)
		);
		$result = json_decode( wp_remote_retrieve_body( $response ), true );
		return 202 === (int) wp_remote_retrieve_response_code( $response ) && true === ( $result['accepted'] ?? false );
	}

	private static function authorize_post( $action ) {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'You cannot change this setting.', 'custom-shipping-methods-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function request_key( $request, $name ) {
		return isset( $request[ $name ] ) && is_string( $request[ $name ] ) ? sanitize_key( wp_unslash( $request[ $name ] ) ) : '';
	}

	private static function settings_url( $status = '' ) {
		$args = array(
			'page' => 'wc-settings',
			'tab'  => 'alg_wc_custom_shipping_methods',
		);
		if ( $status ) {
			$args['csm_usage_status'] = $status;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	private static function redirect_to_settings( $status ) {
		wp_safe_redirect( self::settings_url( $status ), 303 );
		exit;
	}
}
