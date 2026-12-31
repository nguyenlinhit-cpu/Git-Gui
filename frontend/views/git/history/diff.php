<?php
/**
 * Làm gì: Hiển thị hai cột so sánh nội dung cùng lựa chọn các bản cần so.
 */
?>
      <section id="view-diff" class="view-pane is-hidden">
        <form id="diff-form" class="toolbar">
          <select id="diff-mode">
            <option value="worktree">Chưa stage (Worktree)</option>
            <option value="staged">Đã stage (Index)</option>
            <option value="commit">Một commit</option>
            <option value="commits" selected>So sánh A → B</option>
          </select>
          <span id="diff-from-wrap">
            <label for="diff-from-choice">Commit A</label>
            <select id="diff-from-choice">
              <option value="">Chọn mã commit</option>
              <option value=":manual:">Nhập mã khác…</option>
            </select>
            <input id="diff-from" type="text" aria-label="Nhập mã commit A" placeholder="Mã commit A" hidden>
          </span>
          <span id="diff-to-wrap" hidden>
            <label id="diff-to-label" for="diff-to-choice">Commit B</label>
            <select id="diff-to-choice">
              <option value="">Chọn mã commit</option>
              <option value=":manual:">Nhập mã khác…</option>
            </select>
            <input id="diff-to" type="text" aria-label="Nhập mã commit B" placeholder="Mã commit B" hidden>
          </span>
          <label id="diff-file-filter" class="diff-file-filter">
            <input id="diff-selected-only" type="checkbox" disabled>
            Chỉ tệp đang chọn
          </label>
        </form>
        <div id="diff-commit-bar" class="muted" hidden>
          <span id="diff-commit-meta"></span>
        </div>
        <div id="diff-summary" class="muted"></div>
        <div id="diff-error" class="msg-error" hidden></div>
        <div id="diff-output" class="diff-results" hidden></div>
      </section>
