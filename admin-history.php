<?php
declare(strict_types=1);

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
  <meta name="theme-color" content="#153f30">
  <title>ONLINE-LOST-AND-FOUND-MANAGEMENT-FOR-THE-STUDENTS-OF-CAVITE-STATE-UNIVERSITY-CAVITE-CITY-CAMPUS</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body admin-dashboard-body">
  <div class="dashboard">
    <?php campus_admin_navigation('history'); ?>
    <main class="dashboard-main">
      <?php campus_admin_topbar($currentUser, $csrfToken); ?>
      <div class="dashboard-content">
        <div class="dashboard-heading">
          <div><p class="dashboard-eyebrow">Campus administration</p><h1>Item history</h1><p class="dashboard-subtitle">Review lost and found reports, submissions, and admin status updates.</p></div>
        </div>
        <p class="admin-data-error" id="history-error" role="alert" hidden></p>
        <section class="admin-panel" aria-labelledby="item-history-heading">
          <div class="admin-panel-heading"><div><h2 id="item-history-heading">Report and review activity</h2><p>Newest activity appears first.</p></div><span class="admin-count-pill" id="history-count">Loading…</span></div>
          <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Item</th><th>Type</th><th>Reported by</th><th>Activity</th><th>Current status</th><th>Handled by</th></tr></thead><tbody id="history-rows"></tbody></table></div>
          <div class="admin-empty-state" id="history-empty" hidden><strong>No item history yet</strong><p>Student lost and found reports will appear here.</p></div>
        </section>
        <footer class="dashboard-footer"><span>Campus Finds · CvSU Cavite City Campus</span><span>Item report and review records</span></footer>
      </div>
    </main>
  </div>
  <script>
    const historyRows = document.querySelector('#history-rows'), errorBox = document.querySelector('#history-error');
    function addCell(row, value) { const cell = document.createElement('td'); cell.textContent = value || '—'; row.append(cell); }
    async function loadHistory() {
      try {
        const response = await fetch('api.php?action=admin-history', { credentials: 'same-origin' }), result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not load item history.');
        const entries = result.history || [];
        document.querySelector('#history-count').textContent = `${entries.length} record${entries.length === 1 ? '' : 's'}`;
        document.querySelector('#history-empty').hidden = entries.length > 0;
        historyRows.replaceChildren();
        for (const event of entries) {
          const row = document.createElement('tr');
          addCell(row, event.event_at); addCell(row, event.title);
          addCell(row, event.item_type === 'found' ? 'Found' : 'Lost');
          addCell(row, `${event.reporter_first_name} ${event.reporter_last_name}`);
          addCell(row, event.details); addCell(row, event.current_status);
          addCell(row, event.actor_first_name ? `${event.actor_first_name} ${event.actor_last_name}` : '—');
          historyRows.append(row);
        }
      } catch (error) { errorBox.textContent = error.message || 'Could not load item history.'; errorBox.hidden = false; }
    }
    loadHistory();
    document.querySelector('[data-logout]').addEventListener('click', async (event) => {
      const button = event.currentTarget;
      try { const response = await fetch('api.php?action=logout', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': button.dataset.csrf } }); if (!response.ok) throw new Error(); window.location.href = 'index.html'; }
      catch { window.alert('Could not log out. Check your connection and try again.'); }
    });
  </script>
</body>
</html>
