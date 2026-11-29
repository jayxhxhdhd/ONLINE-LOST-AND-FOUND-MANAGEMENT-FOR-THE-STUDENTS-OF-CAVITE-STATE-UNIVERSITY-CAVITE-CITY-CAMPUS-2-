<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
$currentUser = campus_require_page_role('admin');
$csrfToken = campus_csrf_token();
require_once __DIR__ . DIRECTORY_SEPARATOR . 'admin-shell.php';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ONLINE-LOST-AND-FOUND-MANAGEMENT-FOR-THE-STUDENTS-OF-CAVITE-STATE-UNIVERSITY-CAVITE-CITY-CAMPUS</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body admin-dashboard-body">
  <div class="dashboard">
    <?php campus_admin_navigation('claims'); ?>
    <main class="dashboard-main">
      <?php campus_admin_topbar($currentUser, $csrfToken); ?>
      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div>
            <p class="dashboard-eyebrow">Campus administration</p>
            <h1>Ownership claims</h1>
            <p class="dashboard-subtitle">Process private student proof of ownership and update claim decisions.</p>
          </div>
        </div>

        <p class="admin-data-error" id="claims-error" role="alert" hidden></p>
        <section class="admin-panel admin-claims-panel" aria-labelledby="claim-review-heading">
          <div class="admin-panel-heading">
            <div>
              <h2 id="claim-review-heading">Student claim requests</h2>
              <p>Verify proof, approve or decline the claim, then mark the item ready for pickup. Approval resolves the item and closes other open claims.</p>
            </div>
            <span class="admin-count-pill" id="claim-review-count">Loading…</span>
          </div>

          <div class="admin-claims-toolbar" aria-label="Claim filters">
            <label class="admin-claims-filter">
              <span class="sr-only">Filter claims by status</span>
              <select id="claim-status-filter" aria-label="Filter claims by status">
                <option value="all">Status: All (0)</option>
              </select>
            </label>
            <label class="admin-claims-search">
              <span aria-hidden="true">⌕</span>
              <span class="sr-only">Search by claimant or item</span>
              <input id="claim-search" type="search" placeholder="Search by claimant or item..." autocomplete="off">
            </label>
          </div>

          <div class="admin-table-wrap">
            <table class="admin-table admin-claims-table">
              <thead>
                <tr>
                  <th scope="col">Item</th>
                  <th scope="col">Claimant</th>
                  <th scope="col">Private proof</th>
                  <th scope="col">Status</th>
                  <th scope="col">Process</th>
                </tr>
              </thead>
              <tbody id="claim-review-rows"></tbody>
            </table>
          </div>
          <div class="admin-empty-state" id="claim-review-empty" hidden>
            <strong>No ownership claims found</strong>
            <p>Student claims on found items will appear here.</p>
          </div>
        </section>

        <dialog class="claim-proof-dialog" id="claim-proof-dialog" aria-labelledby="claim-proof-heading">
          <div class="claim-proof-dialog-card">
            <div class="claim-proof-dialog-heading">
              <div>
                <p class="dashboard-eyebrow">Private student evidence</p>
                <h2 id="claim-proof-heading">Ownership proof</h2>
              </div>
              <button type="button" class="claim-proof-close" id="claim-proof-close" aria-label="Close ownership proof">×</button>
            </div>
            <p class="claim-proof-context" id="claim-proof-context"></p>
            <div class="claim-proof-details" id="claim-proof-details"></div>
          </div>
        </dialog>

        <footer class="dashboard-footer">
          <span>Campus Finds · CvSU Cavite City Campus</span>
          <span>Claim evidence is visible only to authorized School Admin.</span>
        </footer>
      </div>
    </main>
  </div>

  <script>
    const csrfToken = <?= json_encode($csrfToken) ?>;
    const rows = document.querySelector('#claim-review-rows');
    const errorMessage = document.querySelector('#claims-error');
    const emptyState = document.querySelector('#claim-review-empty');
    const statusFilter = document.querySelector('#claim-status-filter');
    const searchInput = document.querySelector('#claim-search');
    const proofDialog = document.querySelector('#claim-proof-dialog');
    const proofContext = document.querySelector('#claim-proof-context');
    const proofDetails = document.querySelector('#claim-proof-details');
    const labels = {
      pending: 'Waiting',
      processing: 'Verified',
      approved: 'Approved',
      ready_for_pickup: 'Ready for Pickup',
      rejected: 'Declined'
    };
    const claims = [];

    function button(label, className, action) {
      const element = document.createElement('button');
      element.type = 'button';
      element.className = className;
      element.textContent = label;
      element.addEventListener('click', action);
      return element;
    }

    function claimName(claim) {
      return `${claim.first_name || ''} ${claim.last_name || ''}`.trim() || 'Unknown claimant';
    }

    function claimSearchText(claim) {
      return [claim.item_title, claimName(claim), claim.student_number, claim.email]
        .filter(Boolean)
        .join(' ')
        .toLocaleLowerCase();
    }

    function updateStatusOptions() {
      const counts = { all: claims.length };
      for (const claim of claims) counts[claim.status] = (counts[claim.status] || 0) + 1;
      const selected = statusFilter.value || 'all';
      const options = [
        ['all', `Status: All (${counts.all || 0})`],
        ['pending', `Waiting (${counts.pending || 0})`],
        ['processing', `Verified (${counts.processing || 0})`],
        ['approved', `Approved (${counts.approved || 0})`],
        ['ready_for_pickup', `Ready for Pickup (${counts.ready_for_pickup || 0})`],
        ['rejected', `Declined (${counts.rejected || 0})`]
      ];
      statusFilter.replaceChildren(...options.map(([value, text]) => {
        const option = document.createElement('option');
        option.value = value;
        option.textContent = text;
        return option;
      }));
      statusFilter.value = options.some(([value]) => value === selected) ? selected : 'all';
    }

    function renderItemCell(row, claim) {
      const itemCell = document.createElement('td');
      itemCell.className = 'claim-item-cell';
      if (Number(claim.has_image)) {
        const image = document.createElement('img');
        image.className = 'claim-item-image';
        image.src = `api.php?action=image&id=${encodeURIComponent(claim.item_id)}`;
        image.alt = '';
        image.loading = 'lazy';
        itemCell.append(image);
      } else {
        const placeholder = document.createElement('span');
        placeholder.className = 'claim-item-image claim-item-image-placeholder';
        placeholder.setAttribute('aria-hidden', 'true');
        placeholder.textContent = '✦';
        itemCell.append(placeholder);
      }
      const title = document.createElement('strong');
      title.className = 'claim-item-title';
      title.textContent = claim.item_title || 'Untitled item';
      itemCell.append(title);
      row.append(itemCell);
    }

    function renderClaimantCell(row, claim) {
      const claimantCell = document.createElement('td');
      claimantCell.className = 'claimant-cell';
      const name = document.createElement('strong');
      name.textContent = claimName(claim);
      const contact = document.createElement('span');
      contact.className = 'claimant-contact';
      contact.textContent = [claim.student_number, claim.email].filter(Boolean).join(' • ') || 'No student details';
      claimantCell.append(name, contact);
      row.append(claimantCell);
    }

    function openProof(claim) {
      proofContext.textContent = `${claim.item_title || 'Untitled item'} · ${claimName(claim)}`;
      proofDetails.replaceChildren();
      const details = document.createElement('p');
      details.textContent = claim.details || 'No proof details were provided.';
      proofDetails.append(details);
      if (Number(claim.has_evidence_image)) {
        const image = document.createElement('img');
        image.className = 'claim-proof-image';
        image.src = `api.php?action=claim-image&id=${encodeURIComponent(claim.id)}`;
        image.alt = `Private ownership evidence for ${claim.item_title || 'claimed item'}`;
        image.loading = 'lazy';
        proofDetails.append(image);
      }
      if (typeof proofDialog.showModal === 'function') {
        proofDialog.showModal();
      } else {
        proofDialog.setAttribute('open', '');
      }
    }

    function closeProof() {
      if (typeof proofDialog.close === 'function') proofDialog.close();
      else proofDialog.removeAttribute('open');
    }

    function renderProofCell(row, claim) {
      const proofCell = document.createElement('td');
      proofCell.className = 'claim-proof-cell';
      const preview = document.createElement('span');
      preview.className = 'claim-proof-preview';
      preview.textContent = claim.details || 'No proof details';
      const viewProof = button('View Proof', 'claim-proof-link', () => openProof(claim));
      const eye = document.createElement('span');
      eye.className = 'claim-proof-eye';
      eye.textContent = '◉';
      eye.setAttribute('aria-hidden', 'true');
      viewProof.prepend(eye);
      proofCell.append(preview, viewProof);
      row.append(proofCell);
    }

    function renderStatusCell(row, claim) {
      const statusCell = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `status-pill ${claim.status || ''}`;
      badge.textContent = labels[claim.status] || claim.status || 'Unknown';
      statusCell.append(badge);
      row.append(statusCell);
    }

    function actionFor(claim, label, className, status) {
      return button(label, className, async (event) => {
        const actionButton = event.currentTarget;
        actionButton.disabled = true;
        try {
          await review(claim.id, status);
          await loadClaims();
        } catch (error) {
          showError(error);
          actionButton.disabled = false;
        }
      });
    }

    function renderProcessCell(row, claim) {
      const processCell = document.createElement('td');
      const actions = document.createElement('div');
      actions.className = 'admin-review-actions';
      if (claim.status === 'pending') {
        actions.append(actionFor(claim, 'Verify', 'review-processing', 'processing'));
      } else if (claim.status === 'processing') {
        actions.append(
          actionFor(claim, 'Approve', 'review-approve', 'approved'),
          actionFor(claim, 'Decline', 'review-reject', 'rejected')
        );
      } else if (claim.status === 'approved') {
        actions.append(actionFor(claim, 'Ready for Pickup', 'review-approve', 'ready_for_pickup'));
      } else {
        actions.classList.add('claim-reviewed');
        actions.textContent = 'Reviewed';
      }
      processCell.append(actions);
      row.append(processCell);
    }

    function renderClaims() {
      const selectedStatus = statusFilter.value || 'all';
      const query = searchInput.value.trim().toLocaleLowerCase();
      const visibleClaims = claims.filter((claim) => {
        const matchesStatus = selectedStatus === 'all' || claim.status === selectedStatus;
        return matchesStatus && (!query || claimSearchText(claim).includes(query));
      });
      rows.replaceChildren();
      for (const claim of visibleClaims) {
        const row = document.createElement('tr');
        renderItemCell(row, claim);
        renderClaimantCell(row, claim);
        renderProofCell(row, claim);
        renderStatusCell(row, claim);
        renderProcessCell(row, claim);
        rows.append(row);
      }
      emptyState.hidden = visibleClaims.length > 0;
      emptyState.querySelector('strong').textContent = claims.length === 0
        ? 'No ownership claims yet'
        : 'No matching ownership claims';
      emptyState.querySelector('p').textContent = claims.length === 0
        ? 'Student claims on found items will appear here.'
        : 'Try another status or search term.';
    }

    async function review(claimId, status) {
      const endpoint = status === 'processing'
        ? 'admin-claim-processing.php'
        : status === 'ready_for_pickup'
          ? 'api.php?action=admin-claim-status'
          : 'admin-claim-decision.php';
      const response = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({ claimId, status })
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Claim review could not be saved.');
    }

    async function loadClaims() {
      try {
        const response = await fetch('api.php?action=admin-claims', { credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not load ownership claims.');
        claims.splice(0, claims.length, ...(Array.isArray(result.claims) ? result.claims : []));
        const pending = claims.filter((claim) => claim.status === 'pending').length;
        const processing = claims.filter((claim) => claim.status === 'processing').length;
        document.querySelector('#claim-review-count').textContent = `${pending} waiting · ${processing} verified`;
        updateStatusOptions();
        renderClaims();
        errorMessage.hidden = true;
      } catch (error) {
        showError(error);
      }
    }

    function showError(error) {
      errorMessage.textContent = error.message || 'Claim action failed.';
      errorMessage.hidden = false;
    }

    statusFilter.addEventListener('change', renderClaims);
    searchInput.addEventListener('input', renderClaims);
    document.querySelector('#claim-proof-close').addEventListener('click', closeProof);
    proofDialog.addEventListener('click', (event) => {
      if (event.target === proofDialog) closeProof();
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && proofDialog.open) closeProof();
    });
    document.querySelector('[data-logout]').addEventListener('click', async (event) => {
      const logoutButton = event.currentTarget;
      try {
        const response = await fetch('api.php?action=logout', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-CSRF-Token': logoutButton.dataset.csrf }
        });
        if (!response.ok) throw new Error();
        window.location.href = 'index.html';
      } catch (error) {
        window.alert('Could not log out.');
      }
    });
    loadClaims();
  </script>
</body>
</html>
