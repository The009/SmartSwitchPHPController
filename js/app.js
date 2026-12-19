/*!
 * SmartSwitchPHPController v2 Front-End
 * Built for jQuery 4.1.0, Bootstrap 5.3.9, Chart.js 4.6.3, SortableJS 1.15.7
 */
(function ($) {
  'use strict';

  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

  const app = {
    csrf: $('meta[name="csrf-token"]').attr('content') || '',
    config: { pollInterval: 10, timeout: 2.0, broadcastAddress: '255.255.255.255', discoverWait: 2.0, authEnabled: false },
    models: {},
    devices: [],
    groups: [],
    states: {},
    commands: [],
    pollTimer: null,
    pollPaused: false,
    polling: false,
    sortable: null,
    activeDeviceId: null,
    activeCommands: [],
    dayChart: null,
    monthChart: null,
    pendingConfirm: null,
  };

  // Bootstrap modal instances
  const modals = {};

  // ── Helpers ───────────────────────────────────────────────────────────────
  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function toast(message, type = 'success') {
    const bg = type === 'danger' ? 'text-bg-danger' : type === 'warning' ? 'text-bg-warning' : 'text-bg-success';
    const id = 't_' + Date.now() + '_' + Math.floor(Math.random() * 1000);
    const html = `
      <div id="${id}" class="toast align-items-center ${bg} border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
          <div class="toast-body">${esc(message)}</div>
          <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
      </div>`;
    $('#toastContainer').append(html);
    const el = document.getElementById(id);
    const instance = new bootstrap.Toast(el, { delay: 3500 });
    el.addEventListener('hidden.bs.toast', () => $(el).remove());
    instance.show();
  }

  function extractAjaxError(xhr, textStatus, errorThrown) {
    if (xhr.status === 401) {
      window.location.reload();
    }
    if (xhr.responseJSON?.error) {
      return xhr.responseJSON.error;
    }
    if (textStatus === 'parsererror') {
      const body = String(xhr.responseText || '').trim();
      if (body.startsWith('<?php')) {
        return 'PHP is not executing api.php (raw PHP code was returned). Serve this app with a PHP web server.';
      }
      const snippet = body.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200);
      return snippet ? `Invalid JSON from server: ${snippet}` : `Invalid JSON response (${errorThrown || 'parse error'})`;
    }
    return xhr.statusText || errorThrown || 'Request failed';
  }

  function apiGet(action, params = {}) {
    const qs = new URLSearchParams({ action, ...params }).toString();
    return $.ajax({
      url: 'api.php?' + qs,
      method: 'GET',
      dataType: 'json',
    }).then(
      res => res.data,
      (xhr, textStatus, errorThrown) => $.Deferred().reject(extractAjaxError(xhr, textStatus, errorThrown)).promise()
    );
  }

  function apiPost(action, payload = {}) {
    return $.ajax({
      url: 'api.php?action=' + encodeURIComponent(action),
      method: 'POST',
      contentType: 'application/json; charset=utf-8',
      dataType: 'json',
      headers: { 'X-CSRF-Token': app.csrf },
      data: JSON.stringify(payload),
    }).then(
      res => res.data,
      (xhr, textStatus, errorThrown) => $.Deferred().reject(extractAjaxError(xhr, textStatus, errorThrown)).promise()
    );
  }

  function formatUptime(seconds) {
    if (seconds == null || seconds <= 0) return '—';
    const d = Math.floor(seconds / 86400);
    const h = Math.floor((seconds % 86400) / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const parts = [];
    if (d) parts.push(d + 'd');
    if (h) parts.push(h + 'h');
    parts.push(m + 'm');
    return parts.join(' ');
  }

  function minsToTime(mins) {
    const h = String(Math.floor(mins / 60) % 24).padStart(2, '0');
    const m = String(mins % 60).padStart(2, '0');
    return `${h}:${m}`;
  }

  function timeToMins(str) {
    const [h, m] = String(str || '00:00').split(':').map(Number);
    return (h || 0) * 60 + (m || 0);
  }

  function formatWday(wday) {
    if (!Array.isArray(wday) || wday.length !== 7) return 'Once';
    const active = DAYS.filter((_, i) => wday[i]);
    if (active.length === 7) return 'Every day';
    if (active.length === 5 && !wday[0] && !wday[6]) return 'Weekdays';
    if (active.length === 2 && wday[0] && wday[6]) return 'Weekends';
    return active.length ? active.join(', ') : 'Once';
  }

  function buildDayPicker($container, prefix, defaultMask = [0, 1, 1, 1, 1, 1, 0]) {
    let html = '';
    DAYS.forEach((day, idx) => {
      const id = `${prefix}_d${idx}`;
      const checked = defaultMask[idx] ? 'checked' : '';
      html += `
        <input type="checkbox" class="btn-check" id="${id}" value="${idx}" autocomplete="off" ${checked}>
        <label class="btn btn-outline-secondary" for="${id}">${day}</label>`;
    });
    $container.html(html);
  }

  function readDayPicker($container) {
    const wday = [0, 0, 0, 0, 0, 0, 0];
    $container.find('input[type="checkbox"]:checked').each(function () {
      wday[Number($(this).val())] = 1;
    });
    return wday;
  }

  function getDevice(id) {
    return app.devices.find(d => d.id === id) || null;
  }

  function getCaps(device, state) {
    return state?.capabilities || device?.capabilities || { kind: 'plug', icon: 'bi-plug' };
  }

  // ── Rendering: Summary, Groups, Devices ───────────────────────────────────
  function renderSummary() {
    const total = app.devices.length;
    let on = 0, off = 0, offline = 0;
    app.devices.forEach(d => {
      const s = app.states[d.id];
      if (!s) return;
      if (!s.online) {
        offline++;
      } else if (s.on) {
        on++;
      } else {
        off++;
      }
    });
    $('#statTotal').text(`${total} device${total === 1 ? '' : 's'}`);
    $('#statOn').text(`${on} on`);
    $('#statOff').text(`${off} off`);
    $('#statOffline').text(`${offline} offline`).toggleClass('d-none', offline === 0);
  }

  function renderGroupControls() {
    const $filter = $('#filterGroup');
    const current = $filter.val() || '';
    let opts = '<option value="">All Groups</option>';
    app.groups.forEach(g => {
      opts += `<option value="${esc(g)}">${esc(g)}</option>`;
    });
    $filter.html(opts).val(current);

    let datalist = '';
    app.groups.forEach(g => { datalist += `<option value="${esc(g)}">`; });
    $('#groupSuggestions').html(datalist);

    const $grid = $('#groupsGrid');
    if (app.devices.length === 0) {
      $('#groupsSection').addClass('d-none');
      return;
    }
    $('#groupsSection').removeClass('d-none');

    const cards = [{ name: 'All Devices', groupKey: 'all', members: app.devices }];
    app.groups.forEach(g => {
      cards.push({
        name: g,
        groupKey: g,
        members: app.devices.filter(d => d.group.toLowerCase() === g.toLowerCase()),
      });
    });

    let html = '';
    cards.forEach(card => {
      const onCount = card.members.filter(d => app.states[d.id]?.online && app.states[d.id]?.on).length;
      html += `
        <div class="col-12 col-sm-6 col-lg-4 col-xl-3">
          <div class="card group-card h-100">
            <div class="card-body py-3 d-flex flex-column justify-content-between gap-2">
              <div class="d-flex justify-content-between align-items-start">
                <div>
                  <h3 class="h6 mb-0">${esc(card.name)}</h3>
                  <div class="small text-body-secondary">${onCount} / ${card.members.length} on</div>
                </div>
                <div class="btn-group btn-group-sm">
                  <button type="button" class="btn btn-success js-group-power" data-group="${esc(card.groupKey)}" data-on="1">On</button>
                  <button type="button" class="btn btn-dark js-group-power" data-group="${esc(card.groupKey)}" data-on="0">Off</button>
                </div>
              </div>
            </div>
          </div>
        </div>`;
    });
    $grid.html(html);
  }

  function deviceCardHtml(d) {
    const s = app.states[d.id];
    const caps = getCaps(d, s);
    const online = s ? s.online : null;
    const isOn = online === true && s.on === true;
    const isOff = online === true && s.on === false;

    const cardStateClass = online === false ? 'is-offline' : isOn ? 'is-on' : isOff ? 'is-off' : '';
    const switchStateClass = online === false ? 'state-offline' : isOn ? 'state-on' : 'state-off';
    const switchLabel = online === false ? 'OFFLINE' : isOn ? 'ON' : isOff ? 'OFF' : '...';
    const accentStyle = d.color ? `style="border-top-color: ${esc(d.color)};"` : '';

    const metaParts = [];
    if (d.model || s?.model) metaParts.push(esc((s?.model || d.model).replace(/\(.*$/, '')));
    if (d.outlet) metaParts.push(`Outlet #${d.outlet}`);
    if (d.group) metaParts.push(esc(d.group));

    const wattsBadge = s?.energy?.power != null
      ? `<span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle"><i class="bi bi-lightning-charge-fill"></i> ${s.energy.power.toFixed(1)} W</span>`
      : '';

    let extraControls = '';
    if (caps.dimmable && online !== false) {
      const bVal = s?.brightness ?? 50;
      extraControls += `
        <div class="mt-2 pt-2 border-top">
          <div class="d-flex justify-content-between small text-body-secondary mb-1">
            <span>Brightness</span>
            <span class="js-card-bval">${bVal}%</span>
          </div>
          <input type="range" class="form-range js-card-brightness" data-id="${esc(d.id)}" min="1" max="100" value="${bVal}">
        </div>`;
    }

    if (caps.kind === 'strip' && !d.outlet && Array.isArray(s?.children) && s.children.length > 0) {
      let pills = '';
      s.children.forEach(c => {
        const cls = c.on ? 'state-on' : 'state-off';
        pills += `<button type="button" class="outlet-pill-btn ${cls} js-card-outlet" data-id="${esc(d.id)}" data-child="${esc(c.id)}" data-on="${c.on ? 0 : 1}" title="${esc(c.alias)}">${c.index}: ${esc(c.alias.slice(0, 12))}</button>`;
      });
      extraControls += `<div class="mt-2 pt-2 border-top d-flex flex-wrap gap-1">${pills}</div>`;
    }

    const offlineNote = online === false
      ? `<div class="small text-danger mt-2 text-truncate" title="${esc(s.error || '')}"><i class="bi bi-wifi-off me-1"></i>${esc(s.error || 'Unreachable')}</div>`
      : '';

    return `
      <div class="col-12 col-sm-6 col-lg-4 col-xl-3 js-device-col" data-id="${esc(d.id)}">
        <div class="card device-card h-100 ${cardStateClass}" ${accentStyle}>
          <div class="card-body d-flex flex-column">
            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
              <div class="d-flex align-items-start gap-2 min-w-0">
                <span class="drag-handle pt-1" title="Drag to reorder"><i class="bi bi-grip-vertical"></i></span>
                <div class="min-w-0">
                  <h3 class="h6 mb-0 text-truncate" title="${esc(d.name)}">${esc(d.name)}</h3>
                  <div class="small text-body-secondary text-truncate">${metaParts.join(' &middot; ') || esc(d.host)}</div>
                </div>
              </div>
              <div class="d-flex align-items-center gap-1 flex-shrink-0">
                ${wattsBadge}
                <button type="button" class="btn btn-sm btn-link text-body-secondary p-1 js-open-detail" data-id="${esc(d.id)}" title="Controls, Energy, Schedules & Commands">
                  <i class="bi bi-sliders"></i>
                </button>
              </div>
            </div>

            <button type="button"
              class="light-switch-btn ${switchStateClass} js-toggle-power mt-auto"
              data-id="${esc(d.id)}"
              data-next="${isOn ? 0 : 1}"
              ${online === false ? 'title="Device appears offline — click to retry"' : ''}>
              <span class="d-flex align-items-center gap-2">
                <i class="bi ${esc(caps.icon || 'bi-power')} switch-icon"></i>
                <span>${isOn ? 'Turn Off' : 'Turn On'}</span>
              </span>
              <span class="switch-state-label">${switchLabel}</span>
            </button>

            ${extraControls}
            ${offlineNote}
          </div>
          <div class="card-footer bg-transparent border-top-0 pt-0 pb-2 px-3 d-flex justify-content-between align-items-center small text-body-secondary">
            <span class="text-truncate">${esc(d.host)}:${d.port}</span>
            <div class="d-flex gap-2">
              <a href="#" class="link-secondary text-decoration-none js-open-edit" data-id="${esc(d.id)}">Edit</a>
              <a href="#" class="link-primary text-decoration-none js-open-detail" data-id="${esc(d.id)}">Details</a>
            </div>
          </div>
        </div>
      </div>`;
  }

  function renderDevices() {
    const query = ($('#filterSearch').val() || '').toLowerCase().trim();
    const groupFilter = $('#filterGroup').val() || '';

    const filtered = app.devices.filter(d => {
      if (groupFilter && d.group.toLowerCase() !== groupFilter.toLowerCase()) return false;
      if (query) {
        const hay = `${d.name} ${d.host} ${d.model} ${d.group}`.toLowerCase();
        if (!hay.includes(query)) return false;
      }
      return true;
    });

    const $grid = $('#devicesGrid');
    if (app.devices.length === 0) {
      $grid.empty();
      $('#emptyDevicesState').removeClass('d-none');
    } else {
      $('#emptyDevicesState').addClass('d-none');
      $grid.html(filtered.map(deviceCardHtml).join(''));
    }

    initSortable();
    renderSummary();
    renderGroupControls();
  }

  function initSortable() {
    if (app.sortable) {
      app.sortable.destroy();
      app.sortable = null;
    }
    const el = document.getElementById('devicesGrid');
    if (!el || typeof Sortable === 'undefined') return;
    app.sortable = Sortable.create(el, {
      animation: 150,
      handle: '.drag-handle',
      ghostClass: 'sortable-ghost',
      onEnd() {
        const ids = [];
        $('#devicesGrid .js-device-col').each(function () {
          ids.push($(this).data('id'));
        });
        // Update local order
        const byId = Object.fromEntries(app.devices.map(d => [d.id, d]));
        const reordered = ids.map(id => byId[id]).filter(Boolean);
        app.devices.forEach(d => {
          if (!ids.includes(d.id)) reordered.push(d);
        });
        app.devices = reordered;
        apiPost('device_reorder', { ids: app.devices.map(d => d.id) }).fail(err => toast(err, 'danger'));
      },
    });
  }

  // ── Polling ───────────────────────────────────────────────────────────────
  function updatePollIndicator() {
    const $dot = $('#pollDot');
    const interval = app.config.pollInterval;
    $dot.removeClass('paused busy');
    if (app.polling) {
      $dot.addClass('busy');
    } else if (app.pollPaused || interval <= 0) {
      $dot.addClass('paused');
    }
    if (interval <= 0) {
      $('#pollStatusLabel').text('Manual');
    } else if (app.pollPaused) {
      $('#pollStatusLabel').text('Paused');
    } else {
      $('#pollStatusLabel').text(`Auto (${interval}s)`);
    }
  }

  function schedulePoll() {
    clearTimeout(app.pollTimer);
    updatePollIndicator();
    if (app.pollPaused || app.config.pollInterval <= 0) return;
    app.pollTimer = setTimeout(() => {
      if (document.hidden) {
        schedulePoll();
        return;
      }
      refreshAllStates(true);
    }, app.config.pollInterval * 1000);
  }

  function refreshAllStates(silent = false) {
    if (app.polling) return;
    if (app.devices.length === 0) {
      schedulePoll();
      return;
    }
    app.polling = true;
    updatePollIndicator();
    apiGet('states').done(data => {
      app.states = data.states || {};
      $('#lastUpdatedLabel').text('Updated ' + new Date().toLocaleTimeString());
      renderDevices();
      if (app.activeDeviceId && $('#detailModal').hasClass('show')) {
        renderDetailControls();
      }
    }).fail(err => {
      if (!silent) toast(err, 'danger');
    }).always(() => {
      app.polling = false;
      schedulePoll();
    });
  }

  // ── Device Add / Edit / Delete ────────────────────────────────────────────
  function populateModelSelect() {
    let html = '<option value="">Auto-detect</option>';
    Object.entries(app.models).forEach(([groupLabel, list]) => {
      html += `<optgroup label="${esc(groupLabel)}">`;
      list.forEach(m => { html += `<option value="${esc(m)}">${esc(m)}</option>`; });
      html += '</optgroup>';
    });
    $('#devModel').html(html);
  }

  function openDeviceForm(device = null) {
    const validator = $('#deviceForm').validate();
    validator.resetForm();
    $('#deviceForm .error').removeClass('error');

    if (device) {
      $('#deviceFormTitle').text('Edit Device');
      $('#devId').val(device.id);
      $('#devName').val(device.name);
      $('#devHost').val(device.host);
      $('#devPort').val(device.port);
      $('#devModel').val(device.model || '');
      $('#devOutlet').val(device.outlet ?? '');
      $('#devGroup').val(device.group || '');
      $('#devColor').val(device.color || '');
      if (/^#[0-9a-f]{6}$/i.test(device.color || '')) {
        $('#devColorPicker').val(device.color);
      }
      $('#btnDeleteDevice').removeClass('d-none');
    } else {
      $('#deviceFormTitle').text('Add Device');
      $('#devId').val('');
      $('#devName').val('');
      $('#devHost').val('');
      $('#devPort').val(9999);
      $('#devModel').val('');
      $('#devOutlet').val('');
      $('#devGroup').val('');
      $('#devColor').val('');
      $('#btnDeleteDevice').addClass('d-none');
    }
    modals.deviceForm.show();
  }

  // ── Network Discovery ─────────────────────────────────────────────────────
  function runDiscovery() {
    const broadcast = $('#discoverBroadcast').val().trim() || app.config.broadcastAddress;
    $('#discoverStatus').html('<span class="spinner-border spinner-border-sm me-2"></span>Scanning ' + esc(broadcast) + '...');
    $('#discoverResults').empty();
    $('#btnRunDiscover').prop('disabled', true);

    apiGet('discover', { broadcast }).done(data => {
      const found = data.found || [];
      if (found.length === 0) {
        $('#discoverStatus').text(`No TP-Link Kasa devices responded on ${data.broadcast}. Ensure devices are on the same subnet and port 9999 UDP is allowed.`);
        return;
      }
      $('#discoverStatus').text(`Found ${found.length} device${found.length === 1 ? '' : 's'} on ${data.broadcast}.`);
      let html = '';
      found.forEach((item, idx) => {
        const existingBadge = item.configuredAs.length
          ? `<span class="badge text-bg-secondary ms-2">Configured as: ${esc(item.configuredAs.join(', '))}</span>`
          : '';
        const outletsBtn = item.children && item.children.length > 0
          ? `<button type="button" class="btn btn-sm btn-outline-success js-discover-add-outlets" data-idx="${idx}">Add All ${item.children.length} Outlets</button>`
          : '';
        html += `
          <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <div class="fw-semibold">${esc(item.alias)} ${existingBadge}</div>
              <div class="small text-body-secondary">${esc(item.host)} &middot; ${esc(item.model || 'Unknown')} &middot; MAC ${esc(item.mac || '—')}</div>
            </div>
            <div class="d-flex gap-2">
              ${outletsBtn}
              <button type="button" class="btn btn-sm btn-success js-discover-add" data-idx="${idx}">
                <i class="bi bi-plus-lg"></i> Add
              </button>
            </div>
          </div>`;
      });
      $('#discoverResults').html(html).data('found', found);
    }).fail(err => {
      $('#discoverStatus').html(`<span class="text-danger">${esc(err)}</span>`);
    }).always(() => {
      $('#btnRunDiscover').prop('disabled', false);
    });
  }

  // ── Device Detail Modal ───────────────────────────────────────────────────
  function activeChildId() {
    const d = getDevice(app.activeDeviceId);
    if (!d || d.outlet) return null;
    const val = $('#detailChildSelect').val();
    return val || null;
  }

  function openDetailModal(id) {
    const d = getDevice(id);
    if (!d) return;
    app.activeDeviceId = id;
    $('#detailTitle').text(d.name);
    $('#detailSubtitle').text(`${d.host}:${d.port}${d.model ? ' · ' + d.model : ''}`);
    $('#cmdOutput, #advCmdOutput').text('{}');

    // Switch back to Controls tab
    bootstrap.Tab.getOrCreateInstance(document.getElementById('tab-controls')).show();

    renderDetailControls();
    modals.detail.show();

    // Fetch fresh state + supported commands in parallel
    apiGet('device_state', { id }).done(data => {
      app.states[id] = data.state;
      renderDetailControls();
      renderDevices();
    }).fail(err => toast(err, 'warning'));

    apiGet('commands', { id }).done(data => {
      app.activeCommands = data.commands || [];
      renderCommandDropdowns();
    });
  }

  function renderDetailControls() {
    const d = getDevice(app.activeDeviceId);
    if (!d) return;
    const s = app.states[d.id];
    const caps = getCaps(d, s);
    const online = s ? s.online : null;
    const isOn = online === true && s.on === true;

    // Tab visibility based on capabilities
    $('#tabItemEnergy').toggleClass('d-none', !caps.energy);
    $('#tabItemTimers').toggleClass('d-none', caps.kind === 'bulb');

    // Power switch button (black = off, green = on)
    const $pBtn = $('#detailPowerBtn');
    $pBtn.removeClass('state-on state-off state-offline')
      .addClass(online === false ? 'state-offline' : isOn ? 'state-on' : 'state-off')
      .data('next', isOn ? 0 : 1);
    $('#detailPowerText').text(isOn ? 'Switch is ON — Click to Turn Off' : 'Switch is OFF — Click to Turn On');
    $('#detailPowerBadge').text(online === false ? 'OFFLINE' : isOn ? 'ON' : 'OFF');

    // Dimmer / Bulb brightness
    $('#detailDimmerBox').toggleClass('d-none', !caps.dimmable);
    if (caps.dimmable) {
      const b = s?.brightness ?? 50;
      $('#detailBrightness').val(b);
      $('#detailBrightnessVal').text(b + '%');
    }

    // Bulb color temp & HSV
    const isBulb = caps.kind === 'bulb';
    $('#detailBulbBox').toggleClass('d-none', !isBulb || (!caps.colorTemp && !caps.color));
    $('#detailColorTempWrap').toggleClass('d-none', !caps.colorTemp);
    $('#detailColorWrap').toggleClass('d-none', !caps.color);
    if (isBulb && s?.light) {
      if (caps.colorTemp) {
        $('#detailColorTemp').attr('min', caps.minColorTemp || 2500).attr('max', caps.maxColorTemp || 6500)
          .val(s.light.colorTemp || caps.minColorTemp || 2700);
        $('#detailColorTempVal').text((s.light.colorTemp || 2700) + ' K');
      }
      if (caps.color) {
        $('#detailHue').val(s.light.hue ?? 0);
        $('#detailHueVal').text(s.light.hue ?? 0);
        $('#detailSat').val(s.light.saturation ?? 100);
        $('#detailSatVal').text(s.light.saturation ?? 100);
      }
    }

    // Multi-outlet strip controls & child selector
    const children = (!d.outlet && Array.isArray(s?.children)) ? s.children : [];
    $('#detailOutletsBox').toggleClass('d-none', children.length === 0);
    $('#detailOutletBar').toggleClass('d-none', children.length === 0);
    if (children.length > 0) {
      let listHtml = '';
      let selHtml = '';
      children.forEach(c => {
        const cls = c.on ? 'state-on' : 'state-off';
        listHtml += `
          <button type="button" class="light-switch-btn ${cls} py-2 js-detail-outlet" style="min-height:48px" data-child="${esc(c.id)}" data-on="${c.on ? 0 : 1}">
            <span>#${c.index} ${esc(c.alias)}</span>
            <span class="switch-state-label">${c.on ? 'ON' : 'OFF'}</span>
          </button>`;
        selHtml += `<option value="${esc(c.id)}">#${c.index} — ${esc(c.alias)}</option>`;
      });
      $('#detailOutletsList').html(listHtml);
      const prevChild = $('#detailChildSelect').val();
      $('#detailChildSelect').html(selHtml);
      if (prevChild && children.some(c => c.id === prevChild)) {
        $('#detailChildSelect').val(prevChild);
      }
    }

    // Status LED button
    $('#detailQuickRow').toggleClass('d-none', isBulb);
    if (!isBulb) {
      const ledOff = s?.ledOff;
      $('#btnToggleLed').data('nextOff', ledOff ? 0 : 1);
      $('#btnToggleLedLabel').text(ledOff === true ? 'Turn Status LED On' : ledOff === false ? 'Turn Status LED Off' : 'Toggle Status LED');
    }

    // Info table
    const info = [
      ['Status', online === false ? '<span class="text-danger">Offline</span>' : online === true ? (isOn ? '<span class="text-success fw-semibold">Online (ON)</span>' : '<span class="fw-semibold">Online (OFF)</span>') : 'Unknown'],
      ['Device Type', esc(caps.kindLabel || caps.kind)],
      ['Model', esc(s?.model || d.model || '—')],
      ['Device Alias', esc(s?.alias || '—')],
      ['Host / Port', esc(`${d.host}:${d.port}`)],
      ['MAC Address', esc(s?.mac || '—')],
      ['Signal (RSSI)', s?.rssi != null ? `${s.rssi} dBm` : '—'],
      ['On Time', formatUptime(s?.onTime)],
      ['Firmware', esc(s?.swVer || '—')],
      ['Hardware', esc(s?.hwVer || '—')],
    ];
    $('#detailInfoList').html(info.map(([k, v]) => `<dt class="col-5 text-body-secondary">${k}</dt><dd class="col-7 mb-1 text-break">${v}</dd>`).join(''));
  }

  // ── Energy Tab ────────────────────────────────────────────────────────────
  function initEnergySelectors() {
    const now = new Date();
    let mHtml = '';
    MONTHS.forEach((m, i) => { mHtml += `<option value="${i + 1}">${m}</option>`; });
    $('#emMonth').html(mHtml).val(now.getMonth() + 1);

    let yHtml = '';
    for (let y = now.getFullYear(); y >= now.getFullYear() - 5; y--) {
      yHtml += `<option value="${y}">${y}</option>`;
    }
    $('#emYear').html(yHtml).val(now.getFullYear());
  }

  function loadEnergyTab() {
    const id = app.activeDeviceId;
    if (!id) return;
    const year = $('#emYear').val();
    const month = $('#emMonth').val();
    const childId = activeChildId() || '';

    apiGet('energy', { id, year, month, childId }).done(data => {
      const rt = data.realtime || {};
      $('#emPower').text(rt.power != null ? rt.power.toFixed(2) + ' W' : '—');
      $('#emVoltage').text(rt.voltage != null ? rt.voltage.toFixed(1) + ' V' : '—');
      $('#emCurrent').text(rt.current != null ? rt.current.toFixed(3) + ' A' : '—');
      $('#emTotal').text(rt.total != null ? rt.total.toFixed(3) + ' kWh' : '—');

      const days = data.days || [];
      const months = data.months || [];

      if (app.dayChart) app.dayChart.destroy();
      app.dayChart = new Chart(document.getElementById('energyDayChart'), {
        type: 'bar',
        data: {
          labels: days.map(x => `Day ${x.day}`),
          datasets: [{ label: 'kWh', data: days.map(x => x.kwh), backgroundColor: '#198754' }],
        },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } },
      });

      if (app.monthChart) app.monthChart.destroy();
      app.monthChart = new Chart(document.getElementById('energyMonthChart'), {
        type: 'bar',
        data: {
          labels: months.map(x => MONTHS[(x.month || 1) - 1] || x.month),
          datasets: [{ label: 'kWh', data: months.map(x => x.kwh), backgroundColor: '#0d6efd' }],
        },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } },
      });
    }).fail(err => toast(err, 'danger'));
  }

  // ── Schedules Tab ─────────────────────────────────────────────────────────
  function loadSchedulesTab() {
    const id = app.activeDeviceId;
    if (!id) return;
    const childId = activeChildId();
    $('#schedulesList').html('<div class="list-group-item text-body-secondary small">Loading schedules...</div>');

    apiPost('command', { id, command: 'schedule.get_rules', childId }).done(data => {
      const res = data.result || {};
      $('#schedOverallEnable').prop('checked', Boolean(res.enable));
      const rules = res.rule_list || [];
      if (rules.length === 0) {
        $('#schedulesList').html('<div class="list-group-item text-body-secondary small">No schedule rules configured on this device.</div>');
        return;
      }
      let html = '';
      rules.forEach(r => {
        const actionBadge = r.sact === 1
          ? '<span class="badge text-bg-success">Turn On</span>'
          : '<span class="badge text-bg-dark">Turn Off</span>';
        html += `
          <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <div class="fw-semibold">${esc(r.name || 'Schedule')} ${actionBadge} ${r.enable ? '' : '<span class="badge text-bg-secondary">Disabled</span>'}</div>
              <div class="small text-body-secondary">${minsToTime(r.smin || 0)} &middot; ${esc(formatWday(r.wday))}</div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger js-delete-schedule" data-rule="${esc(r.id)}">
              <i class="bi bi-trash"></i>
            </button>
          </div>`;
      });
      $('#schedulesList').html(html);
    }).fail(err => {
      $('#schedulesList').html(`<div class="list-group-item text-danger small">${esc(err)}</div>`);
    });
  }

  // ── Timers & Away Tab ─────────────────────────────────────────────────────
  function loadTimersTab() {
    const id = app.activeDeviceId;
    if (!id) return;
    const childId = activeChildId();

    $('#countdownList').html('<div class="list-group-item text-body-secondary small">Loading...</div>');
    apiPost('command', { id, command: 'count_down.get_rules', childId }).done(data => {
      const rules = data.result?.rule_list || [];
      if (rules.length === 0) {
        $('#countdownList').html('<div class="list-group-item text-body-secondary small">No active countdown timers.</div>');
        return;
      }
      $('#countdownList').html(rules.map(r => `
        <div class="list-group-item d-flex justify-content-between align-items-center">
          <div>
            <div class="fw-semibold">${esc(r.name || 'Countdown')} &mdash; ${r.act ? 'Turn On' : 'Turn Off'}</div>
            <div class="small text-body-secondary">Remaining: ${formatUptime(r.remain ?? r.delay)}</div>
          </div>
          <button type="button" class="btn btn-sm btn-outline-danger js-delete-countdown" data-rule="${esc(r.id)}"><i class="bi bi-trash"></i></button>
        </div>`).join(''));
    }).fail(err => $('#countdownList').html(`<div class="list-group-item text-danger small">${esc(err)}</div>`));

    $('#awayList').html('<div class="list-group-item text-body-secondary small">Loading...</div>');
    apiPost('command', { id, command: 'anti_theft.get_rules', childId }).done(data => {
      const res = data.result || {};
      $('#awayOverallEnable').prop('checked', Boolean(res.enable));
      const rules = res.rule_list || [];
      if (rules.length === 0) {
        $('#awayList').html('<div class="list-group-item text-body-secondary small">No away-mode rules configured.</div>');
        return;
      }
      $('#awayList').html(rules.map(r => `
        <div class="list-group-item d-flex justify-content-between align-items-center">
          <div>
            <div class="fw-semibold">${esc(r.name || 'Away rule')}</div>
            <div class="small text-body-secondary">${minsToTime(r.smin || 0)} &ndash; ${minsToTime(r.emin || 0)} &middot; ${esc(formatWday(r.wday))}</div>
          </div>
          <button type="button" class="btn btn-sm btn-outline-danger js-delete-away" data-rule="${esc(r.id)}"><i class="bi bi-trash"></i></button>
        </div>`).join(''));
    }).fail(err => $('#awayList').html(`<div class="list-group-item text-danger small">${esc(err)}</div>`));
  }

  // ── Dynamic Command Runner (Safe + Advanced/Dangerous) ────────────────────
  function buildCommandSelect($select, list) {
    const byCat = {};
    list.forEach(c => {
      (byCat[c.categoryLabel] ||= []).push(c);
    });
    let html = '';
    Object.entries(byCat).forEach(([cat, cmds]) => {
      html += `<optgroup label="${esc(cat)}">`;
      cmds.forEach(c => {
        html += `<option value="${esc(c.key)}">${esc(c.label)} (${esc(c.key)})</option>`;
      });
      html += '</optgroup>';
    });
    $select.html(html);
  }

  function renderCommandFields(cmd, $fieldsBox, $descBox) {
    if (!cmd) {
      $descBox.text('');
      $fieldsBox.empty();
      return;
    }
    $descBox.text(cmd.description || '');
    let html = '';
    (cmd.fields || []).forEach(f => {
      const fid = 'cf_' + cmd.key.replace(/\W/g, '_') + '_' + f.name;
      const req = f.required ? 'required' : '';
      const def = f.default ?? '';
      let input = '';
      if (f.type === 'select') {
        let opts = f.required ? '' : '<option value="">(unchanged)</option>';
        Object.entries(f.options || {}).forEach(([val, lbl]) => {
          const sel = String(val) === String(def) ? 'selected' : '';
          opts += `<option value="${esc(val)}" ${sel}>${esc(lbl)}</option>`;
        });
        input = `<select class="form-select form-select-sm" id="${fid}" name="${esc(f.name)}" ${req}>${opts}</select>`;
      } else if (f.type === 'bool') {
        const checked = def ? 'checked' : '';
        input = `<div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="${fid}" name="${esc(f.name)}" ${checked}></div>`;
      } else if (f.type === 'json') {
        input = `<textarea class="form-control form-control-sm font-monospace" id="${fid}" name="${esc(f.name)}" rows="5" ${req}>${esc(def)}</textarea>`;
      } else {
        const itype = f.type === 'int' || f.type === 'float' ? 'number' : f.type === 'password' ? 'password' : 'text';
        const step = f.type === 'float' ? 'any' : '1';
        const minAttr = f.min != null ? `min="${f.min}"` : '';
        const maxAttr = f.max != null ? `max="${f.max}"` : '';
        input = `<input type="${itype}" class="form-control form-control-sm" id="${fid}" name="${esc(f.name)}" value="${esc(def)}" ${itype === 'number' ? `step="${step}" ${minAttr} ${maxAttr}` : ''} ${req}>`;
      }
      const help = f.help ? `<div class="form-text">${esc(f.help)}</div>` : '';
      html += `<div class="mb-2"><label class="form-label small mb-1" for="${fid}">${esc(f.label)}</label>${input}${help}</div>`;
    });
    $fieldsBox.html(html);
  }

  function collectCommandParams(cmd, $fieldsBox) {
    const params = {};
    (cmd.fields || []).forEach(f => {
      const $el = $fieldsBox.find(`[name="${f.name}"]`);
      if (f.type === 'bool') {
        params[f.name] = $el.is(':checked');
      } else {
        const val = $el.val();
        if (val !== '' && val != null) {
          params[f.name] = val;
        }
      }
    });
    return params;
  }

  function renderCommandDropdowns() {
    const safe = app.activeCommands.filter(c => !c.dangerous);
    const danger = app.activeCommands.filter(c => c.dangerous);
    buildCommandSelect($('#cmdSelect'), safe);
    buildCommandSelect($('#advCmdSelect'), danger);
    renderCommandFields(safe[0], $('#cmdFields'), $('#cmdDescription'));
    renderCommandFields(danger[0], $('#advCmdFields'), $('#advCmdDescription'));
  }

  function askDangerousConfirm(message, onConfirm) {
    $('#confirmMessage').text(message);
    app.pendingConfirm = onConfirm;
    modals.confirm.show();
  }

  // ── Settings Modal ────────────────────────────────────────────────────────
  function openSettingsModal() {
    $('#setPollInterval').val(app.config.pollInterval);
    $('#setTimeout').val(app.config.timeout);
    $('#setBroadcast').val(app.config.broadcastAddress);
    $('#setDiscoverWait').val(app.config.discoverWait);
    $('#curPassword, #newPassword').val('');

    const enabled = app.config.authEnabled;
    $('#authStatusText').text(enabled
      ? 'Password protection is currently ENABLED. Enter your current password to change or disable it.'
      : 'Password protection is currently disabled. Set a password below to require sign-in for the web UI.');
    $('#currentPasswordWrap').toggleClass('d-none', !enabled);
    $('#btnDisableAuth').toggleClass('d-none', !enabled);
    modals.settings.show();
  }

  // ── Event Wiring ──────────────────────────────────────────────────────────
  function bindEvents() {
    // Theme toggle
    $('#btnToggleTheme').on('click', () => {
      const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-bs-theme', next);
      localStorage.setItem('sspc_theme', next);
    });

    // Logout
    $('#btnLogout').on('click', () => {
      apiPost('logout').always(() => window.location.reload());
    });

    // Poll controls
    $('#btnPollToggle').on('click', () => {
      app.pollPaused = !app.pollPaused;
      schedulePoll();
    });
    $('#btnRefreshAll').on('click', () => refreshAllStates(false));

    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && !app.pollPaused && app.config.pollInterval > 0) {
        refreshAllStates(true);
      }
    });

    // Search & filter
    $('#filterSearch, #filterGroup').on('input change', renderDevices);

    // Add device / Discovery / Settings buttons
    $('#btnOpenAddDevice, #btnEmptyAdd').on('click', () => openDeviceForm(null));
    $('#btnOpenDiscover, #btnEmptyDiscover').on('click', () => {
      $('#discoverBroadcast').val(app.config.broadcastAddress);
      $('#discoverResults').empty();
      modals.discover.show();
      runDiscovery();
    });
    $('#btnRunDiscover').on('click', runDiscovery);
    $('#btnOpenSettings').on('click', openSettingsModal);

    // Sync color picker with text input
    $('#devColorPicker').on('input', function () {
      $('#devColor').val($(this).val());
    });

    // jQuery Validation for Add/Edit Device form
    $('#deviceForm').validate({
      rules: {
        name: { required: true, maxlength: 64 },
        host: { required: true },
        port: { required: true, digits: true, min: 1, max: 65535 },
        outlet: { digits: true, min: 1, max: 16 },
      },
      submitHandler(form) {
        const $btn = $('#btnSaveDevice').prop('disabled', true);
        const payload = {
          id: $('#devId').val() || undefined,
          name: $('#devName').val().trim(),
          host: $('#devHost').val().trim(),
          port: Number($('#devPort').val() || 9999),
          model: $('#devModel').val(),
          outlet: $('#devOutlet').val() ? Number($('#devOutlet').val()) : null,
          group: $('#devGroup').val().trim(),
          color: $('#devColor').val().trim(),
        };
        apiPost('device_save', payload).done(data => {
          const saved = data.device;
          const idx = app.devices.findIndex(d => d.id === saved.id);
          if (idx >= 0) app.devices[idx] = saved;
          else app.devices.push(saved);
          app.groups = data.groups || app.groups;
          modals.deviceForm.hide();
          renderDevices();
          refreshAllStates(true);
          toast(`Saved "${saved.name}".`);
        }).fail(err => toast(err, 'danger'))
          .always(() => $btn.prop('disabled', false));
        return false;
      },
    });

    $('#btnDeleteDevice').on('click', () => {
      const id = $('#devId').val();
      const d = getDevice(id);
      if (!d) return;
      if (!window.confirm(`Remove "${d.name}" from your dashboard?`)) return;
      apiPost('device_delete', { id }).done(data => {
        app.devices = app.devices.filter(x => x.id !== id);
        delete app.states[id];
        app.groups = data.groups || [];
        modals.deviceForm.hide();
        renderDevices();
        toast(`Removed "${d.name}".`);
      }).fail(err => toast(err, 'danger'));
    });

    // Discovery add buttons
    $('#discoverResults').on('click', '.js-discover-add', function () {
      const found = $('#discoverResults').data('found') || [];
      const item = found[Number($(this).data('idx'))];
      if (!item) return;
      const $btn = $(this).prop('disabled', true);
      apiPost('device_save', {
        name: item.alias || item.host,
        host: item.host,
        port: item.port || 9999,
        model: item.modelBase || '',
      }).done(data => {
        app.devices.push(data.device);
        app.groups = data.groups || app.groups;
        $btn.removeClass('btn-success').addClass('btn-outline-secondary').text('Added');
        renderDevices();
        refreshAllStates(true);
        toast(`Added "${data.device.name}".`);
      }).fail(err => {
        toast(err, 'danger');
        $btn.prop('disabled', false);
      });
    });

    $('#discoverResults').on('click', '.js-discover-add-outlets', function () {
      const found = $('#discoverResults').data('found') || [];
      const item = found[Number($(this).data('idx'))];
      if (!item || !item.children?.length) return;
      const $btn = $(this).prop('disabled', true);
      const devices = item.children.map(c => ({
        name: `${item.alias} - ${c.alias}`.slice(0, 64),
        host: item.host,
        port: item.port || 9999,
        model: item.modelBase || '',
        group: item.alias.slice(0, 64),
        outlet: c.index,
      }));
      apiPost('device_import', { devices }).done(data => {
        app.devices = data.devices || app.devices;
        app.groups = data.groups || app.groups;
        $btn.removeClass('btn-outline-success').addClass('btn-outline-secondary').text('Added');
        renderDevices();
        refreshAllStates(true);
        toast(`Added ${data.imported} outlets from "${item.alias}".`);
      }).fail(err => {
        toast(err, 'danger');
        $btn.prop('disabled', false);
      });
    });

    // Group power buttons
    $('#groupsGrid').on('click', '.js-group-power', function () {
      const $btn = $(this).prop('disabled', true);
      const group = String($btn.data('group'));
      const on = Boolean(Number($btn.data('on')));
      apiPost('group_power', { group, on }).done(data => {
        Object.assign(app.states, data.states || {});
        renderDevices();
        toast(`Switched ${group === 'all' ? 'all devices' : group} ${on ? 'ON' : 'OFF'}.`);
      }).fail(err => toast(err, 'danger'))
        .always(() => $btn.prop('disabled', false));
    });

    // Device card actions
    $('#devicesGrid').on('click', '.js-toggle-power', function () {
      const $btn = $(this).prop('disabled', true);
      const id = String($btn.data('id'));
      const nextOn = Boolean(Number($btn.data('next')));
      apiPost('power', { id, on: nextOn }).done(data => {
        app.states[id] = data.state;
        renderDevices();
      }).fail(err => {
        toast(err, 'danger');
        $btn.prop('disabled', false);
      });
    });

    $('#devicesGrid').on('input', '.js-card-brightness', function () {
      $(this).closest('.border-top').find('.js-card-bval').text($(this).val() + '%');
    });

    $('#devicesGrid').on('change', '.js-card-brightness', function () {
      const id = String($(this).data('id'));
      const brightness = Number($(this).val());
      apiPost('brightness', { id, brightness }).done(data => {
        app.states[id] = data.state;
        renderDevices();
      }).fail(err => toast(err, 'danger'));
    });

    $('#devicesGrid').on('click', '.js-card-outlet', function () {
      const $btn = $(this).prop('disabled', true);
      const id = String($btn.data('id'));
      const childId = String($btn.data('child'));
      const on = Boolean(Number($btn.data('on')));
      apiPost('power', { id, on, childId }).done(data => {
        app.states[id] = data.state;
        renderDevices();
      }).fail(err => toast(err, 'danger'))
        .always(() => $btn.prop('disabled', false));
    });

    $('#devicesGrid').on('click', '.js-open-edit', function (e) {
      e.preventDefault();
      openDeviceForm(getDevice(String($(this).data('id'))));
    });

    $('#devicesGrid').on('click', '.js-open-detail', function (e) {
      e.preventDefault();
      openDetailModal(String($(this).data('id')));
    });

    // Detail modal header actions
    $('#btnDetailEdit').on('click', () => {
      const d = getDevice(app.activeDeviceId);
      modals.detail.hide();
      if (d) openDeviceForm(d);
    });

    $('#btnDetailRefresh').on('click', () => {
      const id = app.activeDeviceId;
      if (!id) return;
      apiGet('device_state', { id }).done(data => {
        app.states[id] = data.state;
        renderDetailControls();
        renderDevices();
        toast('Refreshed.');
      }).fail(err => toast(err, 'danger'));
    });

    // Detail modal Controls tab
    $('#detailPowerBtn').on('click', function () {
      const id = app.activeDeviceId;
      if (!id) return;
      const $btn = $(this).prop('disabled', true);
      const on = Boolean(Number($btn.data('next')));
      apiPost('power', { id, on }).done(data => {
        app.states[id] = data.state;
        renderDetailControls();
        renderDevices();
      }).fail(err => toast(err, 'danger'))
        .always(() => $btn.prop('disabled', false));
    });

    $('#detailBrightness').on('input', function () {
      $('#detailBrightnessVal').text($(this).val() + '%');
    }).on('change', function () {
      const id = app.activeDeviceId;
      if (!id) return;
      apiPost('brightness', { id, brightness: Number($(this).val()) }).done(data => {
        app.states[id] = data.state;
        renderDetailControls();
        renderDevices();
      }).fail(err => toast(err, 'danger'));
    });

    $('#detailColorTemp').on('input', function () {
      $('#detailColorTempVal').text($(this).val() + ' K');
    }).on('change', function () {
      const id = app.activeDeviceId;
      if (!id) return;
      apiPost('light', { id, params: { on_off: 1, color_temp: Number($(this).val()), hue: 0, saturation: 0 } }).done(data => {
        app.states[id] = data.state;
        renderDetailControls();
        renderDevices();
      }).fail(err => toast(err, 'danger'));
    });

    $('#detailHue').on('input', function () { $('#detailHueVal').text($(this).val()); });
    $('#detailSat').on('input', function () { $('#detailSatVal').text($(this).val()); });
    $('#btnApplyBulbColor').on('click', () => {
      const id = app.activeDeviceId;
      if (!id) return;
      apiPost('light', {
        id,
        params: {
          on_off: 1,
          color_temp: 0,
          hue: Number($('#detailHue').val()),
          saturation: Number($('#detailSat').val()),
        },
      }).done(data => {
        app.states[id] = data.state;
        renderDetailControls();
        renderDevices();
        toast('Color updated.');
      }).fail(err => toast(err, 'danger'));
    });

    $('#detailOutletsList').on('click', '.js-detail-outlet', function () {
      const id = app.activeDeviceId;
      const $btn = $(this).prop('disabled', true);
      apiPost('power', { id, on: Boolean(Number($btn.data('on'))), childId: String($btn.data('child')) }).done(data => {
        app.states[id] = data.state;
        renderDetailControls();
        renderDevices();
      }).fail(err => toast(err, 'danger'))
        .always(() => $btn.prop('disabled', false));
    });

    $('#btnToggleLed').on('click', function () {
      const id = app.activeDeviceId;
      if (!id) return;
      const off = Number($(this).data('nextOff') ?? 1);
      apiPost('command', { id, command: 'system.set_led_off', params: { off } }).done(() => {
        if (app.states[id]) app.states[id].ledOff = Boolean(off);
        renderDetailControls();
        toast(`Status LED turned ${off ? 'off' : 'on'}.`);
      }).fail(err => toast(err, 'danger'));
    });

    // Tab switches trigger lazy loading
    $('#tab-energy').on('shown.bs.tab', loadEnergyTab);
    $('#btnReloadEnergy, #emMonth, #emYear').on('click change', function (e) {
      if (e.type === 'click' && this.tagName === 'SELECT') return;
      loadEnergyTab();
    });

    $('#tab-schedules').on('shown.bs.tab', loadSchedulesTab);
    $('#btnReloadSchedules').on('click', loadSchedulesTab);
    $('#tab-timers').on('shown.bs.tab', loadTimersTab);
    $('#btnReloadTimers').on('click', loadTimersTab);

    $('#detailChildSelect').on('change', () => {
      if ($('#pane-energy').hasClass('active')) loadEnergyTab();
      if ($('#pane-schedules').hasClass('active')) loadSchedulesTab();
      if ($('#pane-timers').hasClass('active')) loadTimersTab();
    });

    // Schedule actions
    $('#schedOverallEnable').on('change', function () {
      const enable = $(this).is(':checked') ? 1 : 0;
      apiPost('command', { id: app.activeDeviceId, command: 'schedule.set_overall_enable', params: { enable }, childId: activeChildId() })
        .done(() => toast(`Schedules ${enable ? 'enabled' : 'disabled'}.`))
        .fail(err => toast(err, 'danger'));
    });

    $('#scheduleAddForm').on('submit', function (e) {
      e.preventDefault();
      const wday = readDayPicker($('#schedDays'));
      const rule = {
        stime_opt: 0,
        wday,
        smin: timeToMins($('#schedTime').val()),
        enable: 1,
        repeat: wday.some(Boolean) ? 1 : 0,
        etime_opt: -1,
        name: $('#schedName').val().trim() || 'Schedule',
        eact: -1,
        month: 0,
        sact: Number($('#schedAction').val()),
        year: 0,
        longitude: 0,
        day: 0,
        force: 0,
        latitude: 0,
        emin: 0,
      };
      apiPost('command', { id: app.activeDeviceId, command: 'schedule.add_rule', params: { rule }, childId: activeChildId() })
        .done(() => { toast('Schedule added.'); loadSchedulesTab(); })
        .fail(err => toast(err, 'danger'));
    });

    $('#schedulesList').on('click', '.js-delete-schedule', function () {
      const ruleId = String($(this).data('rule'));
      apiPost('command', { id: app.activeDeviceId, command: 'schedule.delete_rule', params: { id: ruleId }, childId: activeChildId() })
        .done(() => { toast('Schedule deleted.'); loadSchedulesTab(); })
        .fail(err => toast(err, 'danger'));
    });

    // Countdown & Away actions
    $('#countdownAddForm').on('submit', function (e) {
      e.preventDefault();
      const delay = Math.max(1, Number($('#cdMinutes').val()) * 60);
      const act = Number($('#cdAction').val());
      // Clear previous countdown first since most Kasa plugs only allow 1 rule
      apiPost('command', { id: app.activeDeviceId, command: 'count_down.delete_all_rules', childId: activeChildId() })
        .always(() => {
          apiPost('command', {
            id: app.activeDeviceId,
            command: 'count_down.add_rule',
            params: { delay, act, name: 'timer', enable: true },
            childId: activeChildId(),
          }).done(() => { toast('Countdown started.'); loadTimersTab(); })
            .fail(err => toast(err, 'danger'));
        });
    });

    $('#countdownList').on('click', '.js-delete-countdown', function () {
      apiPost('command', { id: app.activeDeviceId, command: 'count_down.delete_rule', params: { id: String($(this).data('rule')) }, childId: activeChildId() })
        .done(() => { toast('Countdown removed.'); loadTimersTab(); })
        .fail(err => toast(err, 'danger'));
    });

    $('#awayOverallEnable').on('change', function () {
      const enable = $(this).is(':checked') ? 1 : 0;
      apiPost('command', { id: app.activeDeviceId, command: 'anti_theft.set_overall_enable', params: { enable }, childId: activeChildId() })
        .done(() => toast(`Away mode ${enable ? 'enabled' : 'disabled'}.`))
        .fail(err => toast(err, 'danger'));
    });

    $('#awayAddForm').on('submit', function (e) {
      e.preventDefault();
      const wday = readDayPicker($('#awayDays'));
      const rule = {
        stime_opt: 0,
        wday,
        smin: timeToMins($('#awayStart').val()),
        enable: 1,
        frequency: 5,
        repeat: wday.some(Boolean) ? 1 : 0,
        etime_opt: 0,
        duration: 2,
        emin: timeToMins($('#awayEnd').val()),
        lastfor: 1,
        name: $('#awayName').val().trim() || 'Away',
      };
      apiPost('command', { id: app.activeDeviceId, command: 'anti_theft.add_rule', params: { rule }, childId: activeChildId() })
        .done(() => { toast('Away rule added.'); loadTimersTab(); })
        .fail(err => toast(err, 'danger'));
    });

    $('#awayList').on('click', '.js-delete-away', function () {
      apiPost('command', { id: app.activeDeviceId, command: 'anti_theft.delete_rule', params: { id: String($(this).data('rule')) }, childId: activeChildId() })
        .done(() => { toast('Away rule removed.'); loadTimersTab(); })
        .fail(err => toast(err, 'danger'));
    });

    // All Safe Commands runner
    $('#cmdSelect').on('change', function () {
      const cmd = app.activeCommands.find(c => c.key === $(this).val());
      renderCommandFields(cmd, $('#cmdFields'), $('#cmdDescription'));
    });

    $('#cmdForm').on('submit', function (e) {
      e.preventDefault();
      const key = $('#cmdSelect').val();
      const cmd = app.activeCommands.find(c => c.key === key);
      if (!cmd) return;
      const params = collectCommandParams(cmd, $('#cmdFields'));
      $('#cmdOutput').text('Running...');
      apiPost('command', { id: app.activeDeviceId, command: key, params, childId: activeChildId() })
        .done(data => $('#cmdOutput').text(JSON.stringify(data.result, null, 2)))
        .fail(err => {
          $('#cmdOutput').text('Error: ' + err);
          toast(err, 'danger');
        });
    });

    // Advanced / Dangerous Commands runner
    $('#advCmdSelect').on('change', function () {
      const cmd = app.activeCommands.find(c => c.key === $(this).val());
      renderCommandFields(cmd, $('#advCmdFields'), $('#advCmdDescription'));
    });

    $('#advCmdForm').on('submit', function (e) {
      e.preventDefault();
      const key = $('#advCmdSelect').val();
      const cmd = app.activeCommands.find(c => c.key === key);
      if (!cmd) return;
      const d = getDevice(app.activeDeviceId);
      const params = collectCommandParams(cmd, $('#advCmdFields'));
      askDangerousConfirm(`Execute "${cmd.label}" (${cmd.key}) on "${d?.name}"? ${cmd.description}`, () => {
        $('#advCmdOutput').text('Executing...');
        apiPost('command', { id: app.activeDeviceId, command: key, params, childId: activeChildId(), confirm: true })
          .done(data => {
            $('#advCmdOutput').text(JSON.stringify(data.result, null, 2));
            toast(`Executed ${cmd.label}.`);
          })
          .fail(err => {
            $('#advCmdOutput').text('Error: ' + err);
            toast(err, 'danger');
          });
      });
    });

    $('#btnRunRaw').on('click', () => {
      const d = getDevice(app.activeDeviceId);
      const rawJson = $('#rawJsonInput').val().trim();
      askDangerousConfirm(`Send raw JSON directly to "${d?.name}"?`, () => {
        $('#advCmdOutput').text('Sending...');
        apiPost('raw', { id: app.activeDeviceId, json: rawJson, confirm: true })
          .done(data => $('#advCmdOutput').text(JSON.stringify(data.result, null, 2)))
          .fail(err => {
            $('#advCmdOutput').text('Error: ' + err);
            toast(err, 'danger');
          });
      });
    });

    $('#btnConfirmProceed').on('click', () => {
      modals.confirm.hide();
      if (typeof app.pendingConfirm === 'function') {
        const fn = app.pendingConfirm;
        app.pendingConfirm = null;
        fn();
      }
    });

    // Settings modal forms
    $('#settingsForm').on('submit', function (e) {
      e.preventDefault();
      apiPost('settings_save', {
        pollInterval: Number($('#setPollInterval').val()),
        timeout: Number($('#setTimeout').val()),
        broadcastAddress: $('#setBroadcast').val().trim(),
        discoverWait: Number($('#setDiscoverWait').val()),
      }).done(data => {
        app.config = data.config;
        schedulePoll();
        toast('Settings saved.');
      }).fail(err => toast(err, 'danger'));
    });

    $('#passwordForm').on('submit', function (e) {
      e.preventDefault();
      apiPost('auth_password', {
        currentPassword: $('#curPassword').val(),
        newPassword: $('#newPassword').val(),
      }).done(() => {
        app.config.authEnabled = true;
        toast('Password protection updated.');
        window.location.reload();
      }).fail(err => toast(err, 'danger'));
    });

    $('#btnDisableAuth').on('click', () => {
      const cur = $('#curPassword').val();
      if (!cur) {
        toast('Enter your current password to disable protection.', 'warning');
        $('#curPassword').trigger('focus');
        return;
      }
      apiPost('auth_disable', { currentPassword: cur }).done(() => {
        app.config.authEnabled = false;
        toast('Password protection disabled.');
        window.location.reload();
      }).fail(err => toast(err, 'danger'));
    });

    $('#importDevicesFile').on('change', function () {
      const file = this.files?.[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = () => {
        try {
          const parsed = JSON.parse(String(reader.result));
          const list = Array.isArray(parsed) ? parsed : parsed.devices;
          apiPost('device_import', { devices: list }).done(data => {
            app.devices = data.devices || app.devices;
            app.groups = data.groups || app.groups;
            renderDevices();
            refreshAllStates(true);
            toast(`Imported ${data.imported} devices.`);
          }).fail(err => toast(err, 'danger'));
        } catch {
          toast('Selected file is not valid JSON.', 'danger');
        }
      };
      reader.readAsText(file);
      $(this).val('');
    });
  }

  // ── Boot ──────────────────────────────────────────────────────────────────
  $(() => {
    modals.deviceForm = new bootstrap.Modal(document.getElementById('deviceFormModal'));
    modals.discover = new bootstrap.Modal(document.getElementById('discoverModal'));
    modals.detail = new bootstrap.Modal(document.getElementById('detailModal'));
    modals.confirm = new bootstrap.Modal(document.getElementById('confirmModal'));
    modals.settings = new bootstrap.Modal(document.getElementById('settingsModal'));

    initEnergySelectors();
    buildDayPicker($('#schedDays'), 'sched', [0, 1, 1, 1, 1, 1, 0]);
    buildDayPicker($('#awayDays'), 'away', [1, 1, 1, 1, 1, 1, 1]);
    bindEvents();

    apiGet('init').done(data => {
      app.config = data.config || app.config;
      app.models = data.models || {};
      app.devices = data.devices || [];
      app.groups = data.groups || [];
      app.commands = data.commands || [];

      populateModelSelect();
      renderDevices();
      refreshAllStates(true);
    }).fail(err => toast('Failed to initialize app: ' + err, 'danger'));
  });
})(jQuery);
