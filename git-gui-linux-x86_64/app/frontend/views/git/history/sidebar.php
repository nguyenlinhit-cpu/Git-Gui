<?php
/**
 * Làm gì: Hiển thị danh sách bản lưu Git và nút tải thêm lịch sử.
 */
?>
      <section id="side-history" class="side-section is-hidden">
        <div class="side-head">
          <span class="side-title">HISTORY</span>
          <button id="history-refresh" class="row-act" type="button">↻</button>
        </div>
        <div class="side-body">
          <div id="log-error" class="msg-error" hidden></div>
          <ul id="log-list" class="log-list"></ul>
          <div id="log-empty" class="muted" hidden>Chưa có commit.</div>
          <button id="log-more" class="btn" type="button" hidden>Tải thêm</button>
        </div>
      </section>
