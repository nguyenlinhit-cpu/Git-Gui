<?php
/**
 * Làm gì: Hiển thị khung sơ đồ phân tích và lời nhắc chọn kho trước khi phân tích.
 */
?>
      <section id="view-analysis" class="view-pane view-pane-analysis is-hidden">
        <div id="analysis-empty" class="empty-state" hidden>
          <div class="empty-card">
            <div class="empty-ico">📂</div>
            <h3>Chưa mở repository</h3>
            <p class="muted">Hãy mở một repository để phân tích sơ đồ codebase.</p>
            <div style="margin-top:12px;display:flex;gap:8px;justify-content:center;">
              <button id="analysis-choose-repo" class="btn btn-primary" type="button">Mở thư mục…</button>
            </div>
          </div>
        </div>
        <iframe id="analysis-frame" class="analysis-frame" title="Codebase Constellation"></iframe>
      </section>
