(function(){
    function init(){
        var container = document.querySelector('.qconciertos-mapa');
        if(!container || typeof L === 'undefined'){
            return;
        }

        var mapElement = container.querySelector('#qconciertos-mapa-leaflet');
        var listElement = container.querySelector('.qconciertos-mapa__list');
        var cityInput = container.querySelector('.qconciertos-mapa__city');
        var dateInput = container.querySelector('.qconciertos-mapa__date');

        var map = L.map(mapElement).setView([40.4168, -3.7038], 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        var markersLayer = L.layerGroup().addTo(map);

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
                article.innerHTML = '
                    <h3><a href="' + concert.permalink + '">' + concert.title + '</a></h3>
                    <p><strong>' + concert.venue.name + '</strong> · ' + new Date(concert.start).toLocaleString() + '</p>
                    <p>' + (concert.excerpt || '') + '</p>
                    <p class="qconciertos-actions">' + buildActions(concert) + '</p>';
                listElement.appendChild(article);
            });
        }

        function buildActions(concert){
            var actions = [];
            if(concert.bannerPrice){
                actions.push('<span class="badge">Banner ' + concert.bannerPrice + '€</span>');
            }
            if(concert.affiliate){
                actions.push('<a href="' + concert.affiliate + '" target="_blank" rel="nofollow sponsored">Afiliado</a>');
            }
            if(concert.uber){
                actions.push('<a href="' + concert.uber + '" target="_blank" rel="nofollow sponsored">Uber</a>');
            }
            return actions.join(' · ');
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
                marker.bindPopup('<strong>' + concert.title + '</strong><br>' + new Date(concert.start).toLocaleString());
                bounds.push([lat, lng]);
            });
            if(bounds.length){
                map.fitBounds(bounds, {padding: [20, 20]});
            }
        }

        function loadConcerts(){
            var params = new URLSearchParams();
            if(cityInput.value){
                params.append('city', cityInput.value);
            }
            if(dateInput.value){
                params.append('from', new Date(dateInput.value).toISOString());
            }
            var url = qconciertosAgendaData.endpoint;
            if(params.toString()){
                url += '?' + params.toString();
            }

            fetch(url)
                .then(function(response){
                    if(!response.ok){
                        throw new Error('Network error');
                    }
                    return response.json();
                })
                .then(function(data){
                    renderList(data);
                    placeMarkers(data);
                })
                .catch(function(){
                    listElement.innerHTML = '<p>' + qconciertosAgendaData.strings.loadError + '</p>';
                });
        }

        cityInput.addEventListener('change', loadConcerts);
        dateInput.addEventListener('change', loadConcerts);

        if(qconciertosAgendaData.city){
            cityInput.value = qconciertosAgendaData.city;
        }
        var today = new Date();
        dateInput.value = today.toISOString().slice(0,10);

        loadConcerts();
    }

    if(document.readyState === 'complete' || document.readyState === 'interactive'){
        init();
    } else {
        document.addEventListener('DOMContentLoaded', init);
    }
})();
