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
  <meta name="theme-color" content="#69bb9e">
  <title>ONLINE-LOST-AND-FOUND-MANAGEMENT-FOR-THE-STUDENTS-OF-CAVITE-STATE-UNIVERSITY-CAVITE-CITY-CAMPUS</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body admin-dashboard-body admin-monthly-report-body">
  <div class="dashboard">
    <?php campus_admin_navigation('monthly-report'); ?>
    <main class="dashboard-main">
      <?php campus_admin_topbar($currentUser, $csrfToken); ?>
      <div class="dashboard-content">
        <div class="dashboard-heading report-page-heading">
          <div>
            <p class="dashboard-eyebrow">Campus administration</p>
            <h1 id="report-heading">Weekly &amp; Monthly Item Reports</h1>
            <p class="dashboard-subtitle" id="report-subtitle">Compare item report activity for this week and month.</p>
          </div>
          <div class="dashboard-heading-actions">
            <label class="sr-only" for="report-period-filter">Reporting period</label>
            <select class="report-type-filter" id="report-period-filter">
              <option value="both">Weekly &amp; Monthly</option>
              <option value="monthly">Monthly report</option>
              <option value="weekly">Weekly report</option>
            </select>
            <label class="sr-only" for="report-type-filter">Report type</label>
            <select class="report-type-filter" id="report-type-filter">
              <option value="all">All report types</option>
              <option value="lost">Lost items</option>
              <option value="found">Found items</option>
            </select>
            <label class="sr-only" for="report-claim-filter">Claim status</label>
            <select class="report-type-filter" id="report-claim-filter">
              <option value="all">All claim statuses</option>
              <option value="claimed">Claimed</option>
              <option value="unclaimed">Unclaimed</option>
            </select>
            <button type="button" class="filter-button print-button" id="print-report" disabled>Print report</button>
          </div>
        </div>
        <p class="admin-data-error" id="monthly-report-error" role="alert" hidden></p>
        <article class="monthly-report-document" id="monthly-report-document">
          <header class="monthly-report-header">
            <img class="report-mark" src="assets/cvsu-logo-transparent.png" alt="CvSU logo">
            <div>
              <p class="report-institution">Cavite State University</p>
              <p class="report-campus">Cavite City Campus · Campus Finds</p>
            </div>
            <div class="report-period-block">
              <span>Reporting period</span>
              <strong id="report-period">Loading…</strong>
            </div>
          </header>
          <div class="report-title-block">
            <p>ONLINE LOST AND FOUND MANAGEMENT FOR THE STUDENTS OF CAVITE STATE UNIVERSITY-CAVITE CITY CAMPUS</p>
            <h2 id="report-document-heading">Weekly &amp; Monthly Item Reports</h2>
            <p class="monthly-report-type-label" id="report-type-label">ALL REPORT TYPES · AUTO-UPDATED</p>
            <span>Prepared <?= htmlspecialchars($currentUser['first_name'] . ' ' . $currentUser['last_name'], ENT_QUOTES, 'UTF-8') ?> · Generated <time id="report-generated-date"></time></span>
          </div>
          <section class="report-section" aria-labelledby="summary-section-title">
            <h3 id="summary-section-title"><span>01</span> Weekly &amp; monthly item report summary</h3>
            <div class="monthly-report-table-wrap">
              <table class="monthly-report-table">
                <caption class="sr-only">Lost and found item report summary</caption>
                <thead>
                  <tr>
                    <th scope="col">Report type</th>
                    <th scope="col">Reported item</th>
                    <th scope="col">Report details</th>
                    <th scope="col">Claim status</th>
                    <th scope="col" data-period-column="weekly">Weekly</th>
                    <th scope="col" data-period-column="monthly">Monthly</th>
                  </tr>
                </thead>
                <tbody id="report-rows" aria-live="polite">
                  <tr><td colspan="6">Loading item reports…</td></tr>
                </tbody>
              </table>
            </div>
          </section>
          <footer class="monthly-report-footer">
            <span>Campus Finds · Cavite State University, Cavite City Campus</span>
            <span>For school administration use</span>
          </footer>
        </article>
      </div>
    </main>
  </div>
  <script>
    document.querySelector("#report-generated-date").textContent = new Intl.DateTimeFormat("en-PH", {
      year: "numeric",
      month: "long",
      day: "numeric"
    }).format(new Date());

    let reportRequest = 0;

    function renderReportItems(items) {
      const rows = document.querySelector("#report-rows");
      rows.replaceChildren();
      if (items.length === 0) {
        const row = document.createElement("tr");
        const emptyCell = document.createElement("td");
        emptyCell.colSpan = document.querySelector("#report-period-filter").value === "both" ? 6 : 5;
        emptyCell.textContent = "No item reports found for this period.";
        row.append(emptyCell);
        rows.append(row);
        return;
      }

      for (const item of items) {
        const row = document.createElement("tr");
        const typeCell = document.createElement("td");
        const typeLabel = document.createElement("span");
        typeLabel.className = "monthly-report-type-cell item-report-type";
        typeLabel.textContent = "Item reports";
        typeCell.append(typeLabel);

        const itemCell = document.createElement("td");
        itemCell.className = "item-report-thumbnail-cell";
        if (Number(item.has_image)) {
          const image = document.createElement("img");
          image.className = "item-report-thumbnail";
          image.src = `api.php?action=image&id=${encodeURIComponent(item.representative_id)}`;
          image.alt = `${item.title} photo`;
          image.loading = "lazy";
          itemCell.append(image);
        } else {
          const placeholder = document.createElement("span");
          placeholder.className = "item-report-thumbnail item-report-thumbnail-placeholder";
          placeholder.setAttribute("aria-hidden", "true");
          placeholder.textContent = "▧";
          itemCell.append(placeholder);
        }
        const itemName = document.createElement("span");
        itemName.className = "item-report-name";
        itemName.textContent = item.title;
        itemCell.append(itemName);

        const detailsCell = document.createElement("td");
        detailsCell.className = "item-report-details";
        const name = document.createElement("p");
        const nameLabel = document.createElement("strong");
        nameLabel.textContent = "Report Name: ";
        name.append(nameLabel, document.createTextNode(`${item.title} - ${item.item_type === "found" ? "Found" : "Lost"} Item`));
        const details = document.createElement("p");
        const detailsLabel = document.createElement("strong");
        detailsLabel.textContent = "Report Details: ";
        details.append(detailsLabel, document.createTextNode(item.description || "No description provided."));
        if (item.location) details.append(document.createTextNode(` Location: ${item.location}.`));
        detailsCell.append(name, details);

        const claimStatusCell = document.createElement("td");
        claimStatusCell.className = "monthly-report-claim-status";
        if (item.item_type === "found") {
          const claimStatus = document.createElement("span");
          const claimed = Number(item.is_claimed) === 1;
          claimStatus.className = "status-pill " + (claimed ? "claimed" : "unclaimed");
          claimStatus.textContent = claimed ? "Claimed" : "Unclaimed";
          claimStatusCell.append(claimStatus);
        } else {
          claimStatusCell.textContent = "—";
        }

        const weeklyCell = document.createElement("td");
        weeklyCell.className = "item-report-count";
        weeklyCell.dataset.periodColumn = "weekly";
        weeklyCell.textContent = item.weekly_count;
        const monthlyCell = document.createElement("td");
        monthlyCell.className = "item-report-count";
        monthlyCell.dataset.periodColumn = "monthly";
        monthlyCell.textContent = item.monthly_count;
        row.append(typeCell, itemCell, detailsCell, claimStatusCell, weeklyCell, monthlyCell);
        rows.append(row);
      }
    }

    async function loadReport() {
      const errorMessage = document.querySelector("#monthly-report-error");
      const requestId = ++reportRequest;
      const periodType = document.querySelector("#report-period-filter").value;
      document.querySelectorAll("[data-period-column]").forEach((column) => {
        column.hidden = periodType !== "both" && column.dataset.periodColumn !== periodType;
      });
      try {
        const type = document.querySelector("#report-type-filter").value;
        const claimStatus = document.querySelector("#report-claim-filter").value;
        const response = await fetch(
          "api.php?action=admin-monthly-report&period=" + encodeURIComponent(periodType)
            + "&type=" + encodeURIComponent(type) + "&claim=" + encodeURIComponent(claimStatus),
          { credentials: "same-origin" }
        );
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Could not load the item report.");
        if (requestId !== reportRequest) return;
        const report = result.report;
        const title = periodType === "both"
          ? "Weekly & Monthly Item Reports"
          : `${periodType === "weekly" ? "Weekly" : "Monthly"} Item Reports`;
        document.querySelector("#report-heading").textContent = title;
        document.querySelector("#report-subtitle").textContent = periodType === "both"
          ? "Compare item report activity for this week and month."
          : `Item reports submitted this ${periodType === "weekly" ? "week" : "month"}.`;
        document.querySelector("#report-document-heading").textContent = title;
        document.querySelector("#summary-section-title").lastChild.textContent =
          ` ${periodType === "both" ? "Weekly & monthly" : periodType === "weekly" ? "Weekly" : "Monthly"} item report summary`;
        document.querySelector("#report-period").textContent = report.period;
        const typeLabel = type === "all" ? "ALL REPORT TYPES" : `${type.toUpperCase()} ITEMS`;
        document.querySelector("#report-type-label").textContent = `${typeLabel} · AUTO-UPDATED`;
        renderReportItems(report.items);
        errorMessage.hidden = true;
        document.querySelector("#print-report").disabled = false;
      } catch (error) {
        if (requestId !== reportRequest) return;
        console.error("Unable to load the Campus Finds item report.", error);
        errorMessage.textContent = error.message;
        errorMessage.hidden = false;
      }
    }

    document.querySelector("#print-report").addEventListener("click", () => window.print());
    document.querySelector("#report-period-filter").addEventListener("change", loadReport);
    document.querySelector("#report-type-filter").addEventListener("change", loadReport);
    document.querySelector("#report-claim-filter").addEventListener("change", loadReport);
    loadReport();
    document.querySelector("[data-logout]").addEventListener("click", async (event) => {
      const button = event.currentTarget;
      try {
        const response = await fetch("api.php?action=logout", {
          method: "POST",
          credentials: "same-origin",
          headers: { "X-CSRF-Token": button.dataset.csrf }
        });
        if (!response.ok) throw new Error("Unable to end this session.");
        window.location.href = "index.html";
      } catch (error) {
        console.error("Unable to log out of Campus Finds.", error);
        window.alert("Could not log out. Check your connection and try again.");
      }
    });
  </script>
</body>
</html>
