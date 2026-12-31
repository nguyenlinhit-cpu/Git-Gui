<?php
/**
 * Làm gì: Hiển thị các tệp thay đổi, phần chọn tệp và ô tạo bản lưu Git.
 */
?>
      <section id="side-changes" class="side-section is-hidden">
        <div class="side-head">
          <span class="side-title">CHANGES</span>
          <button id="status-refresh" class="row-act" type="button">↻</button>
          <button id="add-all" class="row-act" type="button">Add tất cả</button>
        </div>
        <div class="side-body">
          <div class="muted" style="margin-bottom:6px;">
            <strong id="commit-branch">HEAD</strong> · <span id="commit-counts"></span>
          </div>
          <div class="scope-bar" role="tablist" aria-label="Lọc trạng thái">
            <button class="scope-btn active" data-changes-scope="all" type="button">Tất cả</button>
            <button class="scope-btn" data-changes-scope="unstaged" type="button">Chưa stage</button>
            <button class="scope-btn" data-changes-scope="staged" type="button">Đã stage</button>
          </div>
          <div id="group-conflicted" hidden>
            <div class="grp-title"><span>Xung đột</span><span id="count-conflicted">0</span></div>
            <ul id="list-conflicted" class="file-list"></ul>
          </div>
          <div id="group-staged">
            <div class="grp-title"><span>Đã stage</span><span id="count-staged">0</span></div>
            <ul id="list-staged" class="file-list"></ul>
          </div>
          <div id="group-unstaged">
            <div class="grp-title"><span>Chưa stage</span><span id="count-unstaged">0</span></div>
            <ul id="list-unstaged" class="file-list"></ul>
          </div>
          <div id="group-untracked">
            <div class="grp-title"><span>Tệp mới</span><span id="count-untracked">0</span></div>
            <ul id="list-untracked" class="file-list"></ul>
          </div>
        </div>
        <div class="commit-box">
          <textarea id="commit-message" placeholder="Nội dung commit (Ctrl+Enter)..."></textarea>
          <button id="commit" class="btn btn-commit" type="button" disabled>Commit</button>
          <div id="commit-hint" class="muted"></div>
          <div id="commit-result" class="msg-ok" hidden></div>
        </div>
      </section>
