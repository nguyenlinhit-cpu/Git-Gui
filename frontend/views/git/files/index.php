<?php
/**
 * Làm gì: Hiển thị nội dung tệp, nút chỉnh sửa và thông tin người sửa từng dòng.
 */
?>
      <section id="view-code" class="view-pane">
        <form id="code-form" class="toolbar">
          <input id="code-file" type="text" aria-label="Đường dẫn tệp, nhấn Enter để mở" placeholder="Đường dẫn tệp..." style="min-width:220px;">
          <button id="code-edit-btn" class="btn" type="button" hidden>Chỉnh sửa</button>
          <button id="code-save-btn" class="btn btn-primary" type="button" hidden disabled>Lưu</button>
          <button id="code-cancel-btn" class="btn" type="button" hidden>Hủy</button>
        </form>
        <div id="code-meta" class="muted">Chọn một tệp trong Explorer để xem mã nguồn và tác giả từng dòng.</div>
        <div id="code-error" class="msg-error" hidden></div>
        <div id="code-result" class="msg-ok" hidden></div>
        <div id="code-output" hidden>
          <table class="code-table"><tbody id="code-body"></tbody></table>
        </div>
        <div id="code-editor-wrap" class="code-editor-wrap" hidden>
          <textarea id="code-editor" class="code-editor" spellcheck="false" aria-label="Nội dung mã nguồn đang chỉnh sửa"></textarea>
        </div>
      </section>
