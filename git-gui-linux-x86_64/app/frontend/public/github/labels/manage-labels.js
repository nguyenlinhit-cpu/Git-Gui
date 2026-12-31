'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (labels/manage-labels.js)
 * ============================================================================
 * - Quản lý toàn bộ nhãn (Labels) dùng cho Issues và Pull Requests của một
 *   repository GitHub: xem danh sách nhãn đang hoạt động / đã lưu trữ
 *   (archived), tìm kiếm & sắp xếp A-Z / Z-A, tạo nhãn mới với bộ chọn màu
 *   trực quan (có xem trước màu chữ tự động theo độ tương phản), chỉnh sửa,
 *   lưu trữ/bỏ lưu trữ và xóa nhãn (kèm hộp thoại xác nhận).
 * - Hình dung đơn giản: Giống trang "Labels" trong mục Issues trên GitHub —
 *   bạn có thể tạo ra các thẻ màu như `bug`, `enhancement`, `urgent` và ngay
 *   sau khi tạo/sửa/xóa, danh sách lọc trong mục Issues cũng tự cập nhật theo.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi hàm `loadGitHubLabels()` từ `issues/issue-view.js` khi người dùng
 *   chuyển sang tab điều hướng "Labels" (`#gh-labels-nav`).
 * - Dùng chung ngữ cảnh toàn cục `ghIssueContext` và gọi `loadIssueOptions()`
 *   (từ `issues/issue-view.js`) mỗi khi danh sách nhãn thay đổi.
 * - Gọi `issueLabelPill()` (từ `issues/markdown.js`) và `branchSearchText()`
 *   (từ `branch-picker.js`).
 * - Gọi API backend:
 *   + `GET /api/github/labels?owner=...&repo=...`
 *   + `POST /api/github/labels/create`
 *   + `POST /api/github/labels/update`
 *   + `POST /api/github/labels/delete`
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mở tab Labels -> `loadGitHubLabels()` tải toàn bộ nhãn cùng cờ quyền ghi
 *    `labelsWritable` rồi vẽ bằng `renderGitHubLabels()`.
 * 2. Bấm "New label" hoặc chọn "Edit" trong menu 3 chấm của từng nhãn ->
 *    `openLabelEditor()` mở hộp thoại modal kèm bản xem trước `previewGitHubLabel()`.
 * 3. Lưu hoặc xóa nhãn -> gọi API tương ứng, sau đó tải lại cả danh sách Labels
 *    lẫn tùy chọn lọc của Issues (`loadIssueOptions`).
 * ============================================================================
 */

/**
 * Chức năng: Lọc, sắp xếp và vẽ danh sách các nhãn (Labels) theo tab đang chọn (`active` hoặc `archived`), từ khóa tìm kiếm và chiều sắp xếp A-Z / Z-A.
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật bộ đếm Active/Archived, nút tạo mới và toàn bộ các dòng `<li>` trong `#gh-label-list`.
 * Gọi đến đâu: Gọi `branchSearchText()`, `issueLabelPill()`, `openLabelEditor()`, `saveGitHubLabel()`, `confirmDeleteLabel()`.
 * Cách hoạt động:
 *   - Bước 1: Lọc `context.labels` theo trạng thái lưu trữ (`archived`) và từ khóa ở tên + mô tả (không phân biệt dấu tiếng Việt).
 *   - Bước 2: Sắp xếp theo tên tiếng Việt xuôi hoặc ngược (`#gh-label-sort`), cập nhật bộ đếm hai tab và trạng thái nút "New label".
 *   - Bước 3: Với mỗi nhãn, tạo dòng gồm viên nhãn màu (`issueLabelPill`), mô tả và menu 3 chấm (`⋯`) chứa 3 thao tác Edit / Archive(Unarchive) / Delete.
 *   - Bước 4: Nếu danh sách rỗng thì hiện thông báo "Không có label phù hợp.".
 */
function renderGitHubLabels() {
    const context=ghIssueContext;if(!context)return;
    const archived=context.labelState==='archived';
    const query=branchSearchText($('gh-label-query').value.trim());
    const labels=context.labels.filter(label=>label.archived===archived&&branchSearchText(label.name+' '+label.description).includes(query));
    labels.sort((a,b)=>a.name.localeCompare(b.name,'vi',{sensitivity:'base'})*($('gh-label-sort').value==='reverse'?-1:1));
    $('gh-label-list').replaceChildren();
    $('gh-label-active-count').textContent=String(context.labels.filter(label=>!label.archived).length);
    $('gh-label-archived-count').textContent=String(context.labels.filter(label=>label.archived).length);
    $('gh-label-active-tab').setAttribute('aria-pressed',String(!archived));$('gh-label-archived-tab').setAttribute('aria-pressed',String(archived));
    $('gh-label-new').disabled=context.busy||!context.labelsWritable;
    for(const label of labels){
        const row=document.createElement('li');row.className='gh-label-row';
        const name=document.createElement('div');name.className='gh-label-name';name.appendChild(issueLabelPill(label));
        const description=document.createElement('span');description.className='muted gh-label-description';description.textContent=label.description;
        const menu=document.createElement('details');menu.className='gh-label-menu';
        const summary=document.createElement('summary');summary.textContent='⋯';summary.setAttribute('aria-label','Thao tác label '+label.name);
        const actions=document.createElement('div');actions.className='gh-label-menu-actions';
        for(const [action,title] of [['edit','Edit'],['archive',label.archived?'Unarchive':'Archive'],['delete','Delete']]){
            const button=document.createElement('button');button.type='button';button.className=action==='delete'?'btn btn-danger':'btn';button.textContent=title;button.disabled=context.busy||!context.labelsWritable;
            button.addEventListener('click',()=>{
                menu.open=false;
                if(action==='edit')openLabelEditor(label);
                else if(action==='archive')saveGitHubLabel({...label,archived:!label.archived},label.name,false);
                else confirmDeleteLabel(label);
            });actions.appendChild(button);
        }
        menu.append(summary,actions);row.append(name,description,menu);$('gh-label-list').appendChild(row);
    }
    $('gh-label-status').hidden=labels.length>0;
    $('gh-label-status').textContent=labels.length?'':'Không có label phù hợp.';
}

/**
 * Chức năng: Tải danh sách toàn bộ nhãn và quyền ghi nhãn của repository từ GitHub.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi lưu `context.labels`, `context.labelsWritable` và gọi `renderGitHubLabels()`.
 * Gọi đến đâu: Gọi API `GET /api/github/labels` qua `api()`, gọi `renderGitHubLabels()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `context.labelSeq` chống ghi đè kết quả cũ, khóa tạm nút tạo mới và hiện trạng thái "Đang tải Labels…".
 *   - Bước 2: Gọi `/api/github/labels`; kiểm tra ngữ cảnh và phiên `seq` còn khớp rồi cập nhật danh sách và vẽ lại giao diện.
 */
async function loadGitHubLabels() {
    const context=ghIssueContext;if(!context)return;
    const seq=++context.labelSeq;
    context.labelsWritable=false;$('gh-label-new').disabled=true;
    $('gh-label-list').replaceChildren();$('gh-label-status').hidden=false;$('gh-label-status').textContent='Đang tải Labels…';
    hideMsg($('gh-issues-error'));
    try{
        const data=await api('/api/github/labels?'+new URLSearchParams({owner:context.owner,repo:context.repo}));
        if(context!==ghIssueContext||seq!==context.labelSeq)return;
        context.labels=data.labels;context.labelsWritable=data.canWrite;renderGitHubLabels();
    }catch(error){if(context===ghIssueContext&&seq===context.labelSeq){$('gh-label-status').textContent='Không tải được Labels.';showMsg($('gh-issues-error'),error.message,true);}}
}

/**
 * Chức năng: Vẽ bản xem trước viên nhãn màu ngay trong hộp thoại tạo/sửa nhãn và đồng bộ mã màu hex sang ô `<input type="color">`.
 * Đầu vào / Đầu ra: Không có tham số; cập nhật `#gh-label-preview` và giá trị của `#gh-label-color-picker` (nếu mã hex hợp lệ 6 ký tự).
 * Gọi đến đâu: Gọi `issueLabelPill()` (từ `issues/markdown.js`) và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ dấu `#` đầu mã màu (nếu người dùng gõ kèm `#`) và vẽ viên nhãn xem trước với tên đang nhập.
 *   - Bước 2: Nếu mã màu đủ 6 ký tự hex hợp lệ thì cập nhật bộ chọn màu trực quan `#gh-label-color-picker`.
 */
function previewGitHubLabel() {
    const color=$('gh-label-color').value.replace(/^#/,'');
    $('gh-label-preview').replaceChildren(issueLabelPill({name:$('gh-label-name').value||'Label preview',color}));
    if(/^[a-f0-9]{6}$/i.test(color))$('gh-label-color-picker').value='#'+color;
}

/**
 * Chức năng: Mở hộp thoại modal tạo nhãn mới (`label = null`) hoặc chỉnh sửa nhãn hiện có (`label` có dữ liệu).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `label` (tùy chọn — đối tượng nhãn cần sửa).
 *   - Đầu ra: Điền sẵn thông tin vào `#gh-label-editor`, vẽ bản xem trước và mở modal.
 * Gọi đến đâu: Gọi `hideMsg()`, `previewGitHubLabel()` và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra có quyền ghi nhãn và không đang bận; lưu bản sao vào `context.labelEditing`.
 *   - Bước 2: Mở khóa mọi ô nhập, điền giá trị mặc định (màu xanh `0969da` khi tạo mới), chỉ hiện checkbox "Archived" khi đang sửa nhãn cũ.
 *   - Bước 3: Cập nhật bản xem trước màu, mở modal và đặt con trỏ vào ô tên nhãn.
 */
function openLabelEditor(label=null) {
    const context=ghIssueContext;if(!context?.labelsWritable||context.busy)return;
    context.labelEditing=label?{...label}:null;
    $('gh-label-save').disabled=false;$('gh-label-cancel').disabled=false;
    for(const id of ['gh-label-name','gh-label-description','gh-label-color','gh-label-color-picker','gh-label-archived'])$(id).disabled=false;
    $('gh-label-editor-title').textContent=label?'Edit label':'New label';
    $('gh-label-name').value=label?.name||'';$('gh-label-description').value=label?.description||'';$('gh-label-color').value=label?.color||'0969da';
    $('gh-label-archived').checked=Boolean(label?.archived);$('gh-label-archived').parentElement.hidden=!label;
    hideMsg($('gh-label-form-error'));previewGitHubLabel();$('gh-label-editor').showModal();$('gh-label-name').focus();
}

/**
 * Chức năng: Gửi yêu cầu tạo nhãn mới hoặc cập nhật nhãn (bao gồm đổi tên, màu, mô tả hoặc lưu trữ/bỏ lưu trữ) lên GitHub, rồi tải lại cả danh sách nhãn lẫn tùy chọn của Issues.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `label` (`{ name, description, color, archived }`), `original` (tên cũ nếu đang sửa, `null` nếu tạo mới), `dialog` (boolean — `true` nếu gọi từ modal tạo/sửa).
 *   - Đầu ra: Promise hoàn tất sau khi lưu thành công, đóng modal (nếu có) và đồng bộ lại dữ liệu.
 * Gọi đến đâu: Gọi API `POST /api/github/labels/create` hoặc `POST /api/github/labels/update`, gọi `renderGitHubLabels()`, `loadGitHubLabels()`, `loadIssueOptions()`, `showMsg()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Bật `context.busy = true`, khóa toàn bộ điều khiển trên form và danh sách nhãn.
 *   - Bước 2: Gửi dữ liệu lên `/api/github/labels/create` hoặc `/api/github/labels/update` (kèm tên cũ `original` để backend biết nhãn nào đang được đổi tên).
 *   - Bước 3: Khi thành công, đóng modal (nếu `dialog = true`), báo kết quả, tải lại danh sách nhãn và gọi `loadIssueOptions()` để các bộ lọc Issue nhận nhãn mới ngay.
 *   - Bước 4: Nếu lỗi thì hiển thị trong modal (hoặc ngoài danh sách nếu là thao tác Archive nhanh); khối `finally` mở khóa lại giao diện.
 */
async function saveGitHubLabel(label, original=null, dialog=true) {
    const context=ghIssueContext;if(!context?.labelsWritable||context.busy)return;
    context.busy=true;$('gh-label-save').disabled=true;$('gh-label-cancel').disabled=true;
    for(const id of ['gh-label-name','gh-label-description','gh-label-color','gh-label-color-picker','gh-label-archived'])$(id).disabled=true;
    hideMsg($('gh-label-form-error'));hideMsg($('gh-issues-error'));renderGitHubLabels();
    try{
        await api('/api/github/labels/'+(original===null?'create':'update'),{owner:context.owner,repo:context.repo,...label,...(original===null?{}:{original})});
        if(context!==ghIssueContext)return;
        if(dialog)$('gh-label-editor').close();
        showMsg($('gh-issues-result'),'Đã lưu label '+label.name+'.');
        context.busy=false;await loadGitHubLabels();loadIssueOptions();
    }catch(error){if(context===ghIssueContext)showMsg($(dialog?'gh-label-form-error':'gh-issues-error'),error.message,true);}
    finally{context.busy=false;if(context===ghIssueContext){$('gh-label-save').disabled=false;$('gh-label-cancel').disabled=false;for(const id of ['gh-label-name','gh-label-description','gh-label-color','gh-label-color-picker','gh-label-archived'])$(id).disabled=false;if(context.labelsWritable)renderGitHubLabels();}}
}

/**
 * Chức năng: Mở hộp thoại modal cảnh báo và hỏi xác nhận trước khi xóa vĩnh viễn một nhãn khỏi repository.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `label` (đối tượng nhãn sắp xóa).
 *   - Đầu ra: Lưu `context.labelDeleting` và mở `#gh-label-delete-dialog`.
 * Gọi đến đâu: Gọi `hideMsg()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu thiếu quyền ghi hoặc đang bận.
 *   - Bước 2: Lưu nhãn đang chờ xóa, điền thông điệp giải thích nhãn sẽ bị gỡ khỏi toàn bộ issue/PR đang dùng nó rồi mở modal.
 */
function confirmDeleteLabel(label) {
    const context=ghIssueContext;if(!context?.labelsWritable||context.busy)return;
    context.labelDeleting={...label};
    $('gh-label-delete-confirm').disabled=false;$('gh-label-delete-cancel').disabled=false;
    $('gh-label-delete-message').textContent=`Xóa label “${label.name}” khỏi ${context.owner}/${context.repo}? Label cũng sẽ bị gỡ khỏi các issue và pull request đang sử dụng.`;
    hideMsg($('gh-label-delete-error'));$('gh-label-delete-dialog').showModal();
}

// Nút tạo label mới và nút làm mới danh sách label.
$('gh-label-new').addEventListener('click',()=>openLabelEditor());
$('gh-label-refresh').addEventListener('click',loadGitHubLabels);
// Lọc và sắp xếp lại danh sách label ngay khi gõ tìm kiếm hoặc đổi chiều sắp xếp.
$('gh-label-query').addEventListener('input',renderGitHubLabels);$('gh-label-sort').addEventListener('change',renderGitHubLabels);
// Chuyển qua lại giữa hai tab "Active" và "Archived".
for(const state of ['active','archived'])$('gh-label-'+state+'-tab').addEventListener('click',()=>{if(ghIssueContext){ghIssueContext.labelState=state;renderGitHubLabels();}});
// Cập nhật bản xem trước viên nhãn ngay khi gõ tên hoặc mã màu; đồng bộ chiều ngược từ color picker sang ô mã hex.
for(const id of ['gh-label-name','gh-label-color'])$(id).addEventListener('input',previewGitHubLabel);
$('gh-label-color-picker').addEventListener('input',()=>{$('gh-label-color').value=$('gh-label-color-picker').value.slice(1);previewGitHubLabel();});
// Gửi biểu mẫu tạo/sửa label trong modal.
$('gh-label-form').addEventListener('submit',event=>{
    event.preventDefault();const context=ghIssueContext;if(!context)return;
    saveGitHubLabel({name:$('gh-label-name').value.trim(),description:$('gh-label-description').value,color:$('gh-label-color').value.replace(/^#/,''),archived:$('gh-label-archived').checked},context.labelEditing?.name??null);
});
// Các nút Hủy và sự kiện Escape của hai modal: chặn đóng khi đang gọi API lưu/xóa.
$('gh-label-cancel').addEventListener('click',()=>{if(!ghIssueContext?.busy)$('gh-label-editor').close();});
$('gh-label-delete-cancel').addEventListener('click',()=>{if(!ghIssueContext?.busy)$('gh-label-delete-dialog').close();});
for(const id of ['gh-label-editor','gh-label-delete-dialog'])$(id).addEventListener('cancel',event=>{if(ghIssueContext?.busy)event.preventDefault();});

/**
 * Chức năng: Gửi yêu cầu xóa vĩnh viễn nhãn sau khi người dùng bấm xác nhận trong hộp thoại xóa, đồng thời gỡ nhãn đó khỏi bản nháp Issue đang soạn (nếu có) và tải lại danh sách.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-label-delete-form`.
 * Gọi đến đâu: Gọi API `POST /api/github/labels/delete` qua `api()`, gọi `loadGitHubLabels()`, `loadIssueOptions()`, `showMsg()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn submit mặc định; kiểm tra có quyền ghi, có nhãn chờ xóa và không đang bận.
 *   - Bước 2: Bật `busy = true`, khóa nút trong modal và gọi `/api/github/labels/delete`.
 *   - Bước 3: Khi xóa xong, đóng modal, báo kết quả, gỡ nhãn khỏi `context.draft?.labels` (nếu có) rồi tải lại Labels và `loadIssueOptions()`.
 *   - Bước 4: Nếu lỗi thì báo ngay trong modal; khối `finally` mở khóa lại nút.
 */
$('gh-label-delete-form').addEventListener('submit',async event=>{
    event.preventDefault();const context=ghIssueContext;const label=context?.labelDeleting;if(!context?.labelsWritable||!label||context.busy)return;
    context.busy=true;$('gh-label-delete-confirm').disabled=true;$('gh-label-delete-cancel').disabled=true;hideMsg($('gh-label-delete-error'));
    try{
        await api('/api/github/labels/delete',{owner:context.owner,repo:context.repo,name:label.name});
        if(context!==ghIssueContext)return;
        $('gh-label-delete-dialog').close();showMsg($('gh-issues-result'),'Đã xóa label '+label.name+'.');
        context.draft?.labels.delete(label.name);context.busy=false;await loadGitHubLabels();loadIssueOptions();
    }catch(error){if(context===ghIssueContext)showMsg($('gh-label-delete-error'),error.message,true);}
    finally{context.busy=false;if(context===ghIssueContext){$('gh-label-delete-confirm').disabled=false;$('gh-label-delete-cancel').disabled=false;}}
});
