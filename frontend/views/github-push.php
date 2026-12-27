<section id="gh-push-panel" class="gh-create" hidden aria-labelledby="gh-push-title">
  <button id="gh-push-back" class="btn" type="button">← Repository</button>
  <h2 id="gh-push-title">Push commits</h2>
  <p id="gh-push-summary" class="muted" role="status"></p>
  <form id="gh-push-form" class="gh-form">
    <label for="gh-push-branch">Nhánh đích</label>
    <input id="gh-push-branch" type="text" list="gh-push-branches" required autocomplete="off" placeholder="main">
    <datalist id="gh-push-branches"></datalist>
    <button id="gh-push-preview" class="btn" type="button">Tải bản xem trước</button>
    <label for="gh-push-messages">Nội dung các commit sẽ gửi</label>
    <textarea id="gh-push-messages" rows="7" readonly></textarea>
    <p class="muted">Nội dung đã được lưu ở Changes. Push gửi toàn bộ commit chưa có trên nhánh đích.</p>
    <details open>
      <summary id="gh-push-files-summary">Tệp trong các commit</summary>
      <pre id="gh-push-files" style="white-space:pre-wrap;overflow-wrap:anywhere;"></pre>
    </details>
    <div id="gh-push-error" class="msg-error" role="alert" hidden></div>
    <div id="gh-push-result" class="msg-ok" role="status" hidden></div>
    <button id="gh-push-send" class="btn btn-commit" type="submit" disabled>Push</button>
  </form>
</section>
