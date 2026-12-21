## Green Party Maps

Shows maps from https://GreenMaps.US on a WordPress site.

## Install

On the server, from this folder:

    sudo ./install.sh

(or `doas ./install.sh`)

It copies the plugin into WordPress, owned by `www-data`, and activates it. Run it again to update.
For a WordPress install somewhere other than `/var/www/wordpress`, pass its path: `sudo ./install.sh /path/to/wordpress`

Activating it creates and publishes a page at `/green-maps/` with the national map. Deactivating it turns that page back into a draft.

## Use

Put a map on any page or post with the shortcode, naming the GreenMaps.US page
(the end of its address, so https://greenmaps.us/montgomery is `montgomery`):

    [green_party_maps page="montgomery"]

Without `page`, it shows the page named by the `?page-name=` address parameter,
or the national map (`usa`). Visitors can only make the site download 30 new
maps an hour this way.

## How it works

Your server downloads only the map data from GreenMaps.US, checks it, and keeps it
for an hour. Leaflet is bundled with the plugin. Visitors' browsers load the map
images from OpenStreetMap.

## License

GPL-3.0-or-later. The bundled Leaflet is BSD 2-Clause (`vendor/leaflet/LICENSE`).
