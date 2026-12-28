<section id="gh-history-page" class="gh-history-page" aria-labelledby="gh-history-title" hidden>
  <header class="gh-history-heading"><h2 id="gh-history-title" tabindex="-1">Commits</h2><button id="gh-history-close" class="btn" type="button">← Repository</button></header>
  <div id="gh-history-list-pane">
    <div class="gh-history-toolbar">
      <select id="gh-history-branch" aria-label="Chọn nhánh lịch sử"></select>
      <div class="gh-history-filters">
        <select id="gh-history-author" aria-label="Lọc tác giả commit"><option value="">All users</option></select>
        <select id="gh-history-time" aria-label="Lọc thời gian commit"><option value="">All time</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last year</option><option value="custom">Custom range…</option></select>
      </div>
    </div>
    <form id="gh-history-dates" class="gh-history-dates" hidden><label>From <input id="gh-history-since" type="date" required></label><label>To <input id="gh-history-until" type="date" required></label><button class="btn" type="submit">Apply</button></form>
    <p id="gh-history-context" class="muted"></p>
    <div class="gh-history-options-status"><span id="gh-history-options-warning" class="muted" role="status"></span><button id="gh-history-options-retry" class="btn" type="button" hidden>↻ Tải lại bộ lọc</button></div>
    <p id="gh-history-error" class="msg-error" role="alert" hidden></p>
    <p id="gh-history-copy-status" class="muted" role="status"></p>
    <div id="gh-history-list" class="gh-history-timeline"></div>
    <p id="gh-history-status" class="muted" role="status"></p>
    <div class="gh-history-actions"><button id="gh-history-retry" class="btn" type="button" hidden>↻ Thử lại</button><button id="gh-history-more" class="btn" type="button" hidden>Load more</button></div>
  </div>
  <div id="gh-history-detail-pane" hidden>
    <button id="gh-history-detail-back" class="btn" type="button">← Commits</button>
    <h3 id="gh-history-detail-title" tabindex="-1"></h3>
    <p id="gh-history-detail-meta" class="muted"></p>
    <pre id="gh-history-detail-message" class="gh-history-full-message"></pre>
    <p id="gh-history-detail-error" class="msg-error" role="alert" hidden></p>
    <div id="gh-history-detail-files"></div>
    <p id="gh-history-detail-status" class="muted" role="status"></p>
    <div class="gh-history-actions"><button id="gh-history-detail-retry" class="btn" type="button" hidden>↻ Thử lại</button><button id="gh-history-detail-more" class="btn" type="button" hidden>Load more files</button></div>
  </div>
</section>
<dialog id="gh-history-checks-dialog" aria-labelledby="gh-history-checks-title"><div class="gh-history-heading"><h3 id="gh-history-checks-title">Checks</h3><button id="gh-history-checks-close" class="btn" type="button">Đóng</button></div><p id="gh-history-checks-warning" class="muted" role="status"></p><ul id="gh-history-checks-list"></ul><button id="gh-history-checks-retry" class="btn" type="button">↻ Refresh checks</button></dialog>
