/*
 * Delivery address map pin picker (Leaflet 1.9.4, vendored locally — no CDN).
 * Coordinates are never logged to the console.
 */
(function () {
  var DEFAULT_LAT = 12.9716;
  var DEFAULT_LNG = 77.5946;
  var DEFAULT_ZOOM = 12;
  var PIN_ZOOM = 17;

  function parseCoord(val) {
    if (val === null || val === undefined || String(val).trim() === '') return null;
    var num = Number(val);
    return Number.isFinite(num) ? num : null;
  }

  function round7(num) {
    return Math.round(num * 10000000) / 10000000;
  }

  function syncField(input, value) {
    if (!input) return;
    var next = value === null || value === undefined ? '' : String(value);
    if (input.value === next) return;
    input.value = next;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function initPicker(root) {
    if (!root || root.dataset.pinReady === '1') {
      if (root && root._leafletMap) {
        setTimeout(function () {
          root._leafletMap.invalidateSize();
        }, 60);
      }
      return;
    }

    var mapEl = root.querySelector('[data-pin-map]');
    if (!mapEl || !window.L) return;

    // Lazy-init only when the container is actually visible in layout.
    if (mapEl.offsetParent === null) return;

    var latInput = root.querySelector('[data-pin-lat]');
    var lngInput = root.querySelector('[data-pin-lng]');
    var srcInput = root.querySelector('[data-pin-source]');
    var chipEl = root.querySelector('[data-pin-chip]');
    var gpsBtn = root.querySelector('[data-pin-gps]');
    var clearBtn = root.querySelector('[data-pin-clear]');
    var msgEl = root.querySelector('[data-pin-msg]');
    var changedNote = root.querySelector('[data-pin-changed-note]');

    var tileUrl = root.getAttribute('data-tile-url') || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    var attribution = root.getAttribute('data-attribution') || '© OpenStreetMap contributors';

    var initLat = parseCoord(latInput && latInput.value);
    var initLng = parseCoord(lngInput && lngInput.value);
    var hasInitPin = initLat !== null && initLng !== null && !(initLat === 0 && initLng === 0);

    var map = window.L.map(mapEl, {
      center: hasInitPin ? [initLat, initLng] : [DEFAULT_LAT, DEFAULT_LNG],
      zoom: hasInitPin ? PIN_ZOOM : DEFAULT_ZOOM,
      scrollWheelZoom: false
    });

    if (map.attributionControl) {
      map.attributionControl.setPrefix(false);
    }

    var tileLayer = window.L.tileLayer(tileUrl, {
      maxZoom: 19,
      attribution: attribution,
      referrerPolicy: 'strict-origin-when-cross-origin'
    }).addTo(map);

    var tileErrorEl = root.querySelector('[data-pin-tile-error]');
    var tileErrorCount = 0;
    var tileErrorShown = false;
    tileLayer.on('tileerror', function () {
      tileErrorCount += 1;
      if (tileErrorCount >= 5 && !tileErrorShown) {
        tileErrorShown = true;
        if (tileErrorEl) {
          tileErrorEl.textContent = "Map couldn't load. You can still save your address.";
          tileErrorEl.hidden = false;
        } else {
          showMessage("Map couldn't load. You can still save your address.");
        }
      }
    });

    var marker = null;

    function updateStatus(saved) {
      if (chipEl) {
        chipEl.textContent = saved ? 'Pin saved ✓' : 'Pin not set';
        chipEl.classList.toggle('is-saved', saved);
      }
      if (clearBtn) {
        clearBtn.hidden = !saved;
      }
    }

    function showMessage(text) {
      if (!msgEl) return;
      msgEl.textContent = text || '';
      msgEl.hidden = !text;
    }

    function placeMarker(lat, lng, source, panZoom) {
      var rLat = round7(lat);
      var rLng = round7(lng);
      if (marker) {
        marker.setLatLng([rLat, rLng]);
      } else {
        marker = window.L.marker([rLat, rLng], { draggable: true }).addTo(map);
        marker.on('dragend', function () {
          var pos = marker.getLatLng();
          placeMarker(pos.lat, pos.lng, 'pin', false);
        });
      }
      if (panZoom) {
        map.setView([rLat, rLng], PIN_ZOOM);
      }
      syncField(latInput, rLat.toFixed(7));
      syncField(lngInput, rLng.toFixed(7));
      syncField(srcInput, source || 'pin');
      updateStatus(true);
      showMessage('');
      if (changedNote) changedNote.hidden = true;
    }

    function clearPin() {
      if (marker) {
        map.removeLayer(marker);
        marker = null;
      }
      syncField(latInput, '');
      syncField(lngInput, '');
      syncField(srcInput, '');
      updateStatus(false);
      showMessage('');
      if (changedNote) changedNote.hidden = true;
    }

    if (hasInitPin) {
      marker = window.L.marker([initLat, initLng], { draggable: true }).addTo(map);
      marker.on('dragend', function () {
        var pos = marker.getLatLng();
        placeMarker(pos.lat, pos.lng, 'pin', false);
      });
      updateStatus(true);
    } else {
      updateStatus(false);
    }

    map.on('click', function (e) {
      if (!e || !e.latlng) return;
      placeMarker(e.latlng.lat, e.latlng.lng, 'pin', false);
    });

    if (gpsBtn) {
      gpsBtn.addEventListener('click', function () {
        if (!navigator.geolocation) {
          showMessage("Couldn't get your location. Drag the pin to your door instead.");
          return;
        }
        gpsBtn.disabled = true;
        showMessage('');
        navigator.geolocation.getCurrentPosition(
          function (pos) {
            gpsBtn.disabled = false;
            placeMarker(pos.coords.latitude, pos.coords.longitude, 'gps', true);
          },
          function () {
            gpsBtn.disabled = false;
            showMessage("Couldn't get your location. Drag the pin to your door instead.");
          },
          { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
        );
      });
    }

    if (clearBtn) {
      clearBtn.addEventListener('click', clearPin);
    }

    // Warn if customer edits address text while keeping an existing pin.
    if (hasInitPin && changedNote) {
      var form = root.closest('form');
      if (form) {
        form.querySelectorAll('input[name="address_line_1"], input[name="address_line_2"], input[id="addr-line-1"], input[id="addr-line-2"]').forEach(function (field) {
          field.addEventListener('input', function () {
            if (marker) changedNote.hidden = false;
          });
        });
      }
    }

    root._leafletMap = map;
    root.dataset.pinReady = '1';

    setTimeout(function () {
      map.invalidateSize();
    }, 120);
  }

  function scan() {
    document.querySelectorAll('[data-address-pin]').forEach(initPicker);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scan);
  } else {
    scan();
  }

  document.addEventListener('livewire:navigated', scan);
  document.addEventListener('livewire:initialized', function () {
    scan();
    if (window.Livewire && window.Livewire.hook) {
      window.Livewire.hook('morph.updated', function () {
        setTimeout(scan, 50);
      });
    }
  });

  window.naatiInitAddressPins = scan;
})();
