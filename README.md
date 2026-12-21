## Green Party Maps Plugin

Here is a plugin which displays the data from https://GreenMaps.Us on a local
WordPress web site. Green Maps is a map of the US green party. 

This software is currently under development and testing, but it should be done in a few days. We are on vacation unitl Aug 17, 2025. 

Put a map on any page or post with the shortcode, naming the GreenMaps.US page
(the end of its address, so https://greenmaps.us/montgomery is `montgomery`):

    [green_party_maps page="montgomery"]

Without `page` it shows the page named by the `?page-name=` address parameter,
or the national map (`usa`).

Your server downloads only the map data (`geojson/loadJSON`, `outline`, `pins`)
from GreenMaps.US, checks it, and keeps it for an hour; no GreenMaps.US code runs
on your site. Visitors' browsers load the background map from OpenStreetMap
(tile.openstreetmap.org) and Leaflet from unpkg.com.

Still needs to automatically create the menu items.
Party

- National
- State
- Local

It injects header, but not a footer.
It has a shortcode for the map html.

It needs to get tied into the whole WordPress update your Plugin
update functionality.
