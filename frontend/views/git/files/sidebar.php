<?php
/**
 * Làm gì: Hiển thị cây thư mục và tệp của kho Git đang mở.
 */
?>
      <section id="side-explorer" class="side-section">
        <div class="side-head">
          <span class="side-title">EXPLORER</span>
          <span id="explorer-count" class="muted"></span>
          <button id="explorer-refresh" class="row-act" type="button">↻</button>
        </div>
        <div class="side-body">
          <input id="explorer-filter" class="filter-input" type="search" placeholder="Lọc tệp...">
          <div id="explorer-error" class="msg-error" hidden></div>
          <ul id="explorer-tree" class="tree-list"></ul>
          <div id="explorer-empty" class="muted" hidden>Không có tệp nào.</div>
        </div>
      </section>
