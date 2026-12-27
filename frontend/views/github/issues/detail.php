<div id="gh-issue-detail-pane" hidden>
  <div class="gh-issue-detail-heading">
    <h3 id="gh-issue-detail-title"></h3>
    <button id="gh-issue-edit" class="gh-issue-text-button" type="button" aria-label="Edit issue" title="Edit issue" disabled>✎</button>
    <button id="gh-issue-detail-new" class="btn btn-commit" type="button" disabled>New issue</button>
  </div>
  <p class="gh-issue-detail-summary"><span id="gh-issue-detail-state" class="gh-issue-state"></span> <span id="gh-issue-detail-meta" class="muted"></span></p>
  <p id="gh-issue-detail-loading" class="muted" role="status" hidden></p>
  <button id="gh-issue-detail-retry" class="btn" type="button" hidden>↻ Thử lại</button>
  <div id="gh-issue-detail-columns" class="gh-issue-columns" hidden>
    <div class="gh-issue-content">
      <article class="gh-issue-box gh-issue-conversation">
        <header class="gh-issue-conversation-header"><span id="gh-issue-author-avatar"></span><strong id="gh-issue-detail-author"></strong><span id="gh-issue-detail-created" class="muted"></span><span id="gh-issue-author-badge" class="gh-issue-owner-badge" hidden>Owner</span></header>
        <p id="gh-issue-detail-status" class="muted gh-issue-preview-status" role="status"></p>
        <iframe id="gh-issue-detail-frame" class="gh-markdown-frame" title="Nội dung issue" sandbox="allow-popups allow-popups-to-escape-sandbox"></iframe>
      </article>
      <ol id="gh-issue-activity" class="gh-issue-activity" aria-label="Lịch sử hoạt động và bình luận"></ol>
      <div class="gh-issue-activity-footer"><span id="gh-issue-activity-status" class="muted" role="status"></span><button id="gh-issue-activity-more" class="btn" type="button" hidden>Load more</button><button id="gh-issue-activity-retry" class="btn" type="button" hidden>↻ Thử lại</button></div>
      <form id="gh-issue-comment-form">
        <label for="gh-issue-comment-input" class="gh-issue-comment-label">Add a comment</label>
        <div class="gh-issue-box gh-markdown-editor">
          <div class="gh-markdown-toolbar">
            <div role="tablist" aria-label="Soạn bình luận">
              <button id="gh-issue-comment-write-tab" class="btn" type="button" role="tab" aria-selected="true" aria-controls="gh-issue-comment-write-panel">Write</button>
              <button id="gh-issue-comment-preview-tab" class="btn" type="button" role="tab" aria-selected="false" aria-controls="gh-issue-comment-preview-panel" tabindex="-1">Preview</button>
            </div>
            <div id="gh-issue-comment-tools" role="group" aria-label="Định dạng bình luận">
              <button class="btn" type="button" data-issue-format="heading" title="Heading">H</button>
              <button class="btn" type="button" data-issue-format="bold" title="Bold"><strong>B</strong></button>
              <button class="btn" type="button" data-issue-format="italic" title="Italic"><em>I</em></button>
              <button class="btn" type="button" data-issue-format="quote" title="Quote">❯</button>
              <button class="btn" type="button" data-issue-format="code" title="Code">&lt;&gt;</button>
              <button class="btn" type="button" data-issue-format="link" title="Link">↗</button>
              <button class="btn" type="button" data-issue-format="list" title="List">☷</button>
              <button class="btn" type="button" data-issue-format="task" title="Task list">☑</button>
            </div>
          </div>
          <div id="gh-issue-comment-write-panel" role="tabpanel" aria-labelledby="gh-issue-comment-write-tab"><textarea id="gh-issue-comment-input" rows="5" maxlength="65536" placeholder="Use Markdown to format your comment" aria-label="Bình luận" disabled></textarea></div>
          <div id="gh-issue-comment-preview-panel" role="tabpanel" aria-labelledby="gh-issue-comment-preview-tab" hidden><p id="gh-issue-comment-preview-status" class="muted gh-issue-preview-status" role="status"></p><iframe id="gh-issue-comment-preview-frame" class="gh-markdown-frame" title="Xem trước bình luận" sandbox="allow-popups allow-popups-to-escape-sandbox"></iframe></div>
          <div class="gh-markdown-footer muted">Markdown supported · Ctrl+Enter để gửi</div>
        </div>
        <p id="gh-issue-comment-permission" class="muted" role="status"></p>
        <p id="gh-issue-comment-error" class="msg-error" role="alert" hidden></p>
        <p id="gh-issue-comment-result" class="msg-ok" role="status" hidden></p>
        <div class="gh-issue-editor-actions"><div class="gh-issue-close-control"><button id="gh-issue-state-toggle" class="btn" type="button" disabled>Close issue</button><details id="gh-issue-close-menu" hidden><summary id="gh-issue-close-trigger" class="btn" aria-label="Chọn trạng thái issue" title="Chọn trạng thái issue">▾</summary><div class="gh-issue-close-popup"><div id="gh-issue-close-open-choices"></div><h4>Close issue as</h4><div id="gh-issue-close-closed-choices"></div><div id="gh-issue-duplicate-wrap" hidden><label for="gh-issue-duplicate-number">Issue gốc #</label><input id="gh-issue-duplicate-number" type="number" min="1" step="1" placeholder="Số issue gốc"><button id="gh-issue-duplicate-confirm" class="btn" type="button">Close as duplicate</button><p id="gh-issue-duplicate-error" role="alert" class="msg-error" hidden></p></div><p id="gh-issue-close-help" class="muted" role="status"></p></div></details></div><button id="gh-issue-comment-submit" class="btn btn-commit" type="submit" disabled>Comment</button></div>
      </form>
    </div>
    <aside id="gh-issue-detail-sidebar" class="gh-issue-sidebar" aria-label="Quản lý issue của chủ repo" hidden>
      <section class="gh-issue-detail-metadata"><h4>Assignees <button id="gh-issue-detail-assignees-edit" class="gh-issue-text-button" type="button" aria-label="Edit assignees">⚙</button></h4><div id="gh-issue-detail-assignees" class="muted"></div></section>
      <section class="gh-issue-detail-metadata"><h4>Labels <button id="gh-issue-detail-labels-edit" class="gh-issue-text-button" type="button" aria-label="Edit labels">⚙</button></h4><div id="gh-issue-detail-labels" class="gh-issue-labels"></div></section>
      <section class="gh-issue-detail-metadata"><h4>Type <button id="gh-issue-detail-type-edit" class="gh-issue-text-button" type="button" aria-label="Edit type">⚙</button></h4><p id="gh-issue-detail-type" class="muted"></p></section>
      <section class="gh-issue-detail-metadata"><h4>Fields</h4><a class="gh-issue-owner-link" target="_blank" rel="noopener noreferrer">Add fields on GitHub ↗</a></section>
      <section class="gh-issue-detail-metadata"><h4>Relationships</h4><a class="gh-issue-owner-link" target="_blank" rel="noopener noreferrer">Manage relationships on GitHub ↗</a></section>
      <section class="gh-issue-detail-metadata"><h4>Development</h4><a class="gh-issue-owner-link" target="_blank" rel="noopener noreferrer">Link a pull request on GitHub ↗</a></section>
      <section class="gh-issue-detail-metadata"><h4>Notifications</h4><a class="gh-issue-owner-link" target="_blank" rel="noopener noreferrer">Manage notifications on GitHub ↗</a></section>
      <section class="gh-issue-detail-metadata"><h4>Participants</h4><div id="gh-issue-detail-participants" class="gh-issue-participants"></div><p class="muted gh-issue-participants-note">Tác giả và người bình luận trong lịch sử đã tải.</p></section>
      <section class="gh-issue-detail-metadata"><h4>Manage issue</h4><a id="gh-issue-owner-manage" target="_blank" rel="noopener noreferrer">Các công cụ quản trị trên GitHub ↗</a></section>
    </aside>
  </div>
  <div class="gh-issue-detail-navigation"><button id="gh-issue-detail-back" class="btn" type="button">← Issues</button><a id="gh-issue-open-github" class="btn" target="_blank" rel="noopener noreferrer">Mở trên GitHub ↗</a></div>
</div>
