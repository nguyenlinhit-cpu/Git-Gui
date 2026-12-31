<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/issues/editor.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Hiển thị màn hình soạn thảo để tạo Issue mới hoặc chỉnh sửa Issue hiện có.
 *   Bố cục chia 2 cột: bên trái gồm thanh chọn Status, ô nhập tiêu đề, trình soạn
 *   mô tả Markdown (chuyển đổi Write/Preview + các nút định dạng nhanh) và nút
 *   "Create more" / Cancel / Create; bên phải cho chọn Assignees, Labels và Type.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng bởi `frontend/views/github/issues/index.php`.
 *   - Được điều khiển bởi `frontend/public/github/issues/issue-editor.js` và
 *     `frontend/public/github/issues/markdown.js`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Mặc định ẩn (`hidden`); khi người dùng bấm "New issue" hoặc nút sửa "✎",
 *   panel hiện lên và tự tải các lựa chọn Assignees/Labels/Types của kho GitHub.
 * ============================================================================
 */
?>
<?php /* Màn hình tạo mới / chỉnh sửa Issue gồm form 2 cột (nội dung chính bên trái, thuộc tính bên phải) */ ?>
<div id="gh-issue-editor-pane" hidden>
  <h3 id="gh-issue-editor-title">Create new issue</h3>
  <form id="gh-issue-editor-form" class="gh-issue-columns">
<?php /* Cột trái: Trạng thái ban đầu, ô tiêu đề bắt buộc, trình soạn Markdown có Preview và nút gửi */ ?>
    <div class="gh-issue-content">
      <label for="gh-issue-title-input">Add a title <span class="gh-required">*</span></label>
      <div class="gh-issue-title-row">
        <details id="gh-issue-status-menu" class="gh-issue-status-menu">
          <summary id="gh-issue-status-trigger" aria-label="Status: Backlog" title="Status: Backlog"><span id="gh-issue-status-icon" aria-hidden="true">⊙</span><span aria-hidden="true">▾</span></summary>
          <div class="gh-issue-status-popup"><h4>Status</h4><div id="gh-issue-status-choices"></div><p id="gh-issue-status-help" class="muted" role="status"></p></div>
        </details>
        <input id="gh-issue-title-input" required maxlength="256" placeholder="Title" autocomplete="off">
      </div>
      <label for="gh-issue-body-input">Add a description</label>
      <div class="gh-issue-box gh-markdown-editor">
        <div class="gh-markdown-toolbar">
          <div role="tablist" aria-label="Soạn nội dung issue">
            <button id="gh-issue-write-tab" type="button" class="btn" role="tab" aria-selected="true" aria-controls="gh-issue-write-panel">Write</button>
            <button id="gh-issue-preview-tab" type="button" class="btn" role="tab" aria-selected="false" aria-controls="gh-issue-preview-panel" tabindex="-1">Preview</button>
          </div>
          <div id="gh-issue-format-tools" role="group" aria-label="Định dạng Markdown">
            <button type="button" class="btn" data-issue-format="heading" title="Heading">H</button>
            <button type="button" class="btn" data-issue-format="bold" title="Bold"><strong>B</strong></button>
            <button type="button" class="btn" data-issue-format="italic" title="Italic"><em>I</em></button>
            <button type="button" class="btn" data-issue-format="quote" title="Quote">❯</button>
            <button type="button" class="btn" data-issue-format="code" title="Code">&lt;&gt;</button>
            <button type="button" class="btn" data-issue-format="link" title="Link">↗</button>
            <button type="button" class="btn" data-issue-format="list" title="List">☷</button>
            <button type="button" class="btn" data-issue-format="task" title="Task list">☑</button>
          </div>
        </div>
        <div id="gh-issue-write-panel" role="tabpanel" aria-labelledby="gh-issue-write-tab"><textarea id="gh-issue-body-input" rows="17" maxlength="65536" placeholder="Type your description here…" aria-label="Mô tả issue"></textarea></div>
        <div id="gh-issue-preview-panel" role="tabpanel" aria-labelledby="gh-issue-preview-tab" hidden>
        <p id="gh-issue-preview-status" class="muted gh-issue-preview-status" role="status" hidden></p>
        <iframe id="gh-issue-preview-frame" class="gh-markdown-frame" title="Xem trước mô tả issue" sandbox="allow-popups allow-popups-to-escape-sandbox" hidden></iframe>
        </div>
        <div class="gh-markdown-footer muted">Markdown supported · Ctrl+Enter để gửi</div>
      </div>
      <div class="gh-issue-editor-actions">
        <label id="gh-issue-create-more-wrap"><input id="gh-issue-create-more" type="checkbox"> Create more</label>
        <button id="gh-issue-cancel" class="btn" type="button">Cancel</button>
        <button id="gh-issue-submit" class="btn btn-commit" type="submit" disabled>Create</button>
      </div>
    </div>
<?php /* Cột phải: Bộ chọn Assignees (kèm gán nhanh cho chính mình), Labels và Type */ ?>
    <aside class="gh-issue-sidebar">
      <div class="gh-issue-metadata">
        <details class="gh-issue-choice" id="gh-issue-assignees-menu"><summary>Assignees <span aria-hidden="true">⚙</span></summary><div class="gh-issue-choice-popup"><h4>Select assignees</h4><input id="gh-issue-assignee-search" type="search" placeholder="Filter assignees" aria-label="Filter assignees"><div id="gh-issue-assignee-choices" class="gh-issue-choice-list"></div></div></details>
        <div class="gh-issue-assignee-value"><span id="gh-issue-assignee-selected" class="muted"></span><button id="gh-issue-assign-self" class="gh-issue-text-button" type="button" disabled>Assign yourself</button></div>
      </div>
      <div class="gh-issue-metadata">
        <details class="gh-issue-choice" id="gh-issue-labels-menu"><summary>Labels <span aria-hidden="true">⚙</span></summary><div class="gh-issue-choice-popup"><h4>Apply labels to this issue</h4><input id="gh-issue-label-search" type="search" placeholder="Filter labels" aria-label="Filter labels"><div id="gh-issue-label-choices" class="gh-issue-choice-list"></div></div></details>
        <div id="gh-issue-label-selected" class="gh-issue-labels"></div>
      </div>
      <div id="gh-issue-type-wrap" class="gh-issue-metadata">
        <details class="gh-issue-choice" id="gh-issue-types-menu"><summary>Type <span aria-hidden="true">⚙</span></summary><div class="gh-issue-choice-popup"><h4>Select issue type</h4><input id="gh-issue-type-search" type="search" placeholder="Filter types" aria-label="Filter types"><div id="gh-issue-type-choices" class="gh-issue-choice-list"></div></div></details>
        <span id="gh-issue-type-selected" class="muted">No type</span>
        <select id="gh-issue-type" aria-label="Type" hidden><option value="">No type</option></select>
      </div>
      <p id="gh-issue-options-status" class="muted" role="status"></p>
      <button id="gh-issue-options-retry" class="btn" type="button">↻ Tải lại lựa chọn</button>
    </aside>
  </form>
</div>
