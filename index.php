<?php
/*
*   SmartSwitchPHPController Copyright (C) 2018-2026 Mind Crippling Entertainment LLC
*
*   This program is free software: you can redistribute it and/or modify
*   it under the terms of the GNU General Public License as published by
*   the Free Software Foundation, either version 3 of the License, or
*   (at your option) any later version.
*
*   This program is distributed in the hope that it will be useful,
*   but WITHOUT ANY WARRANTY; without even the implied warranty of
*   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
*   GNU General Public License for more details.
*
*   You should have received a copy of the GNU General Public License
*   along with this program.  If not, see <http://www.gnu.org/licenses/>.
*
*   Please send queries to contact@mce.llc
*/

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use SmartSwitch\Auth;
use SmartSwitch\Storage\Config;
use SmartSwitch\Storage\JsonStore;

use function SmartSwitch\e;

use const SmartSwitch\VERSION;

$store = new JsonStore(\SmartSwitch\dataDir());
$config = new Config($store);
$auth = new Auth($config);
$csrf = $auth->csrfToken();
$authenticated = $auth->isAuthenticated();
$authEnabled = $auth->isRequired();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="description" content="Smart Switch PHP Controller for TP-Link Kasa devices">
  <title>Smart Switch PHP Controller</title>
  <link rel="icon" type="image/png" href="vendor/icon/48px-System-shutdown.svg.png">
  <link rel="stylesheet" href="vendor/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="vendor/bootstrap-icons/bootstrap-icons.min.css">
  <link rel="stylesheet" href="css/app.css">
  <script>
    // Apply saved theme before first paint to avoid flicker
    (function () {
      const saved = localStorage.getItem('sspc_theme');
      const theme = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
      document.documentElement.setAttribute('data-bs-theme', theme);
    })();
  </script>
</head>
<body>

<?php if (!$authenticated): ?>
  <div class="login-shell">
    <div class="card shadow-sm login-card">
      <div class="card-body p-4">
        <div class="text-center mb-4">
          <i class="bi bi-power fs-1 text-success"></i>
          <h1 class="h4 mt-2 mb-1">Smart Switch Controller</h1>
          <p class="text-body-secondary small mb-0">Sign in to manage your TP-Link smart devices</p>
        </div>
        <div id="loginError" class="alert alert-danger d-none py-2 small" role="alert"></div>
        <form id="loginForm" autocomplete="on">
          <div class="mb-3">
            <label for="loginPassword" class="form-label">Password</label>
            <input type="password" id="loginPassword" name="password" class="form-control" required autofocus autocomplete="current-password">
          </div>
          <button type="submit" class="btn btn-success w-100" id="loginBtn">
            <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
          </button>
        </form>
      </div>
    </div>
  </div>

  <script src="vendor/jquery/jquery-4.1.0.min.js"></script>
  <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script>
    $(function () {
      const csrf = $('meta[name="csrf-token"]').attr('content');
      $('#loginForm').on('submit', function (e) {
        e.preventDefault();
        const $btn = $('#loginBtn').prop('disabled', true);
        $('#loginError').addClass('d-none');
        $.ajax({
          url: 'api.php?action=login',
          method: 'POST',
          contentType: 'application/json',
          headers: { 'X-CSRF-Token': csrf },
          data: JSON.stringify({ password: $('#loginPassword').val() }),
        }).done(function () {
          window.location.reload();
        }).fail(function (xhr) {
          const msg = xhr.responseJSON?.error || 'Login failed.';
          $('#loginError').text(msg).removeClass('d-none');
          $btn.prop('disabled', false);
          $('#loginPassword').trigger('focus').trigger('select');
        });
      });
    });
  </script>
</body>
</html>
<?php exit; endif; ?>

<!-- Top Navbar -->
<nav class="navbar navbar-expand-lg bg-dark navbar-dark sticky-top shadow-sm">
  <div class="container-fluid px-3 px-lg-4">
    <a class="navbar-brand fw-semibold d-flex align-items-center gap-2" href="index.php">
      <i class="bi bi-power fs-5"></i>
      <span>Smart Switch Controller</span>
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNav">
      <div class="d-flex flex-wrap align-items-center gap-2 ms-auto mt-2 mt-lg-0">
        <button type="button" class="btn btn-sm btn-outline-light" id="btnPollToggle" title="Toggle auto-refresh">
          <span class="poll-dot" id="pollDot"></span><span id="pollStatusLabel">Auto</span>
        </button>
        <button type="button" class="btn btn-sm btn-outline-light" id="btnRefreshAll" title="Refresh all device states">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>
        <button type="button" class="btn btn-sm btn-outline-info" id="btnOpenDiscover">
          <i class="bi bi-radar"></i> Scan Network
        </button>
        <button type="button" class="btn btn-sm btn-success" id="btnOpenAddDevice">
          <i class="bi bi-plus-lg"></i> Add Device
        </button>
        <button type="button" class="btn btn-sm btn-outline-light" id="btnOpenSettings" title="Settings & Security">
          <i class="bi bi-gear"></i>
        </button>
        <button type="button" class="btn btn-sm btn-outline-light" id="btnToggleTheme" title="Toggle light/dark mode">
          <i class="bi bi-circle-half"></i>
        </button>
        <?php if ($authEnabled): ?>
          <button type="button" class="btn btn-sm btn-outline-warning" id="btnLogout" title="Sign out">
            <i class="bi bi-box-arrow-right"></i>
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="container-fluid px-3 px-lg-4 py-4">
  <!-- Summary & Filter Bar -->
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div class="d-flex flex-wrap align-items-center gap-2" id="summaryBadges">
      <span class="badge text-bg-secondary fs-6 fw-normal px-3 py-2" id="statTotal">0 devices</span>
      <span class="badge text-bg-success fs-6 fw-normal px-3 py-2" id="statOn">0 on</span>
      <span class="badge text-bg-dark fs-6 fw-normal px-3 py-2" id="statOff">0 off</span>
      <span class="badge text-bg-warning fs-6 fw-normal px-3 py-2 d-none" id="statOffline">0 offline</span>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="input-group input-group-sm" style="width: 220px;">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="filterSearch" placeholder="Search devices...">
      </div>
      <select class="form-select form-select-sm" id="filterGroup" style="width: auto; min-width: 150px;">
        <option value="">All Groups</option>
      </select>
    </div>
  </div>

  <!-- Groups Section -->
  <section class="mb-4" id="groupsSection">
    <div class="d-flex align-items-center justify-content-between mb-2">
      <h2 class="h6 text-uppercase text-body-secondary mb-0">
        <i class="bi bi-collection me-1"></i> Groups
      </h2>
    </div>
    <div class="row g-3" id="groupsGrid"></div>
  </section>

  <!-- Devices Section -->
  <section>
    <div class="d-flex align-items-center justify-content-between mb-2">
      <h2 class="h6 text-uppercase text-body-secondary mb-0">
        <i class="bi bi-grid-3x3-gap me-1"></i> Devices
        <span class="small fw-normal text-body-tertiary ms-2 d-none d-sm-inline">(drag handle to reorder)</span>
      </h2>
      <span class="small text-body-secondary" id="lastUpdatedLabel"></span>
    </div>
    <div class="row g-3" id="devicesGrid"></div>
    <div class="text-center py-5 d-none" id="emptyDevicesState">
      <i class="bi bi-plug display-4 text-body-tertiary"></i>
      <h3 class="h5 mt-3">No devices configured yet</h3>
      <p class="text-body-secondary mb-3">Scan your local network for TP-Link Kasa devices or add one manually.</p>
      <div class="d-flex justify-content-center gap-2">
        <button type="button" class="btn btn-outline-primary" id="btnEmptyDiscover"><i class="bi bi-radar me-1"></i> Scan Network</button>
        <button type="button" class="btn btn-success" id="btnEmptyAdd"><i class="bi bi-plus-lg me-1"></i> Add Device</button>
      </div>
    </div>
  </section>
</main>

<footer class="py-3 bg-dark text-white-50 mt-auto">
  <div class="container-fluid px-3 px-lg-4 d-flex flex-wrap justify-content-between align-items-center small gap-2">
    <div>
      Copyright &copy; Mind Crippling Entertainment LLC <a href="https://mce.llc" target="_blank" class="link-light text-decoration-none">mce.llc</a> 2018-2026
    </div>
    <div>
      Version <?= e(VERSION) ?> &middot; Licensed under <a href="https://www.gnu.org/licenses/gpl-3.0.en.html" target="_blank" class="link-light text-decoration-none">GPL-3.0</a>
    </div>
  </div>
</footer>

<!-- Toast container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastContainer"></div>

<!-- Add / Edit Device Modal -->
<div class="modal fade" id="deviceFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="deviceForm" novalidate>
      <div class="modal-header">
        <h5 class="modal-title" id="deviceFormTitle">Add Device</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="devId" name="id">
        <div class="mb-3">
          <label for="devName" class="form-label">Device Name</label>
          <input type="text" class="form-control" id="devName" name="name" required maxlength="64" placeholder="Living Room Light">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-8">
            <label for="devHost" class="form-label">IP Address or Hostname</label>
            <input type="text" class="form-control" id="devHost" name="host" required placeholder="192.168.1.50">
          </div>
          <div class="col-4">
            <label for="devPort" class="form-label">Port</label>
            <input type="number" class="form-control" id="devPort" name="port" value="9999" min="1" max="65535" required>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-8">
            <label for="devModel" class="form-label">Device Model</label>
            <select class="form-select" id="devModel" name="model">
              <option value="">Auto-detect</option>
            </select>
          </div>
          <div class="col-4">
            <label for="devOutlet" class="form-label">Outlet #</label>
            <input type="number" class="form-control" id="devOutlet" name="outlet" min="1" max="16" placeholder="All">
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-8">
            <label for="devGroup" class="form-label">Group (optional)</label>
            <input type="text" class="form-control" id="devGroup" name="group" list="groupSuggestions" maxlength="64" placeholder="Living Room">
            <datalist id="groupSuggestions"></datalist>
          </div>
          <div class="col-4">
            <label for="devColor" class="form-label">Accent Color</label>
            <div class="input-group">
              <input type="color" class="form-control form-control-color" id="devColorPicker" value="#0d6efd" title="Pick accent color">
              <input type="text" class="form-control" id="devColor" name="color" placeholder="none">
            </div>
          </div>
        </div>
        <div class="form-text">
          Switch buttons are always <strong>black when off</strong> and <strong>green when on</strong>. Accent color sets a subtle top bar on the card.
        </div>
      </div>
      <div class="modal-footer justify-content-between">
        <button type="button" class="btn btn-outline-danger d-none" id="btnDeleteDevice">
          <i class="bi bi-trash"></i> Delete
        </button>
        <div class="ms-auto d-flex gap-2">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success" id="btnSaveDevice">Save Device</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Network Discovery Modal -->
<div class="modal fade" id="discoverModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-radar me-2"></i>Scan Network for TP-Link Devices</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="input-group mb-3">
          <span class="input-group-text">Broadcast IP</span>
          <input type="text" class="form-control" id="discoverBroadcast" placeholder="255.255.255.255">
          <button class="btn btn-primary" type="button" id="btnRunDiscover">
            <i class="bi bi-search me-1"></i> Scan
          </button>
        </div>
        <div id="discoverStatus" class="text-body-secondary small mb-3">
          Sends a UDP broadcast on port 9999 to discover Kasa devices on the local subnet.
        </div>
        <div id="discoverResults" class="list-group"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Device Detail & Commands Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title mb-0" id="detailTitle">Device</h5>
          <div class="small text-body-secondary" id="detailSubtitle"></div>
        </div>
        <div class="ms-auto d-flex align-items-center gap-2">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="btnDetailEdit" title="Edit device config">
            <i class="bi bi-pencil"></i> Edit
          </button>
          <button type="button" class="btn btn-sm btn-outline-secondary" id="btnDetailRefresh" title="Refresh device state">
            <i class="bi bi-arrow-clockwise"></i>
          </button>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
      </div>

      <div class="modal-body">
        <ul class="nav nav-tabs mb-3" id="detailTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-controls" data-bs-toggle="tab" data-bs-target="#pane-controls" type="button" role="tab">
              <i class="bi bi-sliders me-1"></i> Controls
            </button>
          </li>
          <li class="nav-item" role="presentation" id="tabItemEnergy">
            <button class="nav-link" id="tab-energy" data-bs-toggle="tab" data-bs-target="#pane-energy" type="button" role="tab">
              <i class="bi bi-lightning-charge me-1"></i> Energy
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-schedules" data-bs-toggle="tab" data-bs-target="#pane-schedules" type="button" role="tab">
              <i class="bi bi-calendar-week me-1"></i> Schedules
            </button>
          </li>
          <li class="nav-item" role="presentation" id="tabItemTimers">
            <button class="nav-link" id="tab-timers" data-bs-toggle="tab" data-bs-target="#pane-timers" type="button" role="tab">
              <i class="bi bi-hourglass-split me-1"></i> Timers &amp; Away
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-commands" data-bs-toggle="tab" data-bs-target="#pane-commands" type="button" role="tab">
              <i class="bi bi-terminal me-1"></i> All Commands
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link text-danger" id="tab-advanced" data-bs-toggle="tab" data-bs-target="#pane-advanced" type="button" role="tab">
              <i class="bi bi-exclamation-triangle me-1"></i> Advanced
            </button>
          </li>
        </ul>

        <!-- Strip outlet selector for sub-tabs -->
        <div class="mb-3 d-none" id="detailOutletBar">
          <div class="input-group input-group-sm" style="max-width: 340px;">
            <span class="input-group-text">Target Outlet</span>
            <select class="form-select" id="detailChildSelect"></select>
          </div>
        </div>

        <div class="tab-content">
          <!-- Controls Tab -->
          <div class="tab-pane fade show active" id="pane-controls" role="tabpanel">
            <div class="row g-3">
              <div class="col-lg-6">
                <div class="card h-100">
                  <div class="card-body">
                    <h6 class="card-title text-uppercase text-body-secondary small mb-3">Power &amp; Lighting</h6>
                    <button type="button" class="light-switch-btn state-off mb-3" id="detailPowerBtn">
                      <span class="d-flex align-items-center gap-2">
                        <i class="bi bi-power switch-icon"></i>
                        <span id="detailPowerText">Power Switch</span>
                      </span>
                      <span class="switch-state-label" id="detailPowerBadge">OFF</span>
                    </button>

                    <!-- Dimmer controls -->
                    <div id="detailDimmerBox" class="d-none mb-3">
                      <label for="detailBrightness" class="form-label d-flex justify-content-between">
                        <span>Brightness</span>
                        <span id="detailBrightnessVal" class="fw-semibold">50%</span>
                      </label>
                      <input type="range" class="form-range" id="detailBrightness" min="1" max="100" value="50">
                    </div>

                    <!-- Bulb color controls -->
                    <div id="detailBulbBox" class="d-none mb-3">
                      <div id="detailColorTempWrap" class="mb-3 d-none">
                        <label for="detailColorTemp" class="form-label d-flex justify-content-between">
                          <span>Color Temperature</span>
                          <span id="detailColorTempVal" class="fw-semibold">2700 K</span>
                        </label>
                        <input type="range" class="form-range" id="detailColorTemp" min="2500" max="6500" step="50" value="2700">
                      </div>
                      <div id="detailColorWrap" class="d-none">
                        <div class="row g-2 align-items-end">
                          <div class="col-5">
                            <label for="detailHue" class="form-label small mb-1">Hue (<span id="detailHueVal">0</span>&deg;)</label>
                            <input type="range" class="form-range" id="detailHue" min="0" max="360" value="0">
                          </div>
                          <div class="col-5">
                            <label for="detailSat" class="form-label small mb-1">Saturation (<span id="detailSatVal">100</span>%)</label>
                            <input type="range" class="form-range" id="detailSat" min="0" max="100" value="100">
                          </div>
                          <div class="col-2">
                            <button type="button" class="btn btn-sm btn-primary w-100" id="btnApplyBulbColor">Apply</button>
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- Multi-outlet list -->
                    <div id="detailOutletsBox" class="d-none mb-3">
                      <h6 class="small text-uppercase text-body-secondary mb-2">Outlets</h6>
                      <div class="d-grid gap-2" id="detailOutletsList"></div>
                    </div>

                    <!-- Status LED & Alias quick controls -->
                    <div class="d-flex flex-wrap gap-2 pt-2 border-top" id="detailQuickRow">
                      <button type="button" class="btn btn-sm btn-outline-secondary" id="btnToggleLed">
                        <i class="bi bi-lightbulb me-1"></i> <span id="btnToggleLedLabel">Toggle Status LED</span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <div class="col-lg-6">
                <div class="card h-100">
                  <div class="card-body">
                    <h6 class="card-title text-uppercase text-body-secondary small mb-3">Device Information</h6>
                    <dl class="row small mb-0" id="detailInfoList"></dl>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Energy Tab -->
          <div class="tab-pane fade" id="pane-energy" role="tabpanel">
            <div class="row g-3 mb-3" id="energyRealtimeRow">
              <div class="col-6 col-md-3"><div class="metric-tile"><div class="metric-label">Power</div><div class="metric-value" id="emPower">—</div></div></div>
              <div class="col-6 col-md-3"><div class="metric-tile"><div class="metric-label">Voltage</div><div class="metric-value" id="emVoltage">—</div></div></div>
              <div class="col-6 col-md-3"><div class="metric-tile"><div class="metric-label">Current</div><div class="metric-value" id="emCurrent">—</div></div></div>
              <div class="col-6 col-md-3"><div class="metric-tile"><div class="metric-label">Total</div><div class="metric-value" id="emTotal">—</div></div></div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
              <select class="form-select form-select-sm" id="emMonth" style="width: auto;"></select>
              <select class="form-select form-select-sm" id="emYear" style="width: auto;"></select>
              <button type="button" class="btn btn-sm btn-outline-primary" id="btnReloadEnergy">
                <i class="bi bi-arrow-clockwise me-1"></i> Reload Charts
              </button>
            </div>
            <div class="row g-3">
              <div class="col-lg-7">
                <div class="card">
                  <div class="card-body">
                    <h6 class="card-title small text-uppercase text-body-secondary">Daily Usage (kWh)</h6>
                    <canvas id="energyDayChart" height="140"></canvas>
                  </div>
                </div>
              </div>
              <div class="col-lg-5">
                <div class="card">
                  <div class="card-body">
                    <h6 class="card-title small text-uppercase text-body-secondary">Monthly Usage (kWh)</h6>
                    <canvas id="energyMonthChart" height="140"></canvas>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Schedules Tab -->
          <div class="tab-pane fade" id="pane-schedules" role="tabpanel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="schedOverallEnable">
                <label class="form-check-label fw-semibold" for="schedOverallEnable">Schedules Enabled</label>
              </div>
              <button type="button" class="btn btn-sm btn-outline-primary" id="btnReloadSchedules">
                <i class="bi bi-arrow-clockwise me-1"></i> Refresh
              </button>
            </div>
            <div id="schedulesList" class="list-group mb-4"></div>

            <div class="card">
              <div class="card-body">
                <h6 class="card-title small text-uppercase text-body-secondary mb-3">Add Schedule Rule</h6>
                <form id="scheduleAddForm" class="row g-2 align-items-end">
                  <div class="col-md-4">
                    <label class="form-label small mb-1" for="schedName">Rule Name</label>
                    <input type="text" class="form-control form-control-sm" id="schedName" value="Morning On" required>
                  </div>
                  <div class="col-md-2">
                    <label class="form-label small mb-1" for="schedTime">Time</label>
                    <input type="time" class="form-control form-control-sm" id="schedTime" value="07:00" required>
                  </div>
                  <div class="col-md-2">
                    <label class="form-label small mb-1" for="schedAction">Action</label>
                    <select class="form-select form-select-sm" id="schedAction">
                      <option value="1">Turn On</option>
                      <option value="0">Turn Off</option>
                    </select>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label small mb-1 d-block">Days</label>
                    <div class="btn-group btn-group-sm wday-check" role="group" id="schedDays"></div>
                  </div>
                  <div class="col-12 mt-2">
                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-plus-lg me-1"></i> Add Schedule</button>
                  </div>
                </form>
              </div>
            </div>
          </div>

          <!-- Timers & Away Tab -->
          <div class="tab-pane fade" id="pane-timers" role="tabpanel">
            <div class="row g-3">
              <div class="col-lg-6">
                <div class="card h-100">
                  <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                      <h6 class="card-title small text-uppercase text-body-secondary mb-0">Countdown Timer</h6>
                      <button type="button" class="btn btn-sm btn-outline-secondary" id="btnReloadTimers"><i class="bi bi-arrow-clockwise"></i></button>
                    </div>
                    <div id="countdownList" class="list-group mb-3"></div>
                    <form id="countdownAddForm" class="row g-2 align-items-end">
                      <div class="col-4">
                        <label class="form-label small mb-1" for="cdMinutes">Minutes</label>
                        <input type="number" class="form-control form-control-sm" id="cdMinutes" value="30" min="1" max="1440" required>
                      </div>
                      <div class="col-4">
                        <label class="form-label small mb-1" for="cdAction">Then</label>
                        <select class="form-select form-select-sm" id="cdAction">
                          <option value="0">Turn Off</option>
                          <option value="1">Turn On</option>
                        </select>
                      </div>
                      <div class="col-4">
                        <button type="submit" class="btn btn-sm btn-success w-100">Start Timer</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>

              <div class="col-lg-6">
                <div class="card h-100">
                  <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                      <h6 class="card-title small text-uppercase text-body-secondary mb-0">Away Mode (Anti-Theft)</h6>
                      <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="awayOverallEnable">
                        <label class="form-check-label small" for="awayOverallEnable">Enabled</label>
                      </div>
                    </div>
                    <div id="awayList" class="list-group mb-3"></div>
                    <form id="awayAddForm" class="row g-2 align-items-end">
                      <div class="col-md-4">
                        <label class="form-label small mb-1" for="awayName">Name</label>
                        <input type="text" class="form-control form-control-sm" id="awayName" value="Evening Away" required>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label small mb-1" for="awayStart">Start</label>
                        <input type="time" class="form-control form-control-sm" id="awayStart" value="18:00" required>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label small mb-1" for="awayEnd">End</label>
                        <input type="time" class="form-control form-control-sm" id="awayEnd" value="23:00" required>
                      </div>
                      <div class="col-12">
                        <div class="btn-group btn-group-sm wday-check" role="group" id="awayDays"></div>
                      </div>
                      <div class="col-12 mt-2">
                        <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-plus-lg me-1"></i> Add Away Rule</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- All Safe Commands Tab -->
          <div class="tab-pane fade" id="pane-commands" role="tabpanel">
            <div class="row g-3">
              <div class="col-lg-5">
                <label for="cmdSelect" class="form-label small text-uppercase text-body-secondary">TP-Link Command</label>
                <select class="form-select mb-2" id="cmdSelect"></select>
                <p class="small text-body-secondary" id="cmdDescription"></p>
                <form id="cmdForm">
                  <div id="cmdFields"></div>
                  <button type="submit" class="btn btn-primary mt-2" id="btnRunCmd">
                    <i class="bi bi-play-fill me-1"></i> Run Command
                  </button>
                </form>
              </div>
              <div class="col-lg-7">
                <label class="form-label small text-uppercase text-body-secondary">Device Response</label>
                <pre class="json-output" id="cmdOutput">{}</pre>
              </div>
            </div>
          </div>

          <!-- Advanced / Dangerous Commands Tab -->
          <div class="tab-pane fade" id="pane-advanced" role="tabpanel">
            <div class="alert alert-danger d-flex align-items-center gap-2 small">
              <i class="bi bi-exclamation-octagon-fill fs-5"></i>
              <div>
                <strong>Caution:</strong> These commands can reboot, reset, unbind, change Wi-Fi, or alter firmware on your device. Every execution requires confirmation.
              </div>
            </div>

            <div class="row g-3 mb-4">
              <div class="col-lg-5">
                <label for="advCmdSelect" class="form-label small text-uppercase text-body-secondary">Dangerous Command</label>
                <select class="form-select mb-2" id="advCmdSelect"></select>
                <p class="small text-body-secondary" id="advCmdDescription"></p>
                <form id="advCmdForm">
                  <div id="advCmdFields"></div>
                  <button type="submit" class="btn btn-danger mt-2">
                    <i class="bi bi-shield-exclamation me-1"></i> Execute Dangerous Command
                  </button>
                </form>
              </div>
              <div class="col-lg-7">
                <label class="form-label small text-uppercase text-body-secondary">Response</label>
                <pre class="json-output" id="advCmdOutput">{}</pre>
              </div>
            </div>

            <div class="card border-danger-subtle">
              <div class="card-body">
                <h6 class="card-title small text-uppercase text-danger">Raw JSON Protocol Command</h6>
                <div class="mb-2">
                  <textarea class="form-control font-monospace small" id="rawJsonInput" rows="3">{"system":{"get_sysinfo":{}}}</textarea>
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger" id="btnRunRaw">
                  <i class="bi bi-send me-1"></i> Send Raw JSON
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Confirmation Modal for Dangerous Actions -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-danger">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i>Confirm Dangerous Action</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p id="confirmMessage" class="mb-2"></p>
        <p class="small text-body-secondary mb-0">Are you sure you want to send this command to the device?</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="btnConfirmProceed">Yes, Execute</button>
      </div>
    </div>
  </div>
</div>

<!-- Settings & Security Modal -->
<div class="modal fade" id="settingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-gear me-2"></i>Settings &amp; Security</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="settingsForm" class="row g-3 mb-4 pb-4 border-bottom">
          <div class="col-12"><h6 class="small text-uppercase text-body-secondary mb-0">General &amp; Network</h6></div>
          <div class="col-md-3">
            <label for="setPollInterval" class="form-label small">Auto-Refresh (sec)</label>
            <input type="number" class="form-control" id="setPollInterval" min="0" max="300" required>
            <div class="form-text">0 = manual only</div>
          </div>
          <div class="col-md-3">
            <label for="setTimeout" class="form-label small">Socket Timeout (s)</label>
            <input type="number" class="form-control" id="setTimeout" min="0.5" max="15" step="0.5" required>
          </div>
          <div class="col-md-4">
            <label for="setBroadcast" class="form-label small">Discovery Broadcast IP</label>
            <input type="text" class="form-control" id="setBroadcast" required>
          </div>
          <div class="col-md-2">
            <label for="setDiscoverWait" class="form-label small">Scan Wait (s)</label>
            <input type="number" class="form-control" id="setDiscoverWait" min="0.5" max="10" step="0.5" required>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary btn-sm">Save Network Settings</button>
          </div>
        </form>

        <div class="mb-4 pb-4 border-bottom">
          <h6 class="small text-uppercase text-body-secondary mb-2">Web UI Password Protection</h6>
          <p class="small text-body-secondary" id="authStatusText"></p>
          <form id="passwordForm" class="row g-2 align-items-end">
            <div class="col-md-4" id="currentPasswordWrap">
              <label for="curPassword" class="form-label small">Current Password</label>
              <input type="password" class="form-control form-control-sm" id="curPassword" autocomplete="current-password">
            </div>
            <div class="col-md-4">
              <label for="newPassword" class="form-label small">New Password (min 6 chars)</label>
              <input type="password" class="form-control form-control-sm" id="newPassword" minlength="6" autocomplete="new-password">
            </div>
            <div class="col-md-4 d-flex gap-2">
              <button type="submit" class="btn btn-success btn-sm" id="btnSetPassword">Enable / Update</button>
              <button type="button" class="btn btn-outline-danger btn-sm d-none" id="btnDisableAuth">Disable</button>
            </div>
          </form>
        </div>

        <div>
          <h6 class="small text-uppercase text-body-secondary mb-2">Backup &amp; Restore Devices</h6>
          <div class="d-flex flex-wrap gap-2 align-items-center">
            <a href="api.php?action=export" class="btn btn-sm btn-outline-secondary">
              <i class="bi bi-download me-1"></i> Export devices.json
            </a>
            <label class="btn btn-sm btn-outline-secondary mb-0">
              <i class="bi bi-upload me-1"></i> Import devices.json
              <input type="file" id="importDevicesFile" accept=".json,application/json" class="d-none">
            </label>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Vendor Scripts -->
<script src="vendor/jquery/jquery-4.1.0.min.js"></script>
<script src="vendor/jquery-validation/jquery.validate.min.js"></script>
<script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="vendor/chart.js/chart.umd.min.js"></script>
<script src="vendor/sortablejs/Sortable.min.js"></script>
<!-- App Script -->
<script src="js/app.js"></script>
</body>
</html>
