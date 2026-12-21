<?php

/**
 * Plugin Name:       Modularity Json Render
 * Plugin URI:        https://github.com/helsingborg-stad/modularity-json-render
 * Description:       Renders JSON api:s as a list etc.
 * Version: 4.2.10
 * Author:            Sebastian Thulin, Jonatan Hanson
 * Author URI:        https://github.com/sebastianthulin
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       modularity-json-render
 * Domain Path:       /languages
 */
use WpService\Implementations\NativeWpService;
use WpUtilService\WpUtilService;

 // Protect agains direct file access
if (! defined('WPINC')) {
    die;
}

define('MODULARITYJSONRENDER_PATH', plugin_dir_path(__FILE__));
define('MODULARITYJSONRENDER_URL', plugins_url('', __FILE__));
define('MODULARITYJSONRENDER_MODULE_VIEW_PATH', plugin_dir_path(__FILE__) . 'source/php/Module/views');
define('MODULARITYJSONRENDER_VIEW_PATH', plugin_dir_path(__FILE__) . 'views/');
define('MODULARITYJSONRENDER_TEMPLATE_PATH', MODULARITYJSONRENDER_PATH . 'templates/');

define('MODULARITYJSONRENDER_ENDPOINT', 'mod-json-render/v1/');

add_action('init', function () {
    load_plugin_textdomain('modularity-json-render', false, plugin_basename(dirname(__FILE__)) . '/languages');
});

// Autoload from plugin
if (file_exists(MODULARITYJSONRENDER_PATH . 'vendor/autoload.php')) {
    require_once MODULARITYJSONRENDER_PATH . 'vendor/autoload.php';
}
require_once MODULARITYJSONRENDER_PATH . 'Public.php';

add_filter( '/Modularity/externalViewPath', function($arr) 
    {
        $arr['mod-json-render'] = [MODULARITYJSONRENDER_VIEW_PATH, MODULARITYJSONRENDER_MODULE_VIEW_PATH];
        return $arr;
    }, 10, 3
);

// Acf auto import and export
add_action('acf/init', function () {
    $acfExportManager = new \AcfExportManager\AcfExportManager();
    $acfExportManager->setTextdomain('modularity-json-render');
    $acfExportManager->setExportFolder(MODULARITYJSONRENDER_PATH . 'acf-fields/');
    $acfExportManager->autoExport(array(
        'display-settings' => 'group_5bed3c2a60bb7',
    ));
    $acfExportManager->import();
});

$wpService = new NativeWpService();
$wpUtilService = new WpUtilService($wpService);

// Start application
new ModularityJsonRender\App($wpService, $wpUtilService->enqueue(__DIR__));
