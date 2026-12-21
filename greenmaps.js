// Draws each [green_party_maps] map from the JSON the shortcode printed beside it.
(function () {
    'use strict';

    var SOURCE = 'https://greenmaps.us/';
    var COLORS = { blue: '#1f6fd1', black: '#222222', red: '#d62728', gold: '#e0a800' };
    var LAYERS = [['candidates', 'Candidates', 'blue'], ['elected', 'Elected', 'black'], ['parties', 'Parties', 'red'], ['voters', 'Voters', 'gold']];
    var LOWER_48 = [[24.5, -125], [49.5, -66.9]];

    function node(tag, text, href) {
        var el = document.createElement(tag);
        el.textContent = text;
        if (href) {
            el.href = href;
            el.target = '_blank';
            el.rel = 'noopener';
        }
        return el;
    }

    // Same popup as GreenMaps.US: the pin's own site, then its GreenMaps.US page.
    function popup(pin) {
        var box = document.createElement('div');
        var page = SOURCE + encodeURIComponent(pin.slug);
        box.appendChild(node('a', pin.name, pin.url || page));
        box.appendChild(document.createElement('br'));
        box.appendChild(node('a', 'Green Party Maps Page.', page));
        if (pin.events > 0) {
            box.appendChild(document.createElement('br'));
            box.appendChild(node('span', 'Has ' + pin.events + ' upcoming events scheduled.'));
        }
        return box;
    }

    function draw(box) {
        var data = JSON.parse(box.querySelector('.gpm-data').textContent);
        var map = L.map(box.querySelector('.gpm-map'));
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors | Map data: <a href="https://greenmaps.us/">GreenMaps.US</a>'
        }).addTo(map);

        // The outline goes under the regions so it never blocks their hover and click.
        L.geoJSON(data.outline, {
            interactive: false,
            style: { fillColor: 'lightgreen', weight: 1, opacity: 1, color: 'black', fillOpacity: 0.4 }
        }).addTo(map);

        var regions = L.geoJSON(data.regions, {
            style: { fillColor: '#00b563', weight: 2, opacity: 0.4, color: 'white', dashArray: '3', fillOpacity: 0.7 },
            onEachFeature: function (feature, layer) {
                var name = feature.properties.name;
                if (!name) {
                    return;
                }
                layer.bindTooltip(node('span', name), { sticky: true });
                layer.on('mouseover', function () {
                    layer.setStyle({ fillColor: 'green', weight: 5, color: 'green', dashArray: '', fillOpacity: 0.7 });
                    layer.bringToFront();
                });
                layer.on('mouseout', function () {
                    regions.resetStyle(layer);
                });
                // GreenMaps.US opens a region's own page when it is clicked.
                layer.on('click', function () {
                    window.open(SOURCE + encodeURIComponent(name.toLowerCase().replace(/ /g, '-')), '_blank', 'noopener');
                });
            }
        }).addTo(map);

        var groups = {};
        var overlays = {};
        LAYERS.forEach(function (entry) {
            groups[entry[0]] = L.layerGroup().addTo(map);
            overlays['<span style="color:' + COLORS[entry[2]] + '">&#9679;</span> ' + entry[1]] = groups[entry[0]];
        });
        data.pins.forEach(function (pin) {
            // The marker pane keeps pins above a region that is brought to the front.
            var marker = L.circleMarker([pin.lat, pin.lng], {
                pane: 'markerPane',
                radius: data.national ? 5 : 8,
                color: 'white',
                weight: 2,
                fillColor: COLORS[pin.color],
                fillOpacity: 1
            });
            marker.bindPopup(popup(pin));
            // GreenMaps.US opens pin popups on hover.
            marker.on('mouseover', function () {
                marker.openPopup();
            });
            groups[pin.layer].addLayer(marker);
        });
        L.control.layers(null, overlays, { collapsed: false }).addTo(map);

        // The national map fits the lower 48 states to the page's narrower column.
        var bounds = regions.getBounds();
        map.fitBounds(!data.national && bounds.isValid() ? bounds : LOWER_48);
    }

    document.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('.gpm'), draw);
    });
})();
