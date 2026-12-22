<?php

namespace WPFunnels\Admin\Banner;

/**
 * SpecialOccasionBanner Class
 *
 * This class is responsible for displaying a special occasion banner in the WordPress admin.
 *
 * @package WPFunnels\Admin\Banner
 */
class SpecialOccasionBanner
{
    /**
     * Site-time datetime when the logo switches from Merry Christmas to Happy New Year.
     *
     * @var string
     */
    const NEW_YEAR_START = '2027-01-01 00:00:00';


    /**
     * The occasion identifier.
     *
     * @var string
     */
    private $occasion;

    /**
     * The button link.
     *
     * @var string
     */
    private $btn_link;

    /**
     * The start date and time for displaying the banner.
     *
     * @var int
     */
    private $start_date;

    /**
     * The end date and time for displaying the banner.
     *
     * @var int
     */
    private $end_date;

    /**
     * Constructor method for SpecialOccasionBanner class.
     *
     * @param string $occasion   The occasion identifier.
     * @param string $start_date The start date and time for displaying the banner.
     * @param string $end_date   The end date and time for displaying the banner.
     * @param string $btn_link   The CTA link.
     */
    public function __construct($occasion, $start_date, $end_date, $btn_link = '#')
    {
        $this->occasion     = $occasion;
        $this->btn_link     = $btn_link;
        $this->start_date   = strtotime($start_date);
        $this->end_date     = strtotime($end_date);

        if ('yes' === get_option('_is_show_holiday_2026_banner', 'yes')) {
            // Hook into the admin_notices action to display the banner
            add_action('admin_notices', [$this, 'display_banner']);
            add_action('admin_head', array($this, 'add_styles'));
        }
    }

    /**
     * Displays the special occasion banner if the current date and time are within the specified range.
     */
    public function display_banner()
    {
        $screen                     = get_current_screen();
        // Legacy screen ids only. The React admin (`toplevel_page_wpfunnels`,
        // which serves #/funnels, #/integrations and the other routes) drops
        // every admin notice before render — see
        // Wpfnl_Menus::remove_notices_from_react_admin() — so it cannot carry
        // this banner. `wpfunnels_page_wpfunnels_integrations` stays for the
        // legacy Integrations page (opt-out, older Pro).
        $promotional_notice_pages   = ['dashboard', 'plugins', 'wpfunnels_page_store_checkout','wpfunnels_page_wp_funnels', 'wpfunnels_page_wpfunnels_integrations', 'wpfunnels_page_wpfnl_automations', 'wpfunnels_page_edit_funnel', 'wpfunnels_page_wpfnl_settings'];
        $current_date_time          = current_time('timestamp');

        if (!in_array($screen->id, $promotional_notice_pages)) {
            return;
        }

        if ($current_date_time < $this->start_date || $current_date_time > $this->end_date) {
            return;
        }

        // Pro users already own WPFunnels; Mail Mint free shows its own banner for them.
        if (\WPFunnels\Wpfnl_functions::is_wpfnl_pro_activated()) {
            return;
        }
    ?>
        <div class="gwpf-promotional-notice <?php echo esc_attr($this->occasion); ?>-banner notice wp-exclude-emoji">
            <section class="wpfnl-xmas-banner" aria-label="<?php esc_attr_e('WPFunnels Christmas offer', 'wpfunnels'); ?>">
                <?php
                $is_new_year = $current_date_time >= strtotime(self::NEW_YEAR_START);
                $logo_file = $is_new_year ? 'happy-new-year.png' : 'merry-christmas.png';
                $logo_w    = $is_new_year ? 123 : 84;
                $logo_h    = $is_new_year ? 43 : 50;
                ?>
                <div class="wpfnl-xmas-banner__content<?php echo $is_new_year ? ' wpfnl-xmas-banner__content--new-year' : ''; ?>">
                    <figure class="wpfnl-xmas-banner__logo">
                        <img src="<?php echo esc_url(WPFNL_URL . 'admin/assets/images/promotional/' . $logo_file); ?>" alt="<?php echo $is_new_year ? esc_attr__( 'Happy New Year 2027', 'wpfunnels' ) : esc_attr__( 'Merry Christmas', 'wpfunnels' ); ?>" width="<?php echo (int) $logo_w; ?>" height="<?php echo (int) $logo_h; ?>">
                    </figure>

                    <p class="wpfnl-xmas-banner__text">
                        <?php esc_html_e('Get Ready To Sell More Next Year With', 'wpfunnels'); ?>
                        <span class="wpfnl-xmas-banner__offer"><?php esc_html_e('30% OFF!', 'wpfunnels'); ?></span>
                    </p>

                    <a href="<?php echo esc_url($this->btn_link); ?>" class="wpfnl-xmas-banner__cta" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('View Offer', 'wpfunnels'); ?>
                        <svg width="10" height="10" fill="none" viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M1 9L9 1m0 0H2.5M9 1v6.5"/></svg>
                    </a>
                </div>

                <button class="close-promotional-banner" type="button" aria-label="<?php esc_attr_e('Close banner', 'wpfunnels'); ?>">
                    <svg width="9" height="9" fill="none" viewBox="0 0 8 8" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path stroke="currentColor" stroke-linecap="round" stroke-width="1.2" d="M7.5.5l-7 7m0-7l7 7"/></svg>
                </button>
            </section>
        </div>
        <!-- .gwpf-promotional-notice end -->
    <?php
    }

    /**
     * Adds internal CSS styles for the special occasion banners.
     */
    public function add_styles() {
        $font_url = WPFNL_URL . 'admin/assets/fonts/campaign-font/';
        ?>
        <style type="text/css">
            @font-face {
                font-family: 'WPFNL Promo Inter';
                src: url(<?php echo esc_url($font_url . 'Inter-Regular.woff2'); ?>) format('woff2');
                font-weight: 400;
                font-style: normal;
                font-display: swap;
            }

            @font-face {
                font-family: 'WPFNL Promo Inter';
                src: url(<?php echo esc_url($font_url . 'Inter-SemiBold.woff2'); ?>) format('woff2');
                font-weight: 600;
                font-style: normal;
                font-display: swap;
            }

            @font-face {
                font-family: 'WPFNL Promo Inter';
                src: url(<?php echo esc_url($font_url . 'Inter-Bold.woff2'); ?>) format('woff2');
                font-weight: 700 800;
                font-style: normal;
                font-display: swap;
            }

            @font-face {
                font-family: 'WPFNL Promo Circular';
                src: url(<?php echo esc_url($font_url . 'CircularStd-Book.woff2'); ?>) format('woff2');
                font-weight: 400;
                font-style: normal;
                font-display: swap;
            }

            @font-face {
                font-family: 'WPFNL Promo Circular';
                src: url(<?php echo esc_url($font_url . 'CircularStd-Bold.woff2'); ?>) format('woff2');
                font-weight: 700;
                font-style: normal;
                font-display: swap;
            }

            .gwpf-promotional-notice.notice {
                display: block;
                width: calc(100% - 20px);
                background: none;
                border: none;
                box-shadow: none;
                padding: 0;
                margin: 20px 0;
            }

            .wpfunnels_page_wpfnl_settings .gwpf-promotional-notice.notice,
            .wpfunnels_page_wp_funnels .gwpf-promotional-notice.notice {
                width: calc(100% - 40px);
                margin: 20px 0 20px 20px;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner,
            .gwpf-promotional-notice .wpfnl-xmas-banner * {
                box-sizing: border-box;
            }

            /* Measured from the 1920px design: 60px bar, content block centered. */
            .gwpf-promotional-notice .wpfnl-xmas-banner {
                position: relative;
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 60px;
                padding: 0 64px;
                background-color: #3c1f7d;
                background-image: linear-gradient(101.59deg, #ac77fd -6.28%, #3c1f7d 7.75%, #3c1f7d 82.48%, #affe4b 112.73%);
                color: #fff;
                font-family: 'WPFNL Promo Circular', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__content {
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__logo {
                flex-shrink: 0;
                width: 84px;
                height: 50px;
                margin: 0 15px 0 0;
                padding: 0;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__logo img {
                display: block;
                width: 84px;
                height: 50px;
                max-width: none;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__text {
                margin: 0 19px 0 0;
                font-size: 16px;
                font-weight: 400;
                line-height: 30px;
                text-transform: capitalize;
                color: #fff;
                white-space: nowrap;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__offer {
                font-weight: 700;
                color: #ee8134;
            }

            /* New Year phase: 123x43 logo, 36px logo-to-text gap. */
            .gwpf-promotional-notice .wpfnl-xmas-banner__content--new-year .wpfnl-xmas-banner__logo {
                position: relative;
                width: 123px;
                height: 43px;
                margin-right: 36px;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__content--new-year .wpfnl-xmas-banner__logo img {
                width: 123px;
                height: 43px;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__cta {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                flex-shrink: 0;
                width: 119px;
                height: 32px;
                padding: 0;
                font-family: 'WPFNL Promo Inter', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
                font-size: 14px;
                font-weight: 700;
                line-height: 12px;
                letter-spacing: -0.084px;
                color: #3c1f7d;
                text-decoration: none;
                white-space: nowrap;
                background: #fff;
                border-radius: 100px;
                box-shadow: 0 4px 10px rgba(110, 66, 211, .3);
                transition: transform .15s ease, box-shadow .2s ease;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__cta:hover,
            .gwpf-promotional-notice .wpfnl-xmas-banner__cta:focus,
            .gwpf-promotional-notice .wpfnl-xmas-banner__cta:visited {
                color: #3c1f7d;
                text-decoration: none;
            }

            .gwpf-promotional-notice .wpfnl-xmas-banner__cta:hover,
            .gwpf-promotional-notice .wpfnl-xmas-banner__cta:focus {
                transform: translateY(-1px);
                box-shadow: 0 6px 14px rgba(110, 66, 211, .4);
            }

            .gwpf-promotional-notice .close-promotional-banner {
                position: absolute;
                top: 50%;
                right: 24px;
                display: flex;
                align-items: center;
                justify-content: center;
                width: 30px;
                height: 30px;
                margin-top: -15px;
                padding: 0;
                color: rgba(255, 255, 255, .7);
                background: transparent;
                border: none;
                border-radius: 50%;
                cursor: pointer;
                transition: color .2s ease, background .2s ease;
            }

            .gwpf-promotional-notice .close-promotional-banner:hover,
            .gwpf-promotional-notice .close-promotional-banner:focus {
                color: #fff;
                background: rgba(255, 255, 255, .15);
                outline: none;
            }

            @media only screen and (max-width: 1080px) {
                .gwpf-promotional-notice .wpfnl-xmas-banner {
                    /* 50px logo + 5px + 5px = 60px bar on one line. */
                    padding: 5px 48px 5px 20px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__content {
                    flex-wrap: wrap;
                    gap: 6px 15px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__logo,
                .gwpf-promotional-notice .wpfnl-xmas-banner__text {
                    margin-right: 0;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__text {
                    white-space: normal;
                }

                /* Keep the 36px logo-to-text gap (15px flex gap + 21px). */
                .gwpf-promotional-notice .wpfnl-xmas-banner__content--new-year .wpfnl-xmas-banner__logo {
                    margin-right: 21px;
                }

                .gwpf-promotional-notice .close-promotional-banner {
                    right: 8px;
                }
            }

            /* New Year phase, 783-1080px: the 123x43 logo + 36px gap + divider is ~60px wider than the Christmas lockup, so scale it down to keep one 60px line clear of the close button. */
            @media only screen and (min-width: 783px) and (max-width: 1080px) {
                .gwpf-promotional-notice .wpfnl-xmas-banner__content--new-year .wpfnl-xmas-banner__logo {
                    width: 92px;
                    height: 32px;
                    margin-right: 0;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__content--new-year .wpfnl-xmas-banner__logo img {
                    width: 92px;
                    height: 32px;
                }
            }

            /* 783-920px: the admin menu leaves too little room, so tighten the lockup (smaller logo, 12px copy, 100px CTA) to keep one 60px line clear of the close button. */
            @media only screen and (min-width: 783px) and (max-width: 920px) {
                .gwpf-promotional-notice .wpfnl-xmas-banner {
                    padding: 5px 46px 5px 16px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__content {
                    flex-wrap: nowrap;
                    gap: 0 10px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__text {
                    font-size: 12px;
                    line-height: 20px;
                    white-space: nowrap;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__cta {
                    width: 100px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__logo {
                    width: 60px;
                    height: 36px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__logo img {
                    width: 60px;
                    height: 36px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__content--new-year .wpfnl-xmas-banner__logo {
                    width: 80px;
                    height: 28px;
                }

                .gwpf-promotional-notice .wpfnl-xmas-banner__content--new-year .wpfnl-xmas-banner__logo img {
                    width: 80px;
                    height: 28px;
                }
            }

            @media only screen and (max-width: 991px) {
                .gwpf-promotional-notice.notice {
                    margin-top: 60px;
                }
            }
        </style>
        <?php
    }

}
