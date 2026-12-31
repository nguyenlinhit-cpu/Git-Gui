<?php
/**
 * Làm gì: Hiển thị lựa chọn khôi phục một tệp, nhiều tệp hoặc toàn bộ kho.
 */
?>
      <section id="view-restore" class="view-pane is-hidden">
        <form id="restore-form" class="toolbar">
          <select id="restore-scope">
            <option value="file">Một tệp (file)</option>
            <option value="files">Nhiều tệp</option>
            <option value="repo">Toàn bộ repository (repo)</option>
          </select>
          <select id="restore-commit-select"></select>
          <input id="restore-hash" type="text" placeholder="Hash commit đầy đủ">
          <span id="restore-file-wrap"><input id="restore-file" type="text" placeholder="Đường dẫn tệp"></span>
          <button class="btn btn-primary" type="submit">Khôi phục</button>
        </form>
        <div id="restore-tree" class="restore-tree" hidden></div>
        <div id="restore-result" class="msg-ok" hidden></div>
        <div id="restore-error" class="msg-error" hidden></div>
      </section>
