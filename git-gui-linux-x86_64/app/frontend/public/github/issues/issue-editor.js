'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (issues/issue-editor.js)
 * ============================================================================
 * - Điều khiển màn hình "Tạo Issue mới" và "Chỉnh sửa Issue" trên GitHub: nhập
 *   tiêu đề, soạn mô tả Markdown (có thanh định dạng + tab Write/Preview),
 *   chọn trạng thái ban đầu (Draft/Backlog/Todo/In progress/In review), gán
 *   người phụ trách (Assignees — kèm nút tự gán bản thân), gắn nhãn (Labels)
 *   và chọn loại Issue (Type), hỗ trợ chế độ "Create more" để tạo liên tiếp.
 * - Hình dung đơn giản: Giống trang soạn Issue của GitHub với 2 cột (bên trái
 *   viết tiêu đề + nội dung, bên phải là các menu thả xuống có ô tìm kiếm để
 *   chọn người phụ trách, nhãn màu và phân loại).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `issues/issue-view.js` và `issues/issue-detail.js`:
 *   `openIssueEditor(issue)` và `renderIssueEditorChoices()`.
 * - Gọi lại `issues/issue-view.js`: `showIssuePane()`, `loadIssueOptions()`,
 *   `loadIssueList()`, `renderIssueDetail()`, biến toàn cục `ghIssueContext`.
 * - Gọi `issues/markdown.js`: `issueLabelPill()`, `loadIssueMarkdown()`,
 *   `formatIssueText()`.
 * - Gọi `branchSearchText()` (từ `branch-picker.js`).
 * - Gọi API backend: `POST /api/github/issues/create` hoặc
 *   `POST /api/github/issues/update`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `openIssueEditor(issue)` tạo bản nháp `context.draft` (rỗng nếu tạo mới,
 *    hoặc chép từ `issue` nếu đang chỉnh sửa) và mở khung `#gh-issue-editor-pane`.
 * 2. `renderIssueEditorChoices()` vẽ lại toàn bộ danh sách lựa chọn trong các
 *    menu Status / Type / Labels / Assignees có lọc tìm kiếm và kiểm tra quyền.
 * 3. Khi gửi form, `issueEditorPayload()` chỉ đóng gói những trường metadata
 *    thực sự thay đổi rồi gửi tới `/api/github/issues/{create|update}`.
 * ============================================================================
 */

/**
 * Chức năng: So sánh hai tập hợp chuỗi (ví dụ danh sách labels hoặc assignees trước và sau khi sửa) xem có giống nhau hoàn toàn hay không, không phụ thuộc thứ tự.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `left`, `right` (hai mảng hoặc `Set` chứa chuỗi tên).
 *   - Đầu ra: `true` nếu hai tập có cùng phần tử, ngược lại `false`.
 * Gọi đến đâu: Dùng `Array.prototype.sort()` và `JSON.stringify()`.
 * Cách hoạt động:
 *   - Bước 1: Chuyển cả hai sang mảng mới, sắp xếp tăng dần rồi so sánh chuỗi JSON.
 */
function sameIssueSelections(left,right) {
    return JSON.stringify([...left].sort())===JSON.stringify([...right].sort());
}

/**
 * Chức năng: Cập nhật phần tóm tắt các giá trị đang được chọn ở cột bên phải trình soạn thảo (người được giao, loại issue và các viên nhãn màu).
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật `#gh-issue-assignee-selected`, `#gh-issue-type-selected`, `#gh-issue-label-selected`.
 * Gọi đến đâu: Gọi `issueLabelPill()` (từ `issues/markdown.js`) và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Nối tên các assignees bằng dấu phẩy (hoặc `"No one"`), điền loại issue (hoặc `"No type"`).
 *   - Bước 2: Tra màu từng label trong `context.options.labels` và vẽ lại các viên nhãn bằng `issueLabelPill()`.
 */
function syncIssueSelections() {
    const context=ghIssueContext;
    const draft=context?.draft;
    if(!draft)return;
    $('gh-issue-assignee-selected').textContent=[...draft.assignees].join(', ')||'No one';
    $('gh-issue-type-selected').textContent=draft.type||'No type';
    const labels=context.options?.labels||[];
    $('gh-issue-label-selected').replaceChildren(...[...draft.labels].map(name=>issueLabelPill(labels.find(label=>label.name===name)||{name,color:'6e7681'})));
}

/**
 * Chức năng: Vẽ toàn bộ các lựa chọn metadata (Status, Issue Type, Labels, Assignees) trong trình soạn thảo, áp dụng ô tìm kiếm từng menu và tự khóa nút Gửi nếu lựa chọn không còn khả dụng hoặc thiếu quyền.
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật toàn bộ menu popup, checkbox, thông báo trạng thái và nút `#gh-issue-submit`.
 * Gọi đến đâu: Gọi `branchSearchText()`, `syncIssueSelections()` và tự gọi đệ quy khi người dùng chọn Status/Type.
 * Cách hoạt động:
 *   - Bước 1: Đồng bộ khóa các ô tiêu đề/nội dung khi bận; vẽ menu chọn Status (chỉ hiển thị khi tạo issue mới).
 *   - Bước 2: Vẽ danh sách Issue Type (kèm nút "No type" để gỡ loại) lọc theo ô `#gh-issue-type-search`.
 *   - Bước 3: Dựng danh sách checkbox cho cả Labels (kèm chấm màu và mô tả; ẩn label đã lưu trữ trừ khi đang gắn sẵn) và Assignees, lọc theo ô tìm kiếm tương ứng.
 *   - Bước 4: So sánh `draft` với bản gốc `original` để kiểm tra quyền thay đổi metadata (`metadataUnavailable`); khóa nút Gửi và hiện cảnh báo nếu có lựa chọn không hợp lệ.
 */
function renderIssueEditorChoices() {
    const context=ghIssueContext;
    if(!context)return;
    for(const id of ['gh-issue-title-input','gh-issue-body-input','gh-issue-create-more','gh-issue-cancel'])$(id).disabled=context.busy;
    const options=context.options;
    const status=context.draft?.status||'Backlog';
    const statusEnabled=!context.editorOriginal&&options?.statusesSupported&&options?.canConfigure&&!context.busy;
    $('gh-issue-status-menu').hidden=Boolean(context.editorOriginal);
    $('gh-issue-status-trigger').setAttribute('aria-disabled',String(!statusEnabled));
    $('gh-issue-status-trigger').setAttribute('aria-label','Status: '+status);
    $('gh-issue-status-trigger').title='Status: '+status;
    const icons={'Draft':'◌','Backlog':'⊙','Todo':'◔','In progress':'◑','In review':'◉'};
    $('gh-issue-status-icon').textContent=icons[status];
    $('gh-issue-status-icon').className=status==='Draft'?'muted':'';
    $('gh-issue-status-help').textContent=!options?'Đang tải trạng thái…':!options.statusesSupported?'Repository chưa hỗ trợ trạng thái issue.':!options.canConfigure?'Cần quyền ghi để chọn trạng thái.':'';
    $('gh-issue-status-choices').replaceChildren();
    for(const name of options?.statuses||[]) {
        const button=document.createElement('button');button.type='button';
        button.disabled=!statusEnabled;
        button.setAttribute('aria-pressed',String(status===name));
        const check=document.createElement('span');check.textContent=status===name?'✓':'';
        const icon=document.createElement('span');icon.textContent=icons[name];icon.className=name==='Draft'?'muted':'gh-issue-status-symbol';
        button.append(check,icon,name);
        button.addEventListener('click',()=>{
            if(context!==ghIssueContext||!context.draft||!statusEnabled)return;
            context.draft.status=name;$('gh-issue-status-menu').open=false;renderIssueEditorChoices();
            $('gh-issue-status-trigger').focus();
        });
        $('gh-issue-status-choices').appendChild(button);
    }
    $('gh-issue-options-status').textContent=options ? options.warnings.join('\n') : 'Đang tải các lựa chọn…';
    $('gh-issue-type-wrap').hidden=!options?.typesSupported;
    const previousType=context.draft?.type||'';
    $('gh-issue-type').replaceChildren(new Option('No type',''),...(options?.types||[]).map(type=>new Option(type.name,type.name)));
    $('gh-issue-type').value=previousType;
    $('gh-issue-type').disabled=!options?.canConfigure||context.busy;
    const typeList=$('gh-issue-type-choices');
    typeList.replaceChildren();
    const typeQuery=branchSearchText($('gh-issue-type-search').value.trim());
    for(const type of [{name:'',description:'Remove issue type'},...(options?.types||[])]) {
        if(!branchSearchText(type.name||'No type').includes(typeQuery))continue;
        const button=document.createElement('button');
        button.type='button';button.className='gh-issue-type-option';
        button.disabled=!options?.canConfigure||context.busy;
        button.setAttribute('aria-pressed',String(previousType===type.name));
        const name=document.createElement('strong');name.textContent=type.name||'No type';
        const description=document.createElement('small');description.textContent=type.description||'';
        button.append(name,description);
        button.addEventListener('click',()=>{
            if(context!==ghIssueContext||!context.draft)return;
            context.draft.type=type.name;
            $('gh-issue-types-menu').open=false;
            renderIssueEditorChoices();
        });
        typeList.appendChild(button);
    }
    if(!typeList.children.length){const empty=document.createElement('p');empty.textContent='No results';typeList.appendChild(empty);}
    for(const kind of ['label','assignee']) {
        const plural=kind==='label'?'labels':'assignees';
        const list=$('gh-issue-'+kind+'-choices');
        list.replaceChildren();
        const query=branchSearchText($('gh-issue-'+kind+'-search').value.trim());
        // Ẩn các label đã lưu trữ (archived), ngoại trừ trường hợp issue cũ đang gắn sẵn label đó.
        const items=kind==='label' ? (options?.labels||[]).filter(label=>!label.archived||context.draft?.labels.has(label.name)) : (options?.assignees||[]).map(name=>({name}));
        for(const item of items) {
            if(!branchSearchText(item.name+' '+(item.description||'')).includes(query))continue;
            const label=document.createElement('label');
            const checkbox=document.createElement('input');
            checkbox.type='checkbox';checkbox.checked=Boolean(context.draft?.[plural].has(item.name));
            checkbox.disabled=context.busy||!options?.canConfigure||Boolean(item.archived);
            checkbox.addEventListener('change',()=>{
                if(context!==ghIssueContext||!context.draft)return;
                if(checkbox.checked)context.draft[plural].add(item.name);else context.draft[plural].delete(item.name);
                syncIssueSelections();
            });
            const text=document.createElement('span');
            const name=document.createElement('span');name.textContent=item.name;
            if(kind==='label') {
                const dot=document.createElement('span');dot.className='gh-issue-label-dot';
                dot.style.backgroundColor='#'+(/^[0-9a-f]{6}$/i.test(item.color)?item.color:'6e7681');
                text.append(dot);
            }
            text.append(name);
            if(item.description){const description=document.createElement('small');description.textContent=item.description;text.append(description);}
            label.append(checkbox,text);
            list.appendChild(label);
        }
        if(!list.children.length) {const empty=document.createElement('p');empty.className='muted';empty.textContent='No results';list.appendChild(empty);}
    }
    $('gh-issue-assign-self').disabled=context.busy||!options?.canConfigure||!options.assignees.includes(options.viewer);
    const original=context.editorOriginal;
    const draft=context.draft;
    // Kiểm tra người dùng có thay đổi trường metadata nào mà tài khoản/repo hiện không còn hỗ trợ ghi hay không.
    const labelsChanged=draft&&!sameIssueSelections(draft.labels,(original?.labels||[]).map(label=>label.name));
    const assigneesChanged=draft&&!sameIssueSelections(draft.assignees,original?.assignees||[]);
    const typeChanged=draft&&draft.type!==(original?.type||'');
    const statusUnavailable=!original&&draft?.status!=='Backlog'&&(!options?.statusesSupported||!options?.canConfigure);
    const metadataUnavailable=statusUnavailable||(labelsChanged&&(!options?.canConfigure||!options?.labelsReady))
        ||(assigneesChanged&&(!options?.canConfigure||!options?.assigneesReady))||(typeChanged&&(!options?.canConfigure||!options?.typesSupported));
    $('gh-issue-submit').disabled=context.busy||!options||metadataUnavailable||(original ? !original.canEdit : !options.canCreate);
    if(metadataUnavailable)$('gh-issue-options-status').textContent+='\nCác lựa chọn đã chọn không còn khả dụng. Hãy tải lại lựa chọn hoặc mở lại form.';
    syncIssueSelections();
}

/**
 * Chức năng: Chuyển đổi giữa tab "Write" (soạn mô tả) và tab "Preview" (xem trước Markdown) trong trình soạn thảo Issue.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `preview` (boolean — `true` để xem trước, `false` để viết).
 *   - Đầu ra: Cập nhật trạng thái ARIA, ẩn/hiện ô nhập/khung iframe và tải bản preview khi cần.
 * Gọi đến đâu: Gọi `loadIssueMarkdown()` (từ `issues/markdown.js`) và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Đồng bộ `aria-selected`, `tabIndex` và `hidden` giữa 2 tab cùng thanh công cụ định dạng.
 *   - Bước 2: Khi chuyển sang Preview, gọi `loadIssueMarkdown()` để render nội dung hiện có trong `#gh-issue-body-input`.
 */
function setIssueEditorTab(preview) {
    $('gh-issue-write-tab').setAttribute('aria-selected',String(!preview));
    $('gh-issue-preview-tab').setAttribute('aria-selected',String(preview));
    $('gh-issue-write-tab').tabIndex=preview?-1:0;
    $('gh-issue-preview-tab').tabIndex=preview?0:-1;
    $('gh-issue-body-input').hidden=preview;
    $('gh-issue-write-panel').hidden=preview;
    $('gh-issue-preview-panel').hidden=!preview;
    $('gh-issue-preview-frame').hidden=!preview;
    $('gh-issue-preview-status').hidden=!preview;
    $('gh-issue-format-tools').hidden=preview;
    if(preview&&ghIssueContext)loadIssueMarkdown(ghIssueContext,$('gh-issue-body-input').value||'_Nothing to preview._',$('gh-issue-preview-frame'),$('gh-issue-preview-status'));
}

/**
 * Chức năng: Mở màn hình soạn thảo ở chế độ "Tạo Issue mới" (`issue = null`) hoặc "Chỉnh sửa Issue" (`issue` có dữ liệu).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `issue` (tùy chọn — đối tượng issue hiện có nếu đang sửa, mặc định `null` để tạo mới).
 *   - Đầu ra: Khởi tạo `context.editorOriginal` và `context.draft`, chuyển sang pane `'editor'`, vẽ các lựa chọn và focus ô tiêu đề.
 * Gọi đến đâu: Gọi `setIssueEditorTab()`, `showIssuePane()`, `renderIssueEditorChoices()`, `loadIssueOptions()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu chưa có ngữ cảnh hoặc đang bận.
 *   - Bước 2: Lưu `editorOriginal`, tạo bản nháp `draft` với `Set` cho `labels` và `assignees`, điền sẵn tiêu đề/nội dung và nhãn nút "Save changes" / "Create".
 *   - Bước 3: Đóng tất cả menu dropdown cũ, chuyển về tab Write, hiển thị pane `'editor'`, vẽ các lựa chọn và tải `loadIssueOptions()` nếu chưa có.
 */
function openIssueEditor(issue=null) {
    const context=ghIssueContext;
    if(!context||context.busy)return;
    context.editorOriginal=issue;
    context.draft={labels:new Set((issue?.labels||[]).map(label=>label.name)),assignees:new Set(issue?.assignees||[]),type:issue?.type||'',status:'Backlog'};
    $('gh-issue-status-menu').open=false;
    $('gh-issue-title-input').value=issue?.title||'';
    $('gh-issue-body-input').value=issue?.body||'';
    $('gh-issue-create-more').checked=false;
    $('gh-issue-create-more-wrap').hidden=Boolean(issue);
    $('gh-issue-editor-title').textContent=issue?'Edit issue #'+issue.number:'Create new issue';
    $('gh-issue-submit').textContent=issue?'Save changes':'Create';
    for(const kind of ['label','assignee','type'])$('gh-issue-'+kind+'-search').value='';
    for(const name of ['assignees','labels','types'])$('gh-issue-'+name+'-menu').open=false;
    setIssueEditorTab(false);showIssuePane('editor');renderIssueEditorChoices();
    if(!context.options)loadIssueOptions();
    $('gh-issue-title-input').focus();
}

/**
 * Chức năng: Gom dữ liệu biểu mẫu thành đối tượng JSON (`payload`) để gửi lên API tạo hoặc cập nhật issue, chỉ đính kèm những trường metadata thực sự thay đổi khi chỉnh sửa.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (`ghIssueContext`).
 *   - Đầu ra: Đối tượng payload gồm `owner`, `repo`, `title`, `body` và tùy chọn `number`, `status`, `labels`, `assignees`, `type`.
 * Gọi đến đâu: Gọi `sameIssueSelections()` và đọc DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Tạo payload cơ bản gồm `owner`, `repo`, `title`, `body` (thêm `number` nếu đang sửa, thêm `status` nếu tạo mới và repo hỗ trợ).
 *   - Bước 2: Nếu tài khoản có quyền cấu hình (`canConfigure`), chỉ đưa `labels`, `assignees`, `type` vào payload khi là issue mới hoặc giá trị đã thay đổi so với bản gốc (tránh ghi đè ngoài ý muốn).
 */
function issueEditorPayload(context) {
    const original=context.editorOriginal;
    const payload={owner:context.owner,repo:context.repo,title:$('gh-issue-title-input').value.trim(),body:$('gh-issue-body-input').value};
    if(original)payload.number=original.number;
    if(!original&&context.options?.statusesSupported&&context.options?.canConfigure)payload.status=context.draft.status;
    const options=context.options;
    if(options?.canConfigure&&context.draft) {
        if(options.labelsReady&&(!original||!sameIssueSelections(context.draft.labels,original.labels.map(label=>label.name))))payload.labels=[...context.draft.labels];
        if(options.assigneesReady&&(!original||!sameIssueSelections(context.draft.assignees,original.assignees)))payload.assignees=[...context.draft.assignees];
        if(options.typesSupported&&(!original||context.draft.type!==(original.type||'')))payload.type=context.draft.type||null;
    }
    return payload;
}

// Gắn hành vi đóng/mở độc quyền (chỉ mở 1 popup cùng lúc), focus ô tìm kiếm và nhấn Escape đóng cho cả 4 menu Status / Assignees / Labels / Types.
for(const name of ['status','assignees','labels','types']) {
    const menu=$('gh-issue-'+name+'-menu');
    const kind={assignees:'assignee',labels:'label',types:'type'}[name];
    menu.addEventListener('toggle',()=>{
        if(!menu.open)return;
        for(const other of ['status','assignees','labels','types'])if(other!==name)$('gh-issue-'+other+'-menu').open=false;
        if(kind)$('gh-issue-'+kind+'-search').focus();
    });
    menu.addEventListener('keydown',event=>{if(event.key==='Escape'){menu.open=false;menu.querySelector('summary').focus();}});
}
// Bấm chuột ra ngoài sẽ đóng mọi menu lựa chọn đang mở trong trình soạn thảo.
document.addEventListener('click',event=>{
    for(const name of ['status','assignees','labels','types']) {
        const menu=$('gh-issue-'+name+'-menu');
        if(menu.open&&!menu.contains(event.target))menu.open=false;
    }
});

// Nút "New issue" ở màn hình danh sách: mở trình soạn thảo tạo issue mới.
$('gh-issue-new').addEventListener('click',()=>openIssueEditor());
// Nút thử lại tải danh sách tùy chọn (labels/assignees/types/statuses).
$('gh-issue-options-retry').addEventListener('click',loadIssueOptions);
// Lọc danh sách lựa chọn ngay khi gõ vào các ô tìm kiếm Label / Assignee / Type.
for(const kind of ['label','assignee','type'])$('gh-issue-'+kind+'-search').addEventListener('input',renderIssueEditorChoices);
// Đồng bộ thẻ <select> loại issue dự phòng vào `draft.type`.
$('gh-issue-type').addEventListener('change',()=>{if(ghIssueContext?.draft)ghIssueContext.draft.type=$('gh-issue-type').value;});
// Nút "Assign yourself": tự thêm tài khoản đang đăng nhập vào danh sách người phụ trách.
$('gh-issue-assign-self').addEventListener('click',()=>{
    const context=ghIssueContext;
    if(context?.draft&&context.options?.canConfigure&&context.options.assignees.includes(context.options.viewer)) {context.draft.assignees.add(context.options.viewer);renderIssueEditorChoices();}
});
// Chuyển tab Write / Preview bằng click chuột hoặc phím mũi tên trái/phải.
$('gh-issue-write-tab').addEventListener('click',()=>setIssueEditorTab(false));
$('gh-issue-preview-tab').addEventListener('click',()=>setIssueEditorTab(true));
for(const id of ['gh-issue-write-tab','gh-issue-preview-tab'])$(id).addEventListener('keydown',event=>{
    if(!['ArrowLeft','ArrowRight'].includes(event.key))return;
    event.preventDefault();const preview=id==='gh-issue-write-tab';setIssueEditorTab(preview);$(preview?'gh-issue-preview-tab':'gh-issue-write-tab').focus();
});
// Các nút định dạng Markdown nhanh cho ô nội dung issue.
$('gh-issue-format-tools').querySelectorAll('[data-issue-format]').forEach(button=>button.addEventListener('click',()=>{
    formatIssueText($('gh-issue-body-input'),button.dataset.issueFormat);
}));
// Phím tắt Ctrl+Enter / Cmd+Enter để gửi form tạo/lưu issue ngay.
$('gh-issue-body-input').addEventListener('keydown',event=>{if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){event.preventDefault();if(!$('gh-issue-submit').disabled)$('gh-issue-editor-form').requestSubmit();}});
// Nút "Cancel": nếu đang sửa issue thì quay lại chi tiết issue đó, nếu đang tạo mới thì quay về danh sách issue.
$('gh-issue-cancel').addEventListener('click',()=>{
    if(ghIssueContext?.busy)return;
    if(ghIssueContext?.editorOriginal)renderIssueDetail(ghIssueContext.editorOriginal);else{showIssuePane('list');loadIssueList();}
});

/**
 * Chức năng: Gửi biểu mẫu tạo issue mới hoặc lưu chỉnh sửa issue hiện có lên GitHub, rồi mở chi tiết issue (hoặc mở form trống mới nếu tích "Create more").
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-issue-editor-form`.
 * Gọi đến đâu: Gọi `issueEditorPayload()`, API `POST /api/github/issues/create` hoặc `POST /api/github/issues/update`, `renderIssueEditorChoices()`, `openIssueEditor()`, `renderIssueDetail()`, `showMsg()`, `hideMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn submit mặc định; kiểm tra ngữ cảnh hợp lệ, không bận và tiêu đề không rỗng.
 *   - Bước 2: Bật `context.busy = true`, khóa nút Gửi/Hủy và gọi đúng endpoint `create` hoặc `update`.
 *   - Bước 3: Khi thành công, báo thông báo OK; nếu người dùng tích "Create more" thì mở ngay form tạo mới trống, ngược lại chuyển sang trang chi tiết issue vừa tạo/sửa.
 *   - Bước 4: Nếu lỗi thì báo lỗi; khối `finally` luôn tắt `busy` và đồng bộ lại trạng thái nút.
 */
$('gh-issue-editor-form').addEventListener('submit',async event=>{
    event.preventDefault();const context=ghIssueContext;
    if(!context||context.busy||$('gh-issue-submit').disabled)return;
    const payload=issueEditorPayload(context);if(!payload.title){showMsg($('gh-issues-error'),'Nhập tiêu đề issue.',true);return;}
    const editing=Boolean(context.editorOriginal);const more=!editing&&$('gh-issue-create-more').checked;
    context.busy=true;$('gh-issue-submit').disabled=true;$('gh-issue-cancel').disabled=true;
    renderIssueEditorChoices();
    hideMsg($('gh-issues-error'));
    try {
        const {issue}=await api('/api/github/issues/'+(editing?'update':'create'),payload);
        if(context!==ghIssueContext)return;
        showMsg($('gh-issues-result'),(editing?'Đã cập nhật':'Đã tạo')+' issue #'+issue.number+'.');
        setStatus('ok',(editing?'Đã cập nhật':'Đã tạo')+' issue #'+issue.number+'.');
        context.busy=false;
        if(more)openIssueEditor();else renderIssueDetail(issue);
    }catch(error){if(context===ghIssueContext)showMsg($('gh-issues-error'),error.message,true);}
    finally {context.busy=false;if(context===ghIssueContext){$('gh-issue-cancel').disabled=false;renderIssueEditorChoices();}}
});
