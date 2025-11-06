(function(){
    function formatDateTime(value){
        try {
            return new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
        } catch (e) {
            return value;
        }
    }

    function populateSelect(select, options){
        select.innerHTML = '';
        Object.keys(options).forEach(function(key){
            var option = document.createElement('option');
            option.value = key;
            option.textContent = options[key];
            select.appendChild(option);
        });
    }

    function init(){
        var container = document.querySelector('.qconciertos-mapa');
        if(!container || typeof L === 'undefined' || typeof qconciertosAgendaData === 'undefined'){
            return;
        }

        var mapElement   = container.querySelector('#qconciertos-mapa-leaflet');
        var listElement  = container.querySelector('.qconciertos-mapa__list');
        var cityInput    = container.querySelector('.qconciertos-mapa__city');
        var fromInput    = container.querySelector('.qconciertos-mapa__date-from');
        var toInput      = container.querySelector('.qconciertos-mapa__date-to');
        var genreInput   = container.querySelector('.qconciertos-mapa__genre');
        var statusSelect = container.querySelector('.qconciertos-mapa__status');
        var bannerSelect = container.querySelector('.qconciertos-mapa__banner');

        populateSelect(statusSelect, qconciertosAgendaData.filters.status || {});
        populateSelect(bannerSelect, qconciertosAgendaData.filters.banner || {});

        var mapConfig = qconciertosAgendaData.map || {};
        var centerLat = parseFloat(mapConfig.center && mapConfig.center.lat ? mapConfig.center.lat : 40.4168);
        var centerLng = parseFloat(mapConfig.center && mapConfig.center.lng ? mapConfig.center.lng : -3.7038);
        var zoom      = parseInt(mapConfig.zoom || 6, 10);
        var tiles     = mapConfig.tiles || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';

        var map = L.map(mapElement).setView([centerLat, centerLng], zoom);
        L.tileLayer(tiles, {
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        var markersLayer = L.layerGroup().addTo(map);

        function buildActions(concert){
            var actions = [];
            if (Array.isArray(concert.affiliateLinks)) {
                concert.affiliateLinks.forEach(function(link){
                    if(link && link.url){
                        actions.push('<a href="' + link.url + '" target="_blank" rel="nofollow sponsored">' + (link.label || 'Tickets') + '</a>');
                    }
                });
            } else if (concert.affiliate) {
                actions.push('<a href="' + concert.affiliate + '" target="_blank" rel="nofollow sponsored">' + qconciertosAgendaData.strings.tickets + '</a>');
            }
            var uberLink = concert.uberLink || concert.uber;
            if(uberLink){
                actions.push('<a href="' + uberLink + '" target="_blank" rel="nofollow sponsored">' + qconciertosAgendaData.strings.uber + '</a>');
            }
            if(concert.bookingLink){
                actions.push('<a href="' + concert.bookingLink + '" target="_blank" rel="nofollow sponsored">' + qconciertosAgendaData.strings.booking + '</a>');
            }
            return actions.join(' · ');
        }

        function renderList(concerts){
            listElement.innerHTML = '';
            if(!concerts.length){
                var empty = document.createElement('p');
                empty.textContent = qconciertosAgendaData.strings.noResults;
                listElement.appendChild(empty);
                return;
            }

            concerts.forEach(function(concert){
                var article = document.createElement('article');
                var bannerBadge = concert.bannerStatus ? '<span class="badge badge--' + concert.bannerStatus + '">' + concert.bannerStatus + '</span>' : '';
                var artists    = concert.artists ? '<p class="qconciertos-meta">' + concert.artists + '</p>' : '';
                var priceBlock = '';
                if (concert.price && (concert.price.min || concert.price.max)) {
                    var priceText = concert.price.min ? concert.price.min : '';
                    if (concert.price.max) {
                        priceText += ' - ' + concert.price.max;
                    }
                    priceBlock = '<p class="qconciertos-meta">' + qconciertosAgendaData.strings.price + ': ' + priceText + '</p>';
                }

                article.innerHTML = '' +
                    '<header>' +
                        '<h3><a href="' + concert.permalink + '">' + concert.title + '</a></h3>' +
                        '<p class="qconciertos-meta">' + concert.venue.name + ' · ' + formatDateTime(concert.start) + ' · ' + (concert.genres || []).join(', ') + '</p>' +
                    '</header>' +
                    artists +
                    priceBlock +
                    '<p class="qconciertos-status">' + (concert.status || '') + ' ' + bannerBadge + '</p>' +
                    '<p>' + (concert.excerpt || '') + '</p>' +
                    '<p class="qconciertos-actions">' + buildActions(concert) + '</p>';
                listElement.appendChild(article);
            });
        }

        function buildPopup(concert){
            var parts = [];
            parts.push('<strong>' + concert.title + '</strong>');
            if (concert.artists){
                parts.push('<em>' + concert.artists + '</em>');
            }
            parts.push('<span>' + concert.venue.name + '</span>');
            parts.push('<span>' + formatDateTime(concert.start) + '</span>');
            if (concert.bannerStatus){
                parts.push('<span class="badge badge--' + concert.bannerStatus + '">' + concert.bannerStatus + '</span>');
            }
            var buttons = [];
            if (Array.isArray(concert.affiliateLinks)){
                concert.affiliateLinks.forEach(function(link){
                    if(link && link.url){
                        buttons.push('<a class="button" href="' + link.url + '" target="_blank" rel="nofollow sponsored">' + (link.label || qconciertosAgendaData.strings.tickets) + '</a>');
                    }
                });
            } else if (concert.affiliate){
                buttons.push('<a class="button" href="' + concert.affiliate + '" target="_blank" rel="nofollow sponsored">' + qconciertosAgendaData.strings.tickets + '</a>');
            }
            var uberPopupLink = concert.uberLink || concert.uber;
            if (uberPopupLink){
                buttons.push('<a class="button" href="' + uberPopupLink + '" target="_blank" rel="nofollow sponsored">' + qconciertosAgendaData.strings.uber + '</a>');
            }
            if (concert.bookingLink){
                buttons.push('<a class="button" href="' + concert.bookingLink + '" target="_blank" rel="nofollow sponsored">' + qconciertosAgendaData.strings.booking + '</a>');
            }
            buttons.push('<a class="button" href="' + concert.permalink + '">' + qconciertosAgendaData.strings.details + '</a>');
            return '<div class="qconciertos-popup">' + parts.join('<br>') + '<div class="qconciertos-popup__actions">' + buttons.join(' ') + '</div></div>';
        }

        function placeMarkers(concerts){
            markersLayer.clearLayers();
            var bounds = [];
            concerts.forEach(function(concert){
                if(!concert.venue || !concert.venue.coordinates){
                    return;
                }
                var lat = parseFloat(concert.venue.coordinates.lat);
                var lng = parseFloat(concert.venue.coordinates.lng);
                if(isNaN(lat) || isNaN(lng)){
                    return;
                }
                var marker = L.marker([lat, lng]).addTo(markersLayer);
                marker.bindPopup(buildPopup(concert));
                bounds.push([lat, lng]);
            });
            if(bounds.length){
                map.fitBounds(bounds, {padding: [20, 20]});
            }
        }

        function toISO(dateInput, endOfDay){
            if(!dateInput){
                return '';
            }
            var date = new Date(dateInput);
            if(isNaN(date.getTime())){
                return '';
            }
            if(endOfDay){
                date.setHours(23, 59, 59, 999);
            }
            return date.toISOString();
        }

        function loadConcerts(){
            var params = new URLSearchParams();
            if(cityInput.value){
                params.append('city', cityInput.value.trim());
            }
            if(fromInput.value){
                params.append('from', toISO(fromInput.value));
            }
            if(toInput.value){
                params.append('to', toISO(toInput.value, true));
            }
            if(genreInput.value){
                params.append('genre', genreInput.value.trim());
            }
            if(statusSelect.value){
                params.append('status', statusSelect.value);
            }
            if(bannerSelect.value){
                params.append('banner', bannerSelect.value);
            }

            var url = qconciertosAgendaData.endpoint;
            if(params.toString()){
                url += '?' + params.toString();
            }

            listElement.classList.add('is-loading');
            fetch(url)
                .then(function(response){
                    if(!response.ok){
                        throw new Error('Network error');
                    }
                    return response.json();
                })
                .then(function(data){
                    listElement.classList.remove('is-loading');
                    renderList(data);
                    placeMarkers(data);
                })
                .catch(function(){
                    listElement.classList.remove('is-loading');
                    listElement.innerHTML = '<p>' + qconciertosAgendaData.strings.loadError + '</p>';
                    markersLayer.clearLayers();
                });
        }

        [cityInput, fromInput, toInput, genreInput, statusSelect, bannerSelect].forEach(function(field){
            if(field){
                field.addEventListener('change', loadConcerts);
                if(field.tagName === 'INPUT'){
                    field.addEventListener('keyup', function(e){
                        if(e.key === 'Enter'){
                            loadConcerts();
                        }
                    });
                }
            }
        });

        if(qconciertosAgendaData.city){
            cityInput.value = qconciertosAgendaData.city;
        }
        var today = new Date();
        fromInput.value = today.toISOString().slice(0,10);
        toInput.value = '';

        loadConcerts();
    }

    if(document.readyState === 'complete' || document.readyState === 'interactive'){
        init();
    } else {
        document.addEventListener('DOMContentLoaded', init);
    }
})();
