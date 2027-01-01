<?php
/**
 * Làm gì: Hiển thị biểu mẫu tạo kho GitHub và các lựa chọn ban đầu của kho.
 */

?>
<?php /* Panel biểu mẫu tạo kho GitHub mới chia làm 2 bước: General và Configuration */ ?>
<div id="gh-create-panel" class="gh-create" hidden>
  <button id="gh-create-back" class="btn" type="button">← Repository</button>
  <h2>Create a new repository</h2>
  <p class="muted">Repositories contain a project's files and version history.<br><em>Required fields are marked with an asterisk (*).</em></p>
  <form id="gh-create-form">
<?php /* Bước 1: Thông tin chung — chủ sở hữu, tên kho (bắt buộc) và mô tả ngắn tối đa 350 ký tự */ ?>
    <fieldset class="gh-create-step">
      <legend><span>1</span> General</legend>
      <div class="gh-create-name-row">
        <label>Owner *<div class="gh-create-owner"><img id="gh-create-avatar" alt="" hidden><strong id="gh-create-owner"></strong></div></label>
        <span class="muted gh-create-slash">/</span>
        <label class="gh-create-name">Repository name *<input id="gh-create-name" name="name" required maxlength="100" pattern="[A-Za-z0-9_.\-]+" autocomplete="off" aria-describedby="gh-create-name-hint"></label>
      </div>
      <p id="gh-create-name-hint" class="muted">Great repository names are short and memorable.</p>
      <label>Description<input id="gh-create-description" name="description" maxlength="350" aria-describedby="gh-create-description-count"></label>
      <small id="gh-create-description-count" class="muted">0 / 350 characters</small>
    </fieldset>
<?php /* Bước 2: Cấu hình khởi tạo — quyền hiển thị Public/Private, README, .gitignore, License và loại hash */ ?>
    <fieldset class="gh-create-step">
      <legend><span>2</span> Configuration</legend>
      <div class="gh-create-box">
        <label class="gh-create-option"><span><strong>Choose visibility *</strong><small>Choose who can see and commit to this repository</small></span><select id="gh-create-visibility" name="visibility"><option value="public">Public</option><option value="private">Private</option></select></label>
      </div>
      <div class="gh-create-box">
        <label class="gh-create-option"><span><strong>Add README</strong><small>READMEs can be used as longer descriptions.</small></span><input id="gh-create-readme" name="readme" type="checkbox" role="switch"></label>
        <label class="gh-create-option"><span><strong>Add .gitignore</strong><small>.gitignore tells git which files not to track.</small></span><select id="gh-create-gitignore" name="gitignore"><option value="">No .gitignore</option></select></label>
        <label class="gh-create-option"><span><strong>Add license</strong><small>Licenses explain how others can use your code.</small></span><select id="gh-create-license" name="license"><option value="">No license</option></select></label>
      </div>
      <div class="gh-create-box">
        <label class="gh-create-option"><span><strong>Choose hash algorithm <small class="gh-create-preview">Preview</small></strong><small>This cannot be changed after creation. SHA-256 requires Git 2.30 or newer.</small></span><select id="gh-create-hash" name="hash"><option value="sha1">SHA-1</option><option value="sha256">SHA-256</option></select></label>
      </div>
    </fieldset>
<?php /* Vùng báo trạng thái tải mẫu, nút thử lại, thông báo lỗi và nút gửi tạo kho */ ?>
    <p id="gh-create-options-status" class="muted" role="status"></p>
    <button id="gh-create-options-retry" class="btn" type="button" hidden>Thử tải lại mẫu</button>
    <div id="gh-create-error" class="msg-error" role="alert" hidden></div>
    <div class="gh-create-submit"><button id="gh-create-submit" class="btn btn-commit" type="submit">Create repository</button></div>
  </form>
</div>
