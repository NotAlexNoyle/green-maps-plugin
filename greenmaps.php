<?php
/**
 * Plugin Name: Green Party Maps
 * Description: Displays Green Party maps from data hosted at https://GreenMaps.US
 * Version: 0.3
 * Author: Christopher Lozinski
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: green-party-maps
 *
 * Bundles Leaflet 1.9.4 (BSD 2-Clause, see vendor/leaflet/LICENSE).
 */

defined('ABSPATH') || exit;

// Use consistent slug throughout
define('GPM_PAGE_SLUG', 'green-maps');
define('GPM_VERSION', '0.3');
define('GPM_SOURCE', 'https://greenmaps.us/');
// Visitors can pick a map with ?page-name=. Each name not yet cached costs three downloads
// from GreenMaps.US, so at most this many new names are fetched per hour, site-wide.
define('GPM_NEW_FETCHES_PER_HOUR', 30);

/**
 * Handles plugin activation
 */
function gpm_activate() {
    $page = get_page_by_path(GPM_PAGE_SLUG);
    
    if (!$page) {
        $page_data = array(
            'post_title'    => 'Green Party Maps',
            'post_name'     => GPM_PAGE_SLUG,
            'post_content'  => '[green_party_maps]',
            'post_status'   => 'publish',
            'post_type'     => 'page'
        );
        wp_insert_post($page_data);
    } elseif ('publish' !== $page->post_status) {
        wp_update_post(array(
            'ID' => $page->ID,
            'post_status' => 'publish'
        ));
    }
}

/**
 * Handles plugin deactivation
 */
function gpm_deactivate() {
    $page = get_page_by_path(GPM_PAGE_SLUG);
    if ($page && 'publish' === $page->post_status) {
        wp_update_post(array(
            'ID' => $page->ID,
            'post_status' => 'draft'
        ));
    }
}

function gpm_get_page_name() {
    $name = isset($_GET['page-name'])
        ? strtolower(sanitize_text_field(wp_unslash($_GET['page-name'])))
        : 'usa';
    return gpm_is_slug($name) ? $name : 'usa';
}

// Page names go into a GreenMaps.US address, so only slug characters pass.
function gpm_is_slug($name) {
    return is_string($name) && 1 === preg_match('/^[A-Za-z0-9_-]{1,100}$/', $name);
}

// GreenMaps.US serves each data file as "var name = <JSON>"; this returns the decoded JSON.
function gpm_fetch_json($page_name, $file) {
    $response = wp_safe_remote_get(GPM_SOURCE . $page_name . '/' . $file);
    if (200 !== (int) wp_remote_retrieve_response_code($response)) {
        return null;
    }
    $json = preg_replace('/^\s*var\s+\w+\s*=\s*/', '', wp_remote_retrieve_body($response), 1, $count);
    return (1 === $count) ? json_decode(rtrim($json, " \t\r\n;"), true) : null;
}

// True when $value is nested $depth arrays deep and ends in [lng, lat] number pairs.
function gpm_is_coordinates($value, $depth) {
    if (!is_array($value) || !$value) {
        return false;
    }
    foreach ($value as $item) {
        $ok = (1 === $depth) ? (is_int($item) || is_float($item)) : gpm_is_coordinates($item, $depth - 1);
        if (!$ok) {
            return false;
        }
    }
    return 1 !== $depth || count($value) >= 2;
}

// Keeps each well-formed polygon and its name; a file without a feature list is rejected.
function gpm_features($data) {
    if (!is_array($data) || !isset($data['features']) || !is_array($data['features'])) {
        return null;
    }
    $depths = array('Polygon' => 3, 'MultiPolygon' => 4);
    $features = array();
    foreach ($data['features'] as $feature) {
        $geometry = (is_array($feature) && isset($feature['geometry']) && is_array($feature['geometry'])) ? $feature['geometry'] : array();
        $type = (isset($geometry['type']) && is_string($geometry['type'])) ? $geometry['type'] : '';
        if (!isset($depths[$type], $geometry['coordinates']) || !gpm_is_coordinates($geometry['coordinates'], $depths[$type])) {
            continue;
        }
        $props = (isset($feature['properties']) && is_array($feature['properties'])) ? $feature['properties'] : array();
        $name = '';
        foreach (array('name', 'NAME', 'county_nam', 'county_name') as $field) {
            if (isset($props[$field]) && is_scalar($props[$field])) {
                $name = (string) $props[$field];
                break;
            }
        }
        $features[] = array(
            'type'       => 'Feature',
            'properties' => array('name' => $name),
            'geometry'   => array('type' => $type, 'coordinates' => $geometry['coordinates']),
        );
    }
    return array('type' => 'FeatureCollection', 'features' => $features);
}

// The layer and colour GreenMaps.US gives a pin, or null where it hides the pin.
function gpm_pin_style($pin, $national) {
    $type = $pin[4];
    $tag  = isset($pin[6]) ? $pin[6] : '';
    if ('J' === $type) {
        return array('parties', 'red');
    }
    if ('E' === $type) {
        return array('parties', 'black');
    }
    if ('Z' === $type) {
        return array('voters', 'gold');
    }
    if ('O' === $type) {
        $shown = $national ? array('loca', 'youn') : array('loca', 'youn', 'rank', 'prog');
        return in_array($tag, $shown, true) ? array('parties', 'red') : null;
    }
    if ('P' === $type && 'T' === $tag) {
        return (isset($pin[11]) && 'O' === $pin[11]) ? null : array('candidates', 'blue');
    }
    if ('P' === $type) {
        return (isset($pin[7]) && 'T' === $pin[7]) ? array('elected', 'black') : null;
    }
    return null;
}

// Keeps the pins GreenMaps.US shows; a file that is not a list is rejected, a malformed row skipped.
function gpm_pins($data, $national) {
    if (!is_array($data) || array_values($data) !== $data) {
        return null;
    }
    $pins = array();
    foreach ($data as $pin) {
        if (!is_array($pin) || array_values($pin) !== $pin || count($pin) < 7
            || !is_scalar($pin[0]) || !is_scalar($pin[1]) || !is_numeric($pin[2]) || !is_numeric($pin[3]) || !is_string($pin[4])
            || abs((float) $pin[2]) > 90 || abs((float) $pin[3]) > 180) {
            continue;
        }
        $style = gpm_pin_style($pin, $national);
        if (null === $style) {
            continue;
        }
        $url = end($pin);
        $pins[] = array(
            'slug'   => (string) $pin[0],
            'name'   => (string) $pin[1],
            'lat'    => (float) $pin[2],
            'lng'    => (float) $pin[3],
            'layer'  => $style[0],
            'color'  => $style[1],
            'events' => is_numeric($pin[5]) ? (int) $pin[5] : 0,
            'url'    => (is_string($url) && preg_match('#^https?://#i', $url)) ? $url : '',
        );
    }
    return $pins;
}

function gpm_fetch_map($page_name) {
    $regions = gpm_features(gpm_fetch_json($page_name, 'geojson/loadJSON'));
    if (null === $regions) {
        return null;
    }
    $outline = gpm_features(gpm_fetch_json($page_name, 'outline'));
    $pins = (null === $outline) ? null : gpm_pins(gpm_fetch_json($page_name, 'pins'), 'usa' === $page_name);
    if (null === $pins) {
        return null;
    }
    return array('regions' => $regions, 'outline' => $outline, 'pins' => $pins);
}

// A map is cached for an hour; a failed fetch is retried after 5 minutes.
// $from_visitor: the name came from the address bar, so it counts against the hourly budget.
function gpm_get_map($page_name, $from_visitor = false) {
    $key = 'gpm_' . md5($page_name . '|' . GPM_VERSION);
    $map = get_transient($key);
    if (false === $map) {
        if ($from_visitor && !gpm_take_fetch_budget()) {
            return null;
        }
        $map = gpm_fetch_map($page_name);
        $map = is_array($map) ? $map : 'failed';
        set_transient($key, $map, is_array($map) ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    }
    return $map;
}

// Counts new visitor-chosen fetches this hour; false once the budget is used up.
function gpm_take_fetch_budget() {
    $key  = 'gpm_budget_' . gmdate('YmdH');
    $used = (int) get_transient($key);
    if ($used >= GPM_NEW_FETCHES_PER_HOUR) {
        return false;
    }
    set_transient($key, $used + 1, HOUR_IN_SECONDS);
    return true;
}

function gpm_render_map($atts) {
    $atts = shortcode_atts(array('page' => ''), $atts, 'green_party_maps');
    $from_visitor = ('' === $atts['page']);
    $page_name = $from_visitor ? gpm_get_page_name() : strtolower($atts['page']);
    $map = gpm_is_slug($page_name) ? gpm_get_map($page_name, $from_visitor && 'usa' !== $page_name) : null;
    
    if (!is_array($map)) {
        return '<p>Error loading map data.</p>';
    }
    
    $map['national'] = ('usa' === $page_name);
    // Hex escapes keep a "</script>" inside the data from ending the block early.
    $json = wp_json_encode($map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if (false === $json) {
        return '<p>Error loading map data.</p>';
    }
    return '<div class="gpm"><div class="gpm-map" style="height:500px;position:relative;z-index:0"></div>'
        . '<noscript><p>Please enable JavaScript to view the map.</p></noscript>'
        . '<script type="application/json" class="gpm-data">' . $json . '</script></div>';
}

// True on a single post or page whose content holds the shortcode.
function gpm_page_has_map() {
    $post = is_singular() ? get_post() : null;
    return $post && has_shortcode($post->post_content, 'green_party_maps');
}

// Loads the bundled Leaflet and the map script, only on pages that show a map.
function gpm_enqueue_assets() {
    if (!gpm_page_has_map()) {
        return;
    }
    wp_enqueue_style('gpm-leaflet', plugins_url('vendor/leaflet/leaflet.css', __FILE__), array(), '1.9.4');
    wp_enqueue_script('gpm-leaflet', plugins_url('vendor/leaflet/leaflet.js', __FILE__), array(), '1.9.4', false);
    wp_enqueue_script('gpm-greenmaps', plugins_url('greenmaps.js', __FILE__), array('gpm-leaflet'), GPM_VERSION, false);
}

add_action('wp_enqueue_scripts', 'gpm_enqueue_assets');
add_shortcode('green_party_maps', 'gpm_render_map');

register_activation_hook(__FILE__, 'gpm_activate');
register_deactivation_hook(__FILE__, 'gpm_deactivate');
