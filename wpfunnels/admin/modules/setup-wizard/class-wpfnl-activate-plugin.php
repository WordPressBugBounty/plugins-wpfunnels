<?php
namespace WPFunnels\Admin\SetupWizard;

/**
 * Activate Plugins
 * 
 * @since 3.3.1
 */
class ActivatePlugin {
    
    protected $plugins = [];


    /**
     * Constructor
     * 
     * @param array $plugins
     * @since 3.3.1
     */
    public function __construct( $plugins = [] ){
        $this->plugins = $plugins;
    }

    /**
     * Activate plugins
     *
     * Only the essential plugins the setup wizard offers can be activated,
     * and only the Bricks theme can be switched to, never any installed
     * plugin or theme. The caller needs `activate_plugins` (or
     * `switch_themes` for Bricks): funnel managers can be non-admin roles.
     *
     * @return array
     * @since 3.3.1
     */
    public function activate_plugins(){

        $response = [
            'suceess' => true,
        ];

        if( empty($this->plugins) || !is_array($this->plugins) ){
            return $response;
        }

        $allowed_plugins = array_merge(
            \WPFunnels\Admin\SetupWizard::get_activatable_plugins(),
            array( 'mail-mint/mail-mint.php' )
        );

        foreach( $this->plugins as $key=>$plugin ){

            if( !is_array($plugin) || !isset($plugin['name'],$plugin['status'],$plugin['path'],$plugin['type']) || !is_string($plugin['name']) || !is_string($plugin['path']) ){
                continue;
            }

            if( 'activated' === $plugin['status'] || 'uninstalled' === $plugin['status'] ){
                continue;
            }

            if( 'bricks' === $plugin['name'] ){
                if ( 'bricks' === $plugin['path'] && current_user_can( 'switch_themes' ) && wp_get_theme( 'bricks' )->exists() ) {
                    switch_theme( 'bricks' );
                }
            }else{
                if ( !current_user_can( 'activate_plugins' ) || !in_array( $plugin['path'], $allowed_plugins, true ) ) {
                    continue;
                }

                \activate_plugin( $plugin['path'] );

                if( isset($plugin['slug']) ){
                    if(  'woocommerce' === $plugin['slug'] ){
                        delete_transient( '_wc_activation_redirect' );
                    }

                    if(  'elementor' === $plugin['slug'] ){
                        update_option('elementor_onboarded',true);
                    }
                }
            }
        }
        return $response;
    }
}

?>